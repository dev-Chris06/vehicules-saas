<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\AuditLog;
use App\Entity\Booking;
use App\Entity\BookingStatus;
use App\Entity\CompanyRole;
use App\Entity\Review;
use App\Entity\SaleLead;
use App\Entity\User;
use App\Entity\Vehicle;
use App\Repository\MembershipRepository;
use App\Notification\Notifications;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class CustomerInteractionController extends AbstractController
{
    private const SALE_LEAD_DAILY_LIMIT = 3;

    public function __construct(private readonly EntityManagerInterface $manager, private readonly MembershipRepository $memberships)
    {
    }

    #[Route('/vehicules/{id}/achat', name: 'sale_request', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function purchase(int $id, Request $request, #[CurrentUser] User $user, Notifications $notifications): Response
    {
        $vehicle = $this->manager->find(Vehicle::class, $id);
        if ($vehicle === null || !$vehicle->isPublicAt(new \DateTimeImmutable()) || $vehicle->salePrice === null || $vehicle->saleStatus !== 'available') {
            throw $this->createNotFoundException();
        }
        $error = null;
        $recentCount = $this->recentLeadCount($user, $vehicle);
        $limitReached = $recentCount >= self::SALE_LEAD_DAILY_LIMIT;
        $shown = $this->manager->getRepository(SaleLead::class)->findOneBy(['client' => $user, 'vehicle' => $vehicle]) !== null;
        if ($request->isMethod('POST') && !$limitReached) {
            if (!$this->isCsrfTokenValid('sale_'.$id, $request->request->getString('_csrf_token'))) {
                throw $this->createAccessDeniedException();
            }

            try {
                $this->manager->wrapInTransaction(function (EntityManagerInterface $em) use ($user, $vehicle, $request, $notifications): void {
                    $em->refresh($vehicle->company, LockMode::PESSIMISTIC_READ);
                    $em->refresh($vehicle, LockMode::PESSIMISTIC_WRITE);
                    if ($this->recentLeadCount($user, $vehicle) >= self::SALE_LEAD_DAILY_LIMIT) {
                        throw new \DomainException('Tu as atteint la limite de trois messages par jour pour ce véhicule.');
                    }
                    $lead = new SaleLead($vehicle, $user, trim($request->request->getString('message')));
                    $em->persist($lead);
                    $em->flush();
                    $notifications->toCompany($vehicle->company, 'sale-lead-'.$lead->getId(), 'Nouvelle demande d’achat', 'Une demande d’achat est disponible dans ton espace.');
                });

                return $this->redirectToRoute('sale_request', ['id' => $id], 303);
            } catch (\DomainException $exception) {
                $error = $exception->getMessage();
            }
        } elseif ($request->isMethod('POST')) {
            $error = 'Tu as atteint la limite de trois messages par jour pour ce véhicule.';
        }

        $recentCount = $this->recentLeadCount($user, $vehicle);
        $limitReached = $recentCount >= self::SALE_LEAD_DAILY_LIMIT;

        return $this->render('catalog/sale-request.html.twig', [
            'vehicle' => $vehicle, 'error' => $error, 'shown' => $shown,
            'recentCount' => $recentCount, 'limitReached' => $limitReached, 'limit' => self::SALE_LEAD_DAILY_LIMIT,
        ]);
    }

    private function recentLeadCount(User $user, Vehicle $vehicle): int
    {
        return (int) $this->manager->createQueryBuilder()
            ->select('COUNT(lead.id)')
            ->from(SaleLead::class, 'lead')
            ->where('lead.client = :client AND lead.vehicle = :vehicle AND lead.createdAt > :since')
            ->setParameter('client', $user)
            ->setParameter('vehicle', $vehicle)
            ->setParameter('since', new \DateTimeImmutable('-24 hours'))
            ->getQuery()
            ->getSingleScalarResult();
    }

    #[Route('/entreprises/{slug}/ventes', name: 'sale_leads', methods: ['GET'])]
    public function companySales(string $slug, #[CurrentUser] User $user): Response
    {
        $membership = $this->memberships->forUserAndCompanySlug($user, $slug);
        if ($membership === null || $membership->role === CompanyRole::Agent) {
            throw $this->createNotFoundException();
        }
        $company = $membership->company;
        $leads = $this->manager->createQueryBuilder()->select('lead', 'vehicle', 'client')->from(SaleLead::class, 'lead')
            ->join('lead.vehicle', 'vehicle')->join('lead.client', 'client')
            ->where('vehicle.company = :company')->setParameter('company', $company)
            ->orderBy('lead.id', 'DESC')->getQuery()->getResult();

        return $this->render('company/leads.html.twig', compact('company', 'leads'));
    }

    #[Route('/mes-demandes/{id}/avis', name: 'review_create', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function review(int $id, Request $request, #[CurrentUser] User $user): Response
    {
        $booking = $this->manager->getRepository(Booking::class)->findOneBy(['id' => $id, 'client' => $user]);
        if ($booking === null || $booking->getStatus() !== BookingStatus::Completed) {
            throw $this->createNotFoundException();
        }
        $error = null;
        $existing = $this->manager->getRepository(Review::class)->findOneBy(['booking' => $booking]);
        if ($request->isMethod('POST') && $existing === null) {
            if (!$this->isCsrfTokenValid('review_'.$id, $request->request->getString('_csrf_token'))) {
                throw $this->createAccessDeniedException();
            }

            try {
                $review = new Review($booking, $request->request->getInt('rating'), trim($request->request->getString('comment')));
                $this->manager->persist($review);
                $this->manager->flush();

                return $this->redirectToRoute('review_create', ['id' => $id], 303);
            } catch (UniqueConstraintViolationException) {
                return $this->redirectToRoute('review_create', ['id' => $id], 303);
            } catch (\DomainException $exception) {
                $error = $exception->getMessage();
            }
        }

        return $this->render('booking/review.html.twig', compact('booking', 'existing', 'error'));
    }

    #[Route('/administration/avis', name: 'admin_reviews', methods: ['GET'])]
    public function reviews(Request $request): Response
    {
        $page = max(1, min(10_000, $request->query->getInt('page', 1)));
        $perPage = 20;
        $repository = $this->manager->getRepository(Review::class);
        $reviews = $repository->findBy([], ['moderated' => 'ASC', 'id' => 'DESC'], $perPage, ($page - 1) * $perPage);
        $total = $repository->count([]);

        return $this->render('admin/reviews.html.twig', [
            'reviews' => $reviews, 'page' => $page, 'pages' => max(1, (int) ceil($total / $perPage)), 'total' => $total,
        ]);
    }

    #[Route('/administration/avis/{id}', name: 'admin_review_moderate', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function moderate(int $id, Request $request, #[CurrentUser] User $user): Response
    {
        $decision = $request->request->getString('decision');
        if (!in_array($decision, ['publish', 'hide'], true) || !$this->isCsrfTokenValid('mod_review_'.$id, $request->request->getString('_csrf_token'))) {
            throw $this->createAccessDeniedException();
        }
        $review = $this->manager->find(Review::class, $id) ?? throw $this->createNotFoundException();
        $review->moderate($decision === 'publish');
        $this->manager->persist(new AuditLog($user, 'review_'.$decision, 'review', $id));
        $this->manager->flush();

        return $this->redirectToRoute('admin_reviews', status: 303);
    }
}
