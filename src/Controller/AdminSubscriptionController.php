<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\AuditLog;
use App\Entity\Company;
use App\Entity\CompanyRole;
use App\Entity\SubscriptionPayment;
use App\Entity\SubscriptionSettings;
use App\Entity\User;
use App\Identity\IdentityDocuments;
use App\Identity\PhoneNumber;
use App\Notification\Notifications;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[Route('/administration/abonnements')]
final class AdminSubscriptionController extends AbstractController
{
    #[Route('', name: 'admin_subscriptions', methods: ['GET'])]
    public function index(Request $request, EntityManagerInterface $manager): Response
    {
        $page = max(1, min(10_000, $request->query->getInt('page', 1)));
        $perPage = 20;
        $repository = $manager->getRepository(Company::class);
        $payments = $manager->getRepository(SubscriptionPayment::class)->findBy(['status' => 'pending'], ['id' => 'ASC']);
        $companies = $repository->findBy([], ['name' => 'ASC'], $perPage, ($page - 1) * $perPage);
        $companyTotal = $repository->count([]);

        return $this->render('admin/subscriptions.html.twig', [
            'payments' => $payments, 'companies' => $companies,
            'page' => $page, 'pages' => max(1, (int) ceil($companyTotal / $perPage)), 'companyTotal' => $companyTotal,
        ]);
    }

    #[Route('/parametres', name: 'admin_subscription_settings', methods: ['GET', 'POST'])]
    public function settings(Request $request, EntityManagerInterface $manager): Response
    {
        $settings = $manager->find(SubscriptionSettings::class, SubscriptionSettings::ID) ?? new SubscriptionSettings();
        $error = null;
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('subscription_settings', $request->request->getString('_csrf_token'))) {
                throw $this->createAccessDeniedException();
            }

            try {
                $settings->configure(
                    $request->request->getInt('trialDays'),
                    PhoneNumber::normalize($request->request->getString('mobileNumber')),
                    $request->request->getInt('oneMonth'),
                    $request->request->getInt('threeMonths'),
                    $request->request->getInt('twelveMonths'),
                );
                $manager->persist($settings);
                $manager->flush();
                $this->addFlash('notice', 'Paramètres enregistrés.');

                return $this->redirectToRoute('admin_subscriptions', status: 303);
            } catch (\DomainException|\InvalidArgumentException $exception) {
                $error = $exception->getMessage();
            }
        }

        return $this->render('admin/subscription-settings.html.twig', compact('settings', 'error'));
    }

    #[Route('/paiements/{id}/justificatif', name: 'admin_payment_proof', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function proof(int $id, EntityManagerInterface $manager, IdentityDocuments $documents, #[CurrentUser] User $user): Response
    {
        $payment = $manager->find(SubscriptionPayment::class, $id);
        if ($payment?->proof === null) {
            throw $this->createNotFoundException();
        }

        $manager->persist(new AuditLog($user, 'download_payment_proof', 'subscription_payment', $id));
        $manager->flush();
        return $documents->download($payment->proof, 'justificatif');
    }

    #[Route('/paiements/{id}', name: 'admin_payment_review', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function review(int $id, Request $request, #[CurrentUser] User $user, EntityManagerInterface $manager, Notifications $notifications): Response
    {
        if (!$this->isCsrfTokenValid('payment_review_'.$id, $request->request->getString('_csrf_token'))) {
            throw $this->createAccessDeniedException();
        }

        $payment = $manager->find(SubscriptionPayment::class, $id);
        if ($payment === null) {
            throw $this->createNotFoundException();
        }

        try {
            $manager->wrapInTransaction(function (EntityManagerInterface $em) use ($payment, $request, $user, $notifications): void {
                $em->refresh($payment->company, LockMode::PESSIMISTIC_WRITE);
                $em->refresh($payment, LockMode::PESSIMISTIC_WRITE);
                $payment->review($user, $request->request->getString('decision'), $request->request->getString('reason'), new \DateTimeImmutable());
                $notifications->toCompany(
                    $payment->company, 'payment-'.$payment->getId().'-'.$payment->status,
                    'Paiement d’abonnement',
                    $payment->status === 'approved'
                        ? 'Ton paiement est validé. Le reçu PDF est disponible dans Mon abonnement.'
                        : 'Ton paiement a été rejeté. Le motif est disponible dans Mon abonnement.',
                    roles: [CompanyRole::Owner],
                );
                $em->persist(new AuditLog($user, 'payment_'.$payment->status, 'subscription_payment', $payment->getId()));
            });
            $this->addFlash('notice', 'Paiement traité.');
        } catch (\DomainException $exception) {
            $this->addFlash('error', $exception->getMessage());
        }

        return $this->redirectToRoute('admin_subscriptions', status: 303);
    }

    #[Route('/entreprises/{id}', name: 'admin_company_access', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function access(int $id, Request $request, EntityManagerInterface $manager, #[CurrentUser] User $user): Response
    {
        if (!$this->isCsrfTokenValid('admin_company_access_'.$id, $request->request->getString('_csrf_token'))) {
            throw $this->createAccessDeniedException();
        }

        try {
            $manager->wrapInTransaction(function (EntityManagerInterface $em) use ($id, $request, $user): void {
                $company = $em->find(Company::class, $id, LockMode::PESSIMISTIC_WRITE);
                if ($company === null) {
                    throw $this->createNotFoundException();
                }

                $decision = $request->request->getString('decision');
                match ($decision) {
                    'suspend' => $company->suspend($request->request->getString('reason')),
                    'reactivate' => $company->reactivate(),
                    'extend_trial' => $company->extendTrial($request->request->getInt('days'), new \DateTimeImmutable()),
                    default => throw new \DomainException('Action inconnue.'),
                };
                $em->persist(new AuditLog($user, 'company_'.$decision, 'company', $id));
            });
            $this->addFlash('notice', 'Accès mis à jour.');
        } catch (\DomainException $exception) {
            $this->addFlash('error', $exception->getMessage());
        }

        return $this->redirectToRoute('admin_subscriptions', status: 303);
    }
}
