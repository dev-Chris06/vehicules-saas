<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Company;
use App\Entity\CompanyStatus;
use App\Entity\Report;
use App\Entity\SubscriptionPayment;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class AdminDashboardController extends AbstractController
{
    #[Route('/administration', name: 'admin_dashboard', methods: ['GET'])]
    public function index(EntityManagerInterface $manager): Response
    {
        $companyRepository = $manager->getRepository(Company::class);
        $verified = $companyRepository->findBy(['status' => CompanyStatus::Verified]);
        $access = ['trial' => 0, 'active' => 0, 'expired' => 0, 'suspended' => 0];
        $now = new \DateTimeImmutable();
        foreach ($verified as $company) {
            $status = $company->accessStatusAt($now);
            if (isset($access[$status])) {
                $access[$status]++;
            }
        }

        $connection = $manager->getConnection();
        $paidCompanies = (int) $connection->fetchOne(
            "SELECT COUNT(DISTINCT company_id) FROM subscription_payment WHERE status = 'approved'",
        );
        $monthStart = $now->setTimezone(new \DateTimeZone('Africa/Porto-Novo'))->modify('first day of this month')->setTime(0, 0);

        return $this->render('admin/dashboard.html.twig', [
            'pendingCompanies' => $companyRepository->count(['status' => CompanyStatus::Pending]),
            'pendingPayments' => $manager->getRepository(SubscriptionPayment::class)->count(['status' => 'pending']),
            'openReports' => $manager->getRepository(Report::class)->count(['status' => 'open']),
            'access' => $access,
            'verifiedCount' => count($verified),
            'paidCompanies' => $paidCompanies,
            'conversion' => count($verified) === 0 ? null : round($paidCompanies / count($verified) * 100, 1),
            'revenueTotal' => (int) $connection->fetchOne(
                "SELECT COALESCE(SUM(amount), 0) FROM subscription_payment WHERE status = 'approved'",
            ),
            'revenueMonth' => (int) $connection->fetchOne(
                "SELECT COALESCE(SUM(amount), 0) FROM subscription_payment WHERE status = 'approved' AND reviewed_at >= ?",
                [$monthStart->format('Y-m-d H:i:sP')],
            ),
        ]);
    }
}
