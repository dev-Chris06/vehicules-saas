<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\AuditLog;
use App\Entity\Company;
use App\Entity\CompanyStatus;
use App\Entity\SubscriptionSettings;
use App\Entity\User;
use App\Identity\IdentityDocuments;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[Route('/administration/entreprises')]
final class AdminCompanyController extends AbstractController
{
    #[Route('', name: 'admin_companies', methods: ['GET'])]
    public function index(Request $request, EntityManagerInterface $entityManager): Response
    {
        $page = max(1, min(10_000, $request->query->getInt('page', 1)));
        $perPage = 20;
        $repository = $entityManager->getRepository(Company::class);
        $companies = $repository->findBy(['status' => CompanyStatus::Pending], ['id' => 'DESC'], $perPage, ($page - 1) * $perPage);
        $total = $repository->count(['status' => CompanyStatus::Pending]);

        return $this->render('admin/companies.html.twig', [
            'companies' => $companies, 'page' => $page, 'pages' => max(1, (int) ceil($total / $perPage)), 'total' => $total,
        ]);
    }

    #[Route('/{id}/document', name: 'admin_company_document', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function document(int $id, EntityManagerInterface $entityManager, IdentityDocuments $documents, #[CurrentUser] User $user): Response
    {
        $company = $entityManager->find(Company::class, $id);
        if ($company?->identityDocument === null) {
            throw $this->createNotFoundException();
        }

        $entityManager->persist(new AuditLog($user, 'download_identity_document', 'company', $id));
        $entityManager->flush();

        return $documents->download($company->identityDocument, 'piece-identite-entreprise');
    }

    #[Route('/{id}/decision', name: 'admin_company_decision', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function decide(int $id, Request $request, EntityManagerInterface $entityManager, #[CurrentUser] User $user): Response
    {
        if (!$this->isCsrfTokenValid('company_decision_'.$id, $request->request->getString('_csrf_token'))) {
            throw $this->createAccessDeniedException();
        }

        try {
            $entityManager->wrapInTransaction(function (EntityManagerInterface $manager) use ($id, $request, $user): void {
                $company = $manager->find(Company::class, $id, LockMode::PESSIMISTIC_WRITE);
                if (!$company instanceof Company) {
                    throw $this->createNotFoundException();
                }

                $decision = $request->request->getString('decision');
                if ($decision === 'approve' && $company->identityDocument === null) {
                    throw new \DomainException('La pièce d’identité est requise pour valider le dossier.');
                }

                $settings = $manager->find(SubscriptionSettings::class, SubscriptionSettings::ID);
                if ($decision === 'approve') {
                    $manager->getConnection()->executeQuery('SELECT pg_advisory_xact_lock(1637336561)');
                    $duplicate = $manager->getConnection()->fetchOne(
                        'SELECT 1 FROM company WHERE verified_at IS NOT NULL AND (
                            (tax_identifier = :tax) OR (COALESCE(verification_phone, phone) = :phone AND identity_digest = :digest)
                        ) LIMIT 1',
                        ['tax' => $company->taxIdentifier, 'phone' => $company->verificationPhone ?? $company->phone, 'digest' => $company->identityDigest],
                    );
                    if ($duplicate) {
                        throw new \DomainException('Un dossier déjà validé possède les mêmes identifiants.');
                    }

                    $ownerWithCompany = $manager->getConnection()->fetchOne(
                        'SELECT 1 FROM membership mine
                         JOIN company owned ON owned.id = mine.company_id
                         WHERE mine.company_id <> :id AND mine.role = :owner AND owned.status = :verified
                           AND mine.user_id = (SELECT user_id FROM membership WHERE company_id = :id AND role = :owner LIMIT 1)
                         LIMIT 1',
                        ['id' => $id, 'owner' => 'owner', 'verified' => 'verified'],
                    );
                    if ($ownerWithCompany && $request->request->getString('override_trial') !== 'yes') {
                        throw new \DomainException('Ce propriétaire a déjà une entreprise vérifiée. Coche la dérogation pour accorder un nouvel essai.');
                    }
                    if ($ownerWithCompany) {
                        $manager->persist(new AuditLog($user, 'company_trial_override', 'company', $id));
                    }
                }

                match ($decision) {
                    'approve' => $company->approve(new \DateTimeImmutable('now'), $settings?->trialDays ?? 30),
                    'reject' => $company->reject($request->request->getString('reason')),
                    default => throw new \DomainException('Décision invalide.'),
                };
                $manager->persist(new AuditLog($user, 'company_'.$decision, 'company', $id));
            });
            $this->addFlash('notice', 'Décision enregistrée.');
        } catch (\DomainException $exception) {
            $this->addFlash('error', $exception->getMessage());
        }

        return $this->redirectToRoute('admin_companies', status: 303);
    }
}
