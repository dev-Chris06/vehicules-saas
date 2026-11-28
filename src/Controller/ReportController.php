<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\AuditLog;
use App\Entity\Booking;
use App\Entity\CompanyRole;
use App\Entity\Report;
use App\Entity\Review;
use App\Entity\User;
use App\Entity\Vehicle;
use App\Repository\MembershipRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class ReportController extends AbstractController
{
    public function __construct(private readonly EntityManagerInterface $manager, private readonly MembershipRepository $memberships)
    {
    }

    #[Route('/signalements/{type}/{id}', name: 'report_submit', requirements: ['type' => 'vehicle|review|booking', 'id' => '\d+'], methods: ['GET', 'POST'])]
    public function submit(string $type, int $id, Request $request, #[CurrentUser] User $user): Response
    {
        $key = $type.'-'.$id;
        $target = $this->findTarget($key);
        $now = new \DateTimeImmutable();
        if (($target instanceof Vehicle && !$target->isPublicAt($now)) || ($target instanceof Review && (!$target->visible || !$target->booking->vehicle->company->isPublicAt($now))) || $target === null) {
            throw $this->createNotFoundException();
        }
        if ($target instanceof Booking && $target->client?->getId() !== $user->getId()) {
            $membership = $this->memberships->forUserAndCompanySlug($user, $target->vehicle->company->slug);
            if ($membership === null || $membership->role === CompanyRole::Agent) {
                throw $this->createNotFoundException();
            }
        }
        $submitted = $this->manager->getRepository(Report::class)->findOneBy(['reporter' => $user, 'targetKey' => $key]) !== null;
        $error = null;
        if ($request->isMethod('POST') && !$submitted) {
            if (!$this->isCsrfTokenValid('report_'.$key, $request->request->getString('_csrf_token'))) {
                throw $this->createAccessDeniedException();
            }

            try {
                $this->manager->persist(new Report($user, $key, trim($request->request->getString('reason'))));
                $this->manager->flush();

                return $this->redirectToRoute('report_submit', compact('type', 'id'), 303);
            } catch (UniqueConstraintViolationException) {
                return $this->redirectToRoute('report_submit', compact('type', 'id'), 303);
            } catch (\InvalidArgumentException $exception) {
                $error = $exception->getMessage();
            }
        }
        $name = match (true) {
            $target instanceof Vehicle => $target->getName(),
            $target instanceof Booking => 'Réservation n° '.$target->getId().' · '.$target->vehicle->getName(),
            default => 'Avis sur '.$target->booking->vehicle->getName(),
        };

        return $this->render('catalog/report.html.twig', compact('name', 'key', 'submitted', 'error'));
    }

    #[Route('/administration/signalements', name: 'admin_reports', methods: ['GET'])]
    public function admin(Request $request): Response
    {
        $page = max(1, min(10_000, $request->query->getInt('page', 1)));
        $perPage = 20;
        $repository = $this->manager->getRepository(Report::class);
        $reports = $repository->findBy([], ['id' => 'DESC'], $perPage, ($page - 1) * $perPage);
        $total = $repository->count([]);

        return $this->render('admin/reports.html.twig', [
            'reports' => $reports, 'page' => $page, 'pages' => max(1, (int) ceil($total / $perPage)), 'total' => $total,
        ]);
    }

    #[Route('/administration/signalements/{id}/retablir', name: 'admin_report_restore', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function restore(int $id, Request $request, #[CurrentUser] User $user): Response
    {
        if (!$this->isCsrfTokenValid('restore_report_'.$id, $request->request->getString('_csrf_token'))) {
            throw $this->createAccessDeniedException();
        }

        try {
            $this->manager->wrapInTransaction(function (EntityManagerInterface $manager) use ($id, $user): void {
                $report = $manager->find(Report::class, $id, LockMode::PESSIMISTIC_WRITE) ?? throw $this->createNotFoundException();
                $target = $this->findTarget($report->targetKey);
                if ($report->status !== 'hidden' || $target === null || $target instanceof Booking) {
                    throw new \DomainException('Ce signalement ne peut pas être restauré.');
                }

                $manager->refresh($target, LockMode::PESSIMISTIC_WRITE);
                if ($target instanceof Vehicle) {
                    $target->restoreFromModeration();
                } else {
                    $target->moderate(true);
                }
                $manager->persist(new AuditLog($user, 'report_restored', 'report', $id));
            });
            $this->addFlash('notice', 'Le contenu a été rétabli. L’entreprise doit le republier si nécessaire.');
        } catch (\DomainException $exception) {
            $this->addFlash('error', $exception->getMessage());
        }

        return $this->redirectToRoute('admin_reports', status: 303);
    }

    #[Route('/administration/signalements/{id}', name: 'admin_report_close', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function close(int $id, Request $request, #[CurrentUser] User $user): Response
    {
        if (!$this->isCsrfTokenValid('close_report_'.$id, $request->request->getString('_csrf_token'))) {
            throw $this->createAccessDeniedException();
        }

        try {
            $this->manager->wrapInTransaction(function (EntityManagerInterface $manager) use ($id, $request, $user): void {
                $report = $manager->find(Report::class, $id, LockMode::PESSIMISTIC_WRITE) ?? throw $this->createNotFoundException();
                $decision = $request->request->getString('decision');
                $target = $this->findTarget($report->targetKey);
                if ($decision === 'hidden' && ($target === null || $target instanceof Booking)) {
                    throw new \DomainException('Ce signalement doit être traité sans masquer de contenu.');
                }
                $report->close($decision, trim($request->request->getString('resolution')));
                if ($decision === 'hidden') {
                    $manager->refresh($target, LockMode::PESSIMISTIC_WRITE);
                    if ($target instanceof Vehicle) {
                        $target->hideByModeration();
                    } else {
                        $target->moderate(false);
                    }
                }
                $manager->persist(new AuditLog($user, 'report_'.$decision, 'report', $id));
            });
            $this->addFlash('notice', 'Signalement traité.');
        } catch (\DomainException $exception) {
            $this->addFlash('error', $exception->getMessage());
        }

        return $this->redirectToRoute('admin_reports', status: 303);
    }

    private function findTarget(string $key): Vehicle|Review|Booking|null
    {
        [$type, $id] = explode('-', $key, 2);

        $class = match ($type) {
            'vehicle' => Vehicle::class,
            'review' => Review::class,
            'booking' => Booking::class,
            default => null,
        };

        return $class === null ? null : $this->manager->find($class, (int) $id);
    }
}
