<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\AuditLog;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class AdminAuditController extends AbstractController
{
    private const PAGE_SIZE = 50;

    #[Route('/administration/journal', name: 'admin_audit', methods: ['GET'])]
    public function index(Request $request, EntityManagerInterface $manager): Response
    {
        $page = max(1, min(10_000, $request->query->getInt('page', 1)));
        $total = (int) $manager->createQueryBuilder()
            ->select('COUNT(log.id)')
            ->from(AuditLog::class, 'log')
            ->getQuery()
            ->getSingleScalarResult();
        $logs = $manager->getRepository(AuditLog::class)->findBy(
            [],
            ['id' => 'DESC'],
            self::PAGE_SIZE,
            ($page - 1) * self::PAGE_SIZE,
        );

        return $this->render('admin/audit.html.twig', [
            'logs' => $logs,
            'page' => $page,
            'pages' => max(1, (int) ceil($total / self::PAGE_SIZE)),
            'total' => $total,
        ]);
    }
}
