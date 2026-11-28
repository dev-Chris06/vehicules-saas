<?php

declare(strict_types=1);

namespace App\Controller;

use App\Booking\RentalDates;
use App\Entity\AuditLog;
use App\Entity\Booking;
use App\Entity\BookingStatus;
use App\Entity\CompanyRole;
use App\Entity\Inspection;
use App\Entity\Membership;
use App\Entity\User;
use App\Fleet\VehiclePhotos;
use App\Repository\MembershipRepository;
use App\Notification\Notifications;
use App\Subscription\Pdf;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class InspectionController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly MembershipRepository $memberships,
        private readonly VehiclePhotos $photos,
        private readonly Notifications $notifications,
    ) {
    }

    #[Route('/entreprises/{slug}/reservations/{id}/etat-des-lieux/{phase}', name: 'inspection_form', requirements: ['id' => '\d+', 'phase' => 'depart|retour'], methods: ['GET', 'POST'])]
    public function form(string $slug, int $id, string $phase, Request $request, #[CurrentUser] User $user): Response
    {
        [$booking, $membership] = $this->companyBooking($slug, $id, $user);
        $inspection = $this->inspection($booking, $phase);
        if ($inspection !== null) {
            if ($membership->role === CompanyRole::Agent) {
                $this->assertAgentDate($booking, $phase);
            }

            return $this->render('booking/inspection.html.twig', ['booking' => $booking, 'phase' => $phase, 'inspection' => $inspection, 'error' => null]);
        }

        $this->assertEditable($booking, $membership->role, $phase);
        $error = null;
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('inspection_'.$id.'_'.$phase, $request->request->getString('_csrf_token'))) {
                throw $this->createAccessDeniedException();
            }

            $files = [];
            try {
                $this->entityManager->wrapInTransaction(function (EntityManagerInterface $manager) use ($booking, $membership, $phase, $request, $user, &$files): void {
                    $manager->refresh($booking->vehicle->company, LockMode::PESSIMISTIC_READ);
                    $manager->refresh($booking->vehicle, LockMode::PESSIMISTIC_WRITE);
                    $manager->refresh($booking, LockMode::PESSIMISTIC_WRITE);
                    $this->assertEditable($booking, $membership->role, $phase);

                    $mileage = $request->request->getInt('mileage', -1);
                    $fuel = $request->request->getInt('fuel', -1);
                    $notes = trim($request->request->getString('notes'));
                    $price = $request->request->getInt('price', -1);
                    $uploads = $request->files->all('photos');
                    if ($uploads === [] || count($uploads) > 5 || ($phase === 'depart' && ($price < 0 || $price > 2_000_000_000))) {
                        throw new \InvalidArgumentException('Ajoute une à cinq photos et renseigne le prix convenu au départ.');
                    }
                    if ($phase === 'retour') {
                        $departure = $this->inspection($booking, 'depart');
                        if ($departure !== null && $mileage < $departure->mileage) {
                            throw new \InvalidArgumentException('Le kilométrage de retour doit être au moins égal à celui du départ.');
                        }
                    }
                    foreach ($uploads as $upload) {
                        if (!$upload instanceof UploadedFile) {
                            throw new \InvalidArgumentException('Une photo est invalide.');
                        }
                        $files[] = $this->photos->save($upload);
                    }
                    $vehicle = $booking->vehicle;
                    $contract = $phase === 'depart' ? [
                        'company' => $vehicle->company->name,
                        'city' => $vehicle->company->city,
                        'client' => $booking->getClientLabel(),
                        'vehicle' => $vehicle->getName(),
                        'plate' => $vehicle->plate,
                        'start' => $booking->startsOn->format('d/m/Y'),
                        'end' => $booking->endsOn->format('d/m/Y'),
                        'price' => $price,
                    ] : null;

                    $manager->persist(new Inspection($booking, $phase, $mileage, $fuel, $notes, $files, $contract));
                    $manager->persist(new AuditLog($user, 'inspection_'.$phase, 'booking', (int) $booking->getId()));
                    $booking->respond($phase === 'depart' ? BookingStatus::Ongoing : BookingStatus::Completed, '', new \DateTimeImmutable());
                    if ($phase === 'retour' && $booking->client !== null) {
                        $this->notifications->toUser(
                            $booking->client, 'booking-review-'.$booking->getId(), 'Donne ton avis',
                            'Ta location est terminée. Tu peux laisser un avis depuis Mes demandes.',
                        );
                    }
                });
                $this->addFlash('notice', 'État des lieux enregistré.');

                return $this->redirectToRoute('booking_company', ['slug' => $slug], 303);
            } catch (\Throwable $exception) {
                foreach ($files as $photo) {
                    $this->photos->remove($photo);
                }
                if (!$exception instanceof \InvalidArgumentException && !$exception instanceof \DomainException) {
                    throw $exception;
                }
                $error = $exception->getMessage();
            }
        }

        return $this->render('booking/inspection.html.twig', ['booking' => $booking, 'phase' => $phase, 'inspection' => null, 'error' => $error]);
    }

    #[Route('/entreprises/{slug}/reservations/{id}/etat-des-lieux/{phase}/photos/{name}', name: 'inspection_photo', requirements: ['id' => '\d+', 'phase' => 'depart|retour', 'name' => '[a-f0-9]{40}\.webp'], methods: ['GET'])]
    public function photo(string $slug, int $id, string $phase, string $name, #[CurrentUser] User $user): Response
    {
        $booking = $this->entityManager->createQueryBuilder()->select('booking', 'vehicle')->from(Booking::class, 'booking')
            ->join('booking.vehicle', 'vehicle')->where('booking.id = :id')->setParameter('id', $id)
            ->getQuery()->getOneOrNullResult();
        if (!$booking instanceof Booking) {
            throw $this->createNotFoundException();
        }

        $membership = $this->memberships->forUserAndCompanySlug($user, $slug);
        $isClient = $booking->client?->getId() === $user->getId();
        if (!$isClient && ($membership === null || $membership->company->getId() !== $booking->vehicle->company->getId())) {
            throw $this->createNotFoundException();
        }
        if ($membership?->role === CompanyRole::Agent) {
            $this->assertAgentDate($booking, $phase);
        }
        $inspection = $this->inspection($booking, $phase);
        if ($inspection === null || !in_array($name, $inspection->photos, true)) {
            throw $this->createNotFoundException();
        }

        return $this->photos->response($name);
    }

    #[Route('/entreprises/{slug}/reservations/{id}/contrat', name: 'inspection_company_contract', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function companyContract(string $slug, int $id, #[CurrentUser] User $user, Pdf $pdf): Response
    {
        [$booking, $membership] = $this->companyBooking($slug, $id, $user);
        if ($membership->role === CompanyRole::Agent) {
            throw $this->createAccessDeniedException();
        }

        return $this->contract($booking, $pdf);
    }

    #[Route('/mes-demandes/{id}/contrat', name: 'inspection_client_contract', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function clientContract(int $id, #[CurrentUser] User $user, Pdf $pdf): Response
    {
        $booking = $this->entityManager->getRepository(Booking::class)->findOneBy(['id' => $id, 'client' => $user]);
        if ($booking === null) {
            throw $this->createNotFoundException();
        }

        return $this->contract($booking, $pdf);
    }

    private function contract(Booking $booking, Pdf $pdf): Response
    {
        $departure = $this->inspection($booking, 'depart');
        if ($departure?->contract === null) {
            throw $this->createNotFoundException();
        }

        return $pdf->download('pdf/rental.html.twig', ['contract' => $departure->contract, 'id' => $booking->getId()], 'contrat-location-'.$booking->getId().'.pdf');
    }

    private function inspection(Booking $booking, string $phase): ?Inspection
    {
        return $this->entityManager->getRepository(Inspection::class)->findOneBy(['booking' => $booking, 'phase' => $phase]);
    }

    private function companyBooking(string $slug, int $id, User $user): array
    {
        $membership = $this->memberships->forUserAndCompanySlug($user, $slug) ?? throw $this->createNotFoundException();
        $booking = $this->entityManager->createQueryBuilder()->select('booking', 'vehicle')->from(Booking::class, 'booking')
            ->join('booking.vehicle', 'vehicle')->where('booking.id = :id AND vehicle.company = :company')
            ->setParameter('id', $id)->setParameter('company', $membership->company)->getQuery()->getOneOrNullResult();

        return [$booking ?? throw $this->createNotFoundException(), $membership];
    }

    private function assertEditable(Booking $booking, CompanyRole $role, string $phase): void
    {
        if ($role === CompanyRole::Agent) {
            $this->assertAgentDate($booking, $phase);
        }
        if ($phase === 'depart' && ($booking->getStatus() !== BookingStatus::Accepted
            || !$booking->vehicle->company->isPublicAt(new \DateTimeImmutable())
            || $booking->startsOn->format('Y-m-d') > RentalDates::today()->format('Y-m-d'))) {
            throw $this->createAccessDeniedException();
        }
        if ($phase === 'retour' && $booking->getStatus() !== BookingStatus::Ongoing) {
            throw $this->createAccessDeniedException();
        }
    }

    private function assertAgentDate(Booking $booking, string $phase): void
    {
        $today = RentalDates::today()->format('Y-m-d');
        if (($phase === 'depart' && $booking->startsOn->format('Y-m-d') !== $today)
            || ($phase === 'retour' && $booking->endsOn->format('Y-m-d') > $today)) {
            throw $this->createAccessDeniedException();
        }
    }
}
