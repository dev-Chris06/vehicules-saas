<?php

declare(strict_types=1);

namespace App\Controller;

use App\Booking\BookingAvailability;
use App\Booking\RentalDates;
use App\Entity\Booking;
use App\Entity\Company;
use App\Entity\CompanyStatus;
use App\Entity\Review;
use App\Entity\Vehicle;
use App\Fleet\VehiclePhotos;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class CatalogController extends AbstractController
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    #[Route('/', name: 'catalog_index', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $mode = $this->catalogMode($request);
        $filters = [
            'city' => $request->query->getString('city'),
            'type' => $request->query->getString('type'),
            'mode' => $mode,
            'query' => mb_substr(trim($request->query->getString('q')), 0, 80),
            'budget' => max(0, $request->query->getInt('budget')),
            'sort' => $request->query->getString('sort'),
            'start' => $mode === 'vente' ? '' : $request->query->getString('start'),
            'end' => $mode === 'vente' ? '' : $request->query->getString('end'),
        ];
        $qb = $this->publicVehicles();
        if (in_array($filters['city'], Company::CITIES, true)) {
            $qb->andWhere('company.city = :city')->setParameter('city', $filters['city']);
        }
        if (in_array($filters['type'], Vehicle::TYPES, true)) {
            $qb->andWhere('vehicle.type = :type')->setParameter('type', $filters['type']);
        }
        if ($filters['query'] !== '') {
            $pattern = strtr(mb_strtolower($filters['query']), ['!' => '!!', '%' => '!%', '_' => '!_']);
            $qb->andWhere("LOWER(CONCAT(CONCAT(vehicle.brand, ' '), vehicle.model)) LIKE :term ESCAPE '!'")->setParameter('term', '%'.$pattern.'%');
        }

        $price = $filters['mode'] === 'vente' ? 'vehicle.salePrice' : 'vehicle.dailyRate';
        if (in_array($filters['mode'], ['location', 'vente'], true)) {
            $qb->andWhere($price.' IS NOT NULL');
        }
        if ($filters['budget'] > 0) {
            $qb->andWhere($filters['mode'] === '' ? '(vehicle.dailyRate <= :budget OR vehicle.salePrice <= :budget)' : $price.' <= :budget')
                ->setParameter('budget', $filters['budget']);
        }
        $rentalDates = null;
        $datesError = null;
        if ($filters['start'] !== '' || $filters['end'] !== '') {
            try {
                $rentalDates = RentalDates::fromStrings($filters['start'], $filters['end']);
                $qb->andWhere('vehicle.dailyRate IS NOT NULL')
                    ->andWhere('NOT EXISTS (SELECT conflict.id FROM '.Booking::class.' conflict
                       WHERE conflict.vehicle = vehicle AND conflict.status IN (:blockingStatuses)
                       AND conflict.startsOn < :endDate AND conflict.endsOn > :startDate)')
                    ->setParameter('blockingStatuses', array_column(Booking::OCCUPIES_DATES, 'value'))
                    ->setParameter('startDate', $rentalDates->from, 'date_immutable')
                    ->setParameter('endDate', $rentalDates->until, 'date_immutable');
            } catch (\InvalidArgumentException $exception) {
                $datesError = $exception->getMessage();
            }
        }
        if ($filters['sort'] === 'price' && in_array($filters['mode'], ['location', 'vente'], true)) {
            $qb->addOrderBy($price, 'ASC');
        }
        $page = max(1, min(10_000, $request->query->getInt('page', 1)));
        $pageSize = 24;
        $vehicles = $qb->addOrderBy('vehicle.id', 'DESC')
            ->setFirstResult(($page - 1) * $pageSize)
            ->setMaxResults($pageSize + 1)
            ->getQuery()
            ->getResult();

        $queryParams = array_filter([
            'city' => $filters['city'], 'type' => $filters['type'], 'mode' => $filters['mode'], 'q' => $filters['query'],
            'budget' => $filters['budget'], 'sort' => $filters['sort'], 'start' => $filters['start'], 'end' => $filters['end'],
        ]);

        return $this->render('catalog/index.html.twig', [
            'vehicles' => array_slice($vehicles, 0, $pageSize),
            'hasMore' => count($vehicles) > $pageSize,
            'page' => $page,
            'filters' => $filters,
            'cities' => Company::CITIES,
            'types' => Vehicle::TYPES,
            'queryParams' => $queryParams,
            'listingParams' => $queryParams + ($page > 1 ? ['page' => $page] : []),
            'rentalDates' => $rentalDates,
            'today' => RentalDates::today()->format('Y-m-d'),
            'datesError' => $datesError,
        ]);
    }

    #[Route('/vehicules/{id}', name: 'catalog_vehicle', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function vehicle(int $id, Request $request, BookingAvailability $availability): Response
    {
        $vehicle = $this->findPublicVehicle($id);
        $mode = $this->catalogMode($request);
        if ($mode === 'vente' && $vehicle->salePrice === null) {
            $mode = 'location';
        } elseif ($mode === '' || ($mode === 'location' && $vehicle->dailyRate === null)) {
            $mode = $vehicle->dailyRate === null ? 'vente' : 'location';
        }

        $returnParams = array_intersect_key($request->query->all(), array_flip(['city', 'type', 'mode', 'q', 'budget', 'sort', 'start', 'end', 'page']));
        $bookingParams = ['id' => $id];
        $rentalDates = null;
        $estimate = null;
        $available = null;
        if ($mode === 'location' && $request->query->getString('start') !== '' && $request->query->getString('end') !== '') {
            try {
                $rentalDates = RentalDates::fromStrings($request->query->getString('start'), $request->query->getString('end'));
            } catch (\InvalidArgumentException) {
                // Old shared links still lead to the listing when their dates have passed.
            }

            if ($rentalDates !== null) {
                $bookingParams += ['start' => $rentalDates->from->format('Y-m-d'), 'end' => $rentalDates->until->format('Y-m-d')];
                $estimate = $vehicle->estimate($rentalDates);
                $available = $availability->isFree($vehicle, $rentalDates);
            }
        }

        return $this->render('catalog/vehicle.html.twig', compact('vehicle', 'mode', 'returnParams', 'bookingParams', 'rentalDates', 'estimate', 'available'));
    }

    #[Route('/loueurs/{slug}', name: 'catalog_company', requirements: ['slug' => '[a-z0-9-]+'], methods: ['GET'])]
    public function company(string $slug): Response
    {
        $company = $this->entityManager->getRepository(Company::class)->findOneBy(['slug' => $slug]);
        if ($company === null) {
            throw $this->createNotFoundException();
        }

        if (!$company->isPublicAt(new \DateTimeImmutable())) {
            return $this->render('catalog/unavailable.html.twig', [], new Response(status: 404));
        }

        $vehicles = $this->publicVehicles()->andWhere('vehicle.company = :company')
            ->setParameter('company', $company)->orderBy('vehicle.id', 'DESC')->getQuery()->getResult();

        $reviews = $this->entityManager->createQueryBuilder()->select('r', 'b', 'v')
            ->from(Review::class, 'r')->join('r.booking', 'b')->join('b.vehicle', 'v')
            ->where('r.visible = true AND v.company = :company')->setParameter('company', $company)
            ->orderBy('r.id', 'DESC')->setMaxResults(20)->getQuery()->getResult();

        return $this->render('catalog/company.html.twig', compact('company', 'vehicles', 'reviews'));
    }

    #[Route('/loueurs/{slug}/logo', name: 'catalog_company_logo', requirements: ['slug' => '[a-z0-9-]+'], methods: ['GET'])]
    public function logo(string $slug, VehiclePhotos $images): Response
    {
        $company = $this->entityManager->getRepository(Company::class)->findOneBy(['slug' => $slug]);
        if ($company?->logo === null || !$company->isPublicAt(new \DateTimeImmutable())) {
            throw $this->createNotFoundException();
        }

        return $images->response($company->logo, true);
    }

    #[Route('/vehicules/{id}/photos/{name}', name: 'catalog_photo', requirements: ['id' => '\d+', 'name' => '[a-f0-9]{40}\.webp'], methods: ['GET'])]
    public function photo(int $id, string $name, VehiclePhotos $photos): Response
    {
        $vehicle = $this->findPublicVehicle($id);
        if (!in_array($name, $vehicle->photos, true)) {
            throw $this->createNotFoundException();
        }

        return $photos->response($name, true);
    }

    private function catalogMode(Request $request): string
    {
        $mode = $request->query->getString('mode');

        return in_array($mode, ['location', 'vente'], true) ? $mode : '';
    }

    private function publicVehicles(): QueryBuilder
    {
        return $this->entityManager->createQueryBuilder()
            ->select('vehicle', 'company')
            ->from(Vehicle::class, 'vehicle')
            ->join('vehicle.company', 'company')
            ->where("vehicle.published = true AND vehicle.archived = false AND vehicle.maintenance = false AND vehicle.moderationHidden = false AND vehicle.saleStatus <> 'sold'")
            ->andWhere('company.status = :status AND company.suspensionReason IS NULL AND (company.trialEndsAt > :now OR company.paidUntil > :now)')
            ->setParameter('status', CompanyStatus::Verified)
            ->setParameter('now', new \DateTimeImmutable(), 'datetimetz_immutable');
    }

    private function findPublicVehicle(int $id): Vehicle
    {
        return $this->publicVehicles()->andWhere('vehicle.id = :id')
            ->setParameter('id', $id)->getQuery()->getOneOrNullResult()
            ?? throw $this->createNotFoundException();
    }
}
