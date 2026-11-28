<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Booking;
use App\Entity\BookingStatus;
use App\Entity\Company;
use App\Entity\CompanyRole;
use App\Entity\User;
use App\Entity\Vehicle;
use App\Fleet\VehiclePhotos;
use App\Repository\MembershipRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[Route('/entreprises/{slug}/parc', requirements: ['slug' => '[a-z0-9-]+'])]
final class FleetController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly MembershipRepository $memberships,
        private readonly VehiclePhotos $photos,
    ) {
    }

    #[Route('', name: 'fleet_index', methods: ['GET'])]
    public function index(string $slug, #[CurrentUser] User $user): Response
    {
        $company = $this->company($user, $slug);
        $vehicles = $this->entityManager->getRepository(Vehicle::class)->findBy(['company' => $company], ['archived' => 'ASC', 'id' => 'DESC']);
        $rentedIds = $this->entityManager->createQueryBuilder()
            ->select('vehicle.id')
            ->from(Booking::class, 'booking')
            ->join('booking.vehicle', 'vehicle')
            ->where('vehicle.company = :company AND booking.status = :ongoing')
            ->setParameter('company', $company)
            ->setParameter('ongoing', BookingStatus::Ongoing)
            ->getQuery()
            ->getSingleColumnResult();
        $rented = array_fill_keys(array_map(intval(...), $rentedIds), true);

        return $this->render('fleet/index.html.twig', ['company' => $company, 'vehicles' => $vehicles, 'rented' => $rented, 'editable' => $company->canPrepareFleetAt(new \DateTimeImmutable())]);
    }

    #[Route('/nouveau', name: 'fleet_create', methods: ['GET', 'POST'])]
    #[Route('/{id}', name: 'fleet_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(string $slug, #[CurrentUser] User $user, Request $request, ?int $id = null): Response
    {
        $company = $this->company($user, $slug);
        $vehicle = $id === null ? null : $this->vehicle($company, $id);
        $editable = $company->canPrepareFleetAt(new \DateTimeImmutable()) && !$vehicle?->archived;

        $values = [
            'type' => $vehicle?->type ?? '',
            'mode' => $vehicle?->mode ?? '',
            'brand' => $vehicle?->brand ?? '',
            'model' => $vehicle?->model ?? '',
            'plate' => $vehicle?->plate ?? '',
            'year' => (string) ($vehicle?->year ?? ''),
            'mileage' => (string) ($vehicle?->mileage ?? ''),
            'dailyRate' => (string) ($vehicle?->dailyRate ?? ''),
            'salePrice' => (string) ($vehicle?->salePrice ?? ''),
            'description' => $vehicle?->description ?? '',
            'weekendRate' => (string) ($vehicle?->weekendRate ?? ''),
            'weeklyRate' => (string) ($vehicle?->weeklyRate ?? ''),
            'includedMileage' => (string) ($vehicle?->includedMileage ?? ''),
            'deposit' => (string) ($vehicle?->deposit ?? ''),
            'fuel' => $vehicle?->details['fuel'] ?? '',
            'transmission' => $vehicle?->details['transmission'] ?? '',
            'color' => $vehicle?->details['color'] ?? '',
            'condition' => $vehicle?->details['condition'] ?? '',
            'seats' => (string) ($vehicle?->details['seats'] ?? ''),
            'engine' => (string) ($vehicle?->details['engine'] ?? ''),
        ];
        $error = null;
        if ($request->isMethod('POST')) {
            if (!$editable || !$this->isCsrfTokenValid('fleet_edit_'.$slug.'_'.$id, $request->request->getString('_csrf_token'))) {
                throw $this->createAccessDeniedException();
            }

            foreach (array_keys($values) as $key) {
                $values[$key] = trim($request->request->getString($key));
            }

            try {
                $this->entityManager->wrapInTransaction(function (EntityManagerInterface $manager) use ($company, &$vehicle, $values): void {
                    $manager->refresh($company, LockMode::PESSIMISTIC_WRITE);
                    if (!$company->canPrepareFleetAt(new \DateTimeImmutable())) {
                        throw new \DomainException('Le parc est en lecture seule.');
                    }

                    if ($vehicle === null) {
                        $vehicle = new Vehicle($company, $values);
                        $manager->persist($vehicle);

                        return;
                    }

                    $manager->refresh($vehicle, LockMode::PESSIMISTIC_WRITE);
                    if ($vehicle->archived) {
                        throw new \DomainException('Ce véhicule est archivé.');
                    }

                    $vehicle->update($values);
                });

                return $this->redirectToRoute('fleet_edit', ['slug' => $slug, 'id' => $vehicle->getId()], 303);
            } catch (\InvalidArgumentException|\DomainException $exception) {
                $error = $exception->getMessage();
            }
        } elseif (!$editable && $vehicle === null) {
            throw $this->createAccessDeniedException();
        }

        return $this->render('fleet/edit.html.twig', [
            'company' => $company, 'vehicle' => $vehicle, 'values' => $values, 'error' => $error,
            'types' => Vehicle::TYPES, 'modes' => Vehicle::MODES, 'editable' => $editable, 'saleStates' => Vehicle::SALE_STATES, 'active' => $company->isPublicAt(new \DateTimeImmutable()),
        ]);
    }

    #[Route('/{id}/action', name: 'fleet_action', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function action(string $slug, int $id, #[CurrentUser] User $user, Request $request): Response
    {
        $company = $this->company($user, $slug);
        $vehicle = $this->vehicle($company, $id);
        if (!$this->isCsrfTokenValid('fleet_action_'.$id, $request->request->getString('_csrf_token'))) {
            throw $this->createAccessDeniedException();
        }

        $newPhotos = [];
        $removed = null;
        try {
            $action = $request->request->getString('operation');
            $this->entityManager->wrapInTransaction(function (EntityManagerInterface $manager) use (
                $action, $company, $vehicle, $request, &$newPhotos, &$removed,
            ): void {
                $manager->refresh($company, LockMode::PESSIMISTIC_WRITE);
                $manager->refresh($vehicle, LockMode::PESSIMISTIC_WRITE);
                $now = new \DateTimeImmutable();
                if ($vehicle->archived || !$company->canPrepareFleetAt($now)) {
                    throw new \DomainException('Ce véhicule est en lecture seule.');
                }

                switch ($action) {
                    case 'upload':
                        $files = $request->files->all('photos');
                        if ($files === [] || count($vehicle->photos) + count($files) > 10) {
                            throw new \DomainException('Ajoute entre une et dix photos au total.');
                        }
                        foreach ($files as $file) {
                            if (!$file instanceof UploadedFile) {
                                throw new \InvalidArgumentException('Un fichier photo est invalide.');
                            }
                            $newPhotos[] = $this->photos->save($file);
                        }
                        $vehicle->addPhotos($newPhotos);
                        break;
                    case 'cover':
                    case 'remove':
                        $photo = $request->request->getString('photo');
                        if (!in_array($photo, $vehicle->photos, true)) {
                            throw new \DomainException('Cette photo ne fait pas partie du véhicule.');
                        }
                        if ($action === 'cover') {
                            $vehicle->promotePhoto($photo);
                        } else {
                            $vehicle->removePhoto($photo);
                            $removed = $photo;
                        }
                        break;
                    case 'photo_up':
                    case 'photo_down':
                        $photo = $request->request->getString('photo');
                        if (!in_array($photo, $vehicle->photos, true)) {
                            throw new \DomainException('Cette photo ne fait pas partie du véhicule.');
                        }
                        $vehicle->movePhoto($photo, $action === 'photo_up' ? -1 : 1);
                        break;
                    case 'sale_status':
                        if (!$company->isPublicAt($now)) {
                            throw new \DomainException('La vente exige un accès actif.');
                        }
                        $vehicle->changeSaleStatus($request->request->getString('saleStatus'));
                        break;
                    case 'maintenance':
                        $vehicle->setMaintenance(!$vehicle->maintenance);
                        break;
                    case 'publish':
                        $vehicle->publish($now);
                        break;
                    case 'hide':
                        $vehicle->hide();
                        break;
                    case 'archive':
                        $vehicle->archive();
                        break;
                    default:
                        throw new \DomainException('Action inconnue.');
                }
            });
        } catch (\Throwable $exception) {
            foreach ($newPhotos as $photo) {
                $this->photos->remove($photo);
            }
            if (!$exception instanceof \DomainException && !$exception instanceof \InvalidArgumentException) {
                throw $exception;
            }
            $this->addFlash('error', $exception->getMessage());

            return $this->redirectToRoute('fleet_edit', ['slug' => $slug, 'id' => $id], 303);
        }

        if ($removed !== null) {
            $this->photos->remove($removed);
        }
        $this->addFlash('notice', 'Le véhicule a été mis à jour.');

        return $this->redirectToRoute('fleet_edit', ['slug' => $slug, 'id' => $id], 303);
    }

    #[Route('/{id}/photos/{name}', name: 'fleet_photo', requirements: ['id' => '\d+', 'name' => '[a-f0-9]{40}\.webp'], methods: ['GET'])]
    public function photo(string $slug, int $id, string $name, #[CurrentUser] User $user): Response
    {
        $company = $this->company($user, $slug);
        $vehicle = $this->vehicle($company, $id);
        if (!in_array($name, $vehicle->photos, true)) {
            throw $this->createNotFoundException();
        }

        return $this->photos->response($name);
    }

    private function company(User $user, string $slug): Company
    {
        $membership = $this->memberships->forUserAndCompanySlug($user, $slug);
        if ($membership === null || $membership->role === CompanyRole::Agent) {
            throw $this->createNotFoundException();
        }

        return $membership->company;
    }

    private function vehicle(Company $company, int $id): Vehicle
    {
        return $this->entityManager->getRepository(Vehicle::class)->findOneBy(['id' => $id, 'company' => $company])
            ?? throw $this->createNotFoundException();
    }
}
