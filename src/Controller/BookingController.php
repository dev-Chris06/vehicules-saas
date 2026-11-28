<?php

declare(strict_types=1);

namespace App\Controller;

use App\Booking\BookingAvailability;
use App\Booking\RentalDates;
use App\Entity\AuditLog;
use App\Entity\Booking;
use App\Entity\BookingStatus;
use App\Entity\BookingDocument;
use App\Entity\CompanyRole;
use App\Entity\Inspection;
use App\Entity\Membership;
use App\Entity\User;
use App\Entity\Vehicle;
use App\Repository\MembershipRepository;
use App\Notification\Notifications;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class BookingController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly MembershipRepository $memberships,
        private readonly BookingAvailability $availability,
        private readonly Notifications $notifications,
    ) {
    }

    #[Route('/vehicules/{id}/reserver', name: 'booking_create', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function requestBooking(int $id, Request $request, #[CurrentUser] User $user): Response
    {
        $vehicle = $this->entityManager->find(Vehicle::class, $id);
        $now = new \DateTimeImmutable();
        if (!$vehicle instanceof Vehicle || !$vehicle->isPublicAt($now) || $vehicle->dailyRate === null) {
            throw $this->createNotFoundException();
        }

        $error = null;
        $start = $request->query->getString('start');
        $end = $request->query->getString('end');
        $estimate = null;
        if ($request->isMethod('GET') && $start !== '' && $end !== '') {
            try {
                $dates = RentalDates::fromStrings($start, $end);
                if ($this->availability->isFree($vehicle, $dates)) {
                    $estimate = $vehicle->estimate($dates);
                } else {
                    $error = 'Le véhicule est indisponible sur une partie de cette période.';
                }
            } catch (\InvalidArgumentException $exception) {
                $error = $exception->getMessage();
            }
        }
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('booking_'.$id, $request->request->getString('_csrf_token'))) {
                throw $this->createAccessDeniedException();
            }
            $start = $request->request->getString('start');
            $end = $request->request->getString('end');
            try {
                $dates = RentalDates::fromStrings($start, $end);
                if (!$user->hasVerifiedPhone()) {
                    throw new \DomainException('Un téléphone vérifié est requis pour réserver.');
                }
                if (!$this->availability->isFree($vehicle, $dates)) {
                    throw new \DomainException('Le véhicule est indisponible sur une partie de cette période.');
                }
                $estimate = $vehicle->estimate($dates);

                if ($request->request->getString('operation') === 'send') {
                    $this->entityManager->wrapInTransaction(function (EntityManagerInterface $em) use ($vehicle, $user, $dates): void {
                        $em->refresh($vehicle->company, LockMode::PESSIMISTIC_READ);
                        $em->refresh($vehicle, LockMode::PESSIMISTIC_WRITE);
                        $checkedAt = new \DateTimeImmutable();
                        if (!$this->availability->isFree($vehicle, $dates)) {
                            throw new \DomainException('Le véhicule vient d’être réservé sur cette période.');
                        }
                        $same = $em->getRepository(Booking::class)->findOneBy([
                            'vehicle' => $vehicle, 'client' => $user, 'status' => BookingStatus::Sent,
                            'startsOn' => $dates->from, 'endsOn' => $dates->until,
                        ]);
                        if ($same instanceof Booking && $same->getStatus() === BookingStatus::Sent) {
                            throw new \DomainException('Une demande est déjà en attente pour ces dates.');
                        }
                        $booking = Booking::online($vehicle, $user, $dates, $checkedAt);
                        $em->persist($booking);
                        $em->flush();
                        $this->notifications->toCompany(
                            $vehicle->company, 'booking-new-'.$booking->getId(), 'Nouvelle demande de réservation',
                            'Une demande est en attente pour '.$vehicle->getName().'. Ouvre ton espace pour y répondre.',
                        );
                    });

                    $this->addFlash('notice', 'Ta demande a été envoyée.');

                    return $this->redirectToRoute('booking_user', status: 303);
                }
            } catch (\DomainException|\InvalidArgumentException $exception) {
                $error = $exception->getMessage();
                $estimate = null;
            }
        }

        return $this->render('booking/create.html.twig', [
            'vehicle' => $vehicle, 'error' => $error, 'start' => $start, 'end' => $end,
            'estimate' => $estimate, 'today' => RentalDates::today()->format('Y-m-d'),
        ]);
    }

    #[Route('/mes-demandes', name: 'booking_user', methods: ['GET'])]
    public function userBookings(#[CurrentUser] User $user): Response
    {
        $bookings = $this->entityManager->getRepository(Booking::class)->findBy(['client' => $user], ['id' => 'DESC']);

        return $this->render('booking/user.html.twig', compact('bookings'));
    }

    #[Route('/mes-demandes/{id}', name: 'booking_client_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function clientShow(int $id, #[CurrentUser] User $user): Response
    {
        $booking = $this->entityManager->createQueryBuilder()->select('booking', 'vehicle', 'company')
            ->from(Booking::class, 'booking')->join('booking.vehicle', 'vehicle')->join('vehicle.company', 'company')
            ->where('booking.id = :id AND booking.client = :client')
            ->setParameter('id', $id)->setParameter('client', $user)
            ->getQuery()->getOneOrNullResult();
        if (!$booking instanceof Booking) {
            throw $this->createNotFoundException();
        }

        $inspections = $this->entityManager->getRepository(Inspection::class)->findBy(['booking' => $booking], ['phase' => 'ASC']);
        $documents = $this->entityManager->getRepository(BookingDocument::class)->count(['booking' => $booking]);

        return $this->render('booking/client-show.html.twig', compact('booking', 'inspections', 'documents'));
    }

    #[Route('/mes-demandes/{id}/annuler', name: 'booking_cancel', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function cancel(int $id, Request $request, #[CurrentUser] User $user): Response
    {
        if (!$this->isCsrfTokenValid('booking_cancel_'.$id, $request->request->getString('_csrf_token'))) {
            throw $this->createAccessDeniedException();
        }

        $booking = $this->entityManager->getRepository(Booking::class)->findOneBy(['id' => $id, 'client' => $user]);
        if ($booking === null) {
            throw $this->createNotFoundException();
        }

        $this->apply($booking, BookingStatus::Cancelled, actor: $user);

        return $this->redirectToRoute('booking_user', status: 303);
    }

    #[Route('/entreprises/{slug}/reservations', name: 'booking_company', methods: ['GET'])]
    public function companyBookings(string $slug, Request $request, #[CurrentUser] User $user): Response
    {
        $membership = $this->membership($slug, $user);
        $query = $this->entityManager->createQueryBuilder()
            ->select('booking', 'vehicle', 'client')
            ->from(Booking::class, 'booking')
            ->join('booking.vehicle', 'vehicle')->leftJoin('booking.client', 'client')
            ->where('vehicle.company = :company')->setParameter('company', $membership->company)
            ->orderBy("CASE WHEN booking.status = 'sent' THEN 0 ELSE 1 END", 'ASC')
            ->addOrderBy('booking.startsOn', 'ASC')->addOrderBy('booking.id', 'DESC');
        if ($membership->role === CompanyRole::Agent) {
            $query->andWhere('(booking.status = :accepted AND booking.startsOn = :today) OR (booking.status = :ongoing AND booking.endsOn <= :today)')
                ->setParameter('accepted', BookingStatus::Accepted)
                ->setParameter('ongoing', BookingStatus::Ongoing)
                ->setParameter('today', RentalDates::today(), 'date_immutable');
        }

        $page = max(1, min(10_000, $request->query->getInt('page', 1)));
        $perPage = 50;
        $total = (int) (clone $query)->select('COUNT(booking.id)')->resetDQLPart('orderBy')->getQuery()->getSingleScalarResult();
        $result = $query->setFirstResult(($page - 1) * $perPage)->setMaxResults($perPage)->getQuery()->getResult();
        $pages = max(1, (int) ceil($total / $perPage));

        $agent = $membership->role === CompanyRole::Agent;
        $view = $agent ? 'today' : $this->bookingView($request->query->getString('vue'));
        $today = RentalDates::today()->format('Y-m-d');
        $groups = ['pending' => [], 'departures' => [], 'returns' => [], 'upcoming' => [], 'history' => []];
        foreach ($result as $booking) {
            $group = match ($booking->getStatus()) {
                BookingStatus::Sent => 'pending',
                BookingStatus::Accepted => $booking->startsOn->format('Y-m-d') === $today ? 'departures' : 'upcoming',
                BookingStatus::Ongoing => $booking->endsOn->format('Y-m-d') <= $today ? 'returns' : 'upcoming',
                BookingStatus::Blocked => 'upcoming',
                default => 'history',
            };
            $groups[$group][] = $booking;
        }
        usort($groups['pending'], static fn (Booking $a, Booking $b): int => $a->expiresAt <=> $b->expiresAt);
        $sections = match ($view) {
            'pending' => ['pending'],
            'today' => ['departures', 'returns'],
            'history' => ['history'],
            default => array_keys($groups),
        };

        return $this->render('booking/company.html.twig', compact('membership', 'agent', 'view', 'today', 'groups', 'sections', 'page', 'pages', 'total'));
    }

    #[Route('/entreprises/{slug}/reservations/{id}', name: 'booking_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(string $slug, int $id, #[CurrentUser] User $user): Response
    {
        $membership = $this->membership($slug, $user);
        $booking = $this->entityManager->createQueryBuilder()->select('booking', 'vehicle', 'client')
            ->from(Booking::class, 'booking')->join('booking.vehicle', 'vehicle')->leftJoin('booking.client', 'client')
            ->where('booking.id = :id AND vehicle.company = :company')
            ->setParameter('id', $id)->setParameter('company', $membership->company)
            ->getQuery()->getOneOrNullResult();
        if (!$booking instanceof Booking) {
            throw $this->createNotFoundException();
        }

        $today = RentalDates::today()->format('Y-m-d');
        $status = $booking->getStatus();
        if ($membership->role === CompanyRole::Agent) {
            $allowed = ($status === BookingStatus::Accepted && $booking->startsOn->format('Y-m-d') === $today)
                || ($status === BookingStatus::Ongoing && $booking->endsOn->format('Y-m-d') <= $today);
            if (!$allowed) {
                throw $this->createNotFoundException();
            }
        }

        $reviews = $this->entityManager->getRepository(Inspection::class);
        $departure = $reviews->findOneBy(['booking' => $booking, 'phase' => 'depart']);
        $arrival = $reviews->findOneBy(['booking' => $booking, 'phase' => 'retour']);
        $documents = $this->entityManager->getRepository(BookingDocument::class)->count(['booking' => $booking]);

        return $this->render('booking/show.html.twig', [
            'membership' => $membership,
            'booking' => $booking,
            'departure' => $departure,
            'arrival' => $arrival,
            'documents' => $documents,
            'active' => $membership->company->isPublicAt(new \DateTimeImmutable()),
            'today' => $today,
        ]);
    }

    #[Route('/entreprises/{slug}/reservations/{id}', name: 'booking_update', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function update(string $slug, int $id, Request $request, #[CurrentUser] User $user): Response
    {
        $membership = $this->membership($slug, $user);
        if (!$this->isCsrfTokenValid('booking_update_'.$id, $request->request->getString('_csrf_token'))) {
            throw $this->createAccessDeniedException();
        }

        $booking = $this->entityManager->createQueryBuilder()->select('booking', 'vehicle')
            ->from(Booking::class, 'booking')->join('booking.vehicle', 'vehicle')
            ->where('booking.id = :id AND vehicle.company = :company')->setParameter('id', $id)
            ->setParameter('company', $membership->company)->getQuery()->getOneOrNullResult();
        if (!$booking instanceof Booking) {
            throw $this->createNotFoundException();
        }

        $status = BookingStatus::tryFrom($request->request->getString('operation'));
        if ($status === null || $membership->role === CompanyRole::Agent
            || !in_array($status, [BookingStatus::Accepted, BookingStatus::Rejected, BookingStatus::Cancelled], true)) {
            throw $this->createAccessDeniedException();
        }

        $this->apply($booking, $status, trim($request->request->getString('reason')), companyAction: true, actor: $user);

        $view = $this->bookingView($request->request->getString('view'));

        return $this->redirectToRoute('booking_company', ['slug' => $slug] + ($view === 'all' ? [] : ['vue' => $view]), 303);
    }

    #[Route('/entreprises/{slug}/parc/{id}/planning', name: 'booking_schedule', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function schedule(string $slug, int $id, Request $request, #[CurrentUser] User $user): Response
    {
        $membership = $this->membership($slug, $user);
        if ($membership->role === CompanyRole::Agent) {
            throw $this->createAccessDeniedException();
        }
        $vehicle = $this->entityManager->getRepository(Vehicle::class)->findOneBy(['id' => $id, 'company' => $membership->company]);
        if (!$vehicle instanceof Vehicle) {
            throw $this->createNotFoundException();
        }

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('schedule_'.$id, $request->request->getString('_csrf_token'))) {
                throw $this->createAccessDeniedException();
            }

            try {
                $dates = RentalDates::fromStrings($request->request->getString('start'), $request->request->getString('end'));
                $operation = $request->request->getString('operation');
                if (!in_array($operation, ['manual', 'block'], true)) {
                    throw new \InvalidArgumentException('Opération inconnue.');
                }
                $client = $operation === 'manual' ? trim($request->request->getString('client')) : null;
                $this->entityManager->wrapInTransaction(function (EntityManagerInterface $em) use ($vehicle, $dates, $client): void {
                    $em->refresh($vehicle->company, LockMode::PESSIMISTIC_READ);
                    $em->refresh($vehicle, LockMode::PESSIMISTIC_WRITE);
                    $em->persist(Booking::manual($vehicle, $dates, new \DateTimeImmutable(), $client));
                });
                $this->addFlash('notice', 'Les dates ont été bloquées.');
            } catch (\DomainException|\InvalidArgumentException $exception) {
                $this->addFlash('error', $exception->getMessage());
            } catch (DriverException $exception) {
                $this->handleConflict($exception);
            }

            return $this->redirectToRoute('booking_schedule', ['slug' => $slug, 'id' => $id], 303);
        }

        $bookings = $this->entityManager->getRepository(Booking::class)->findBy([
            'vehicle' => $vehicle, 'status' => Booking::OCCUPIES_DATES,
        ], ['startsOn' => 'ASC']);

        return $this->render('booking/schedule.html.twig', [
            'vehicle' => $vehicle, 'bookings' => $bookings, 'today' => RentalDates::today()->format('Y-m-d'),
            'editable' => !$vehicle->archived && $vehicle->company->isPublicAt(new \DateTimeImmutable()),
        ]);
    }

    private function bookingView(string $view): string
    {
        return in_array($view, ['pending', 'today', 'history'], true) ? $view : 'all';
    }

    private function membership(string $slug, User $user): Membership
    {
        return $this->memberships->forUserAndCompanySlug($user, $slug) ?? throw $this->createNotFoundException();
    }

    private function apply(Booking $booking, BookingStatus $status, string $reason = '', bool $companyAction = false, ?User $actor = null): void
    {
        try {
            $this->entityManager->wrapInTransaction(function (EntityManagerInterface $em) use ($booking, $status, $reason, $companyAction, $actor): void {
                $em->refresh($booking->vehicle->company, LockMode::PESSIMISTIC_READ);
                $em->refresh($booking->vehicle, LockMode::PESSIMISTIC_WRITE);
                $em->refresh($booking, LockMode::PESSIMISTIC_WRITE);
                if ($companyAction && !$booking->vehicle->company->isPublicAt(new \DateTimeImmutable())) {
                    throw new \DomainException('Les demandes sont en lecture seule en mode restreint.');
                }
                $booking->respond($status, $reason, new \DateTimeImmutable());
                if ($actor !== null) {
                    $em->persist(new AuditLog($actor, 'booking_'.$status->value, 'booking', (int) $booking->getId()));
                }
                if ($booking->client !== null && in_array($status, [BookingStatus::Accepted, BookingStatus::Rejected], true)) {
                    $this->notifications->toUser(
                        $booking->client, 'booking-'.$booking->getId().'-'.$status->value, 'Réponse à ta réservation',
                        'Ta demande est '.$status->label().'. Retrouve les détails dans Mes demandes.',
                    );
                }
            });
            $this->addFlash('notice', 'Demande mise à jour.');
        } catch (\DomainException $exception) {
            $this->addFlash('error', $exception->getMessage());
        } catch (DriverException $exception) {
            $this->handleConflict($exception);
        }
    }

    private function handleConflict(DriverException $exception): void
    {
        if ($exception->getSQLState() !== '23P01') {
            throw $exception;
        }

        $this->addFlash('error', 'Les dates chevauchent une réservation ou un blocage existant.');
    }
}
