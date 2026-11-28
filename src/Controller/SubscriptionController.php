<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Company;
use App\Entity\CompanyRole;
use App\Entity\SubscriptionPayment;
use App\Entity\SubscriptionSettings;
use App\Entity\User;
use App\Identity\IdentityDocuments;
use App\Repository\MembershipRepository;
use App\Subscription\Pdf;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[Route('/entreprises/{slug}/abonnement')]
final class SubscriptionController extends AbstractController
{
    public function __construct(private readonly EntityManagerInterface $entityManager, private readonly MembershipRepository $memberships)
    {
    }

    #[Route('', name: 'subscription_index', methods: ['GET', 'POST'])]
    public function index(string $slug, Request $request, #[CurrentUser] User $user, IdentityDocuments $documents): Response
    {
        $company = $this->company($user, $slug);
        $settings = $this->entityManager->find(SubscriptionSettings::class, SubscriptionSettings::ID) ?? new SubscriptionSettings();
        $canSubscribe = $company->isVerified() && $company->suspensionReason === null && $settings->mobileNumber !== null;
        $error = null;

        if ($request->isMethod('POST')) {
            if (!$canSubscribe || !$this->isCsrfTokenValid('subscription_'.$slug, $request->request->getString('_csrf_token'))) {
                throw $this->createAccessDeniedException();
            }

            $saved = null;
            try {
                $months = $request->request->getInt('months');
                $amount = $settings->price($months);
                $reference = strtoupper(trim($request->request->getString('reference')));
                $file = $request->files->get('proof');
                if ($file !== null && !$file instanceof UploadedFile) {
                    throw new \InvalidArgumentException('Le justificatif est invalide.');
                }
                $saved = $file === null ? null : $documents->save($file);
                $this->entityManager->wrapInTransaction(function (EntityManagerInterface $manager) use ($company, $months, $amount, $reference, $settings, $saved): void {
                    $manager->refresh($company, LockMode::PESSIMISTIC_READ);
                    if (!$company->isVerified() || $company->suspensionReason !== null) {
                        throw new \DomainException('Cette entreprise ne peut pas souscrire actuellement.');
                    }
                    $manager->persist(new SubscriptionPayment($company, $months, $amount, $reference, $settings->mobileNumber, $saved['name'] ?? null));
                });
                $this->addFlash('notice', 'La référence a été envoyée à l’administration pour vérification.');

                return $this->redirectToRoute('subscription_index', ['slug' => $slug], 303);
            } catch (\Throwable $exception) {
                if ($saved !== null) {
                    $documents->remove($saved['name']);
                }
                if ($exception instanceof UniqueConstraintViolationException) {
                    $this->addFlash('error', 'Cette référence est déjà enregistrée.');
                } elseif ($exception instanceof \InvalidArgumentException || $exception instanceof \DomainException) {
                    $this->addFlash('error', $exception->getMessage());
                } else {
                    throw $exception;
                }

                return $this->redirectToRoute('subscription_index', ['slug' => $slug], 303);
            }
        }

        $payments = $this->entityManager->getRepository(SubscriptionPayment::class)->findBy(['company' => $company], ['id' => 'DESC']);
        $durations = SubscriptionSettings::DURATIONS;
        $status = $company->accessStatusAt(new \DateTimeImmutable());
        $end = $company->accessEndsAt();
        $days = $end === null ? null : max(0, (int) ceil(($end->getTimestamp() - time()) / 86400));

        return $this->render('subscription/index.html.twig', compact('company', 'status', 'settings', 'payments', 'durations', 'canSubscribe', 'days'));
    }

    #[Route('/recus/{id}', name: 'subscription_receipt', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function receipt(string $slug, int $id, #[CurrentUser] User $user, Pdf $pdf): Response
    {
        $payment = $this->entityManager->getRepository(SubscriptionPayment::class)->findOneBy([
            'id' => $id, 'company' => $this->company($user, $slug), 'status' => 'approved',
        ]);
        if ($payment === null) {
            throw $this->createNotFoundException();
        }

        return $pdf->download('pdf/receipt.html.twig', ['payment' => $payment], 'recu-abonnement-'.$id.'.pdf');
    }

    private function company(User $user, string $slug): Company
    {
        $membership = $this->memberships->forUserAndCompanySlug($user, $slug);
        if ($membership?->role !== CompanyRole::Owner) {
            throw $this->createNotFoundException();
        }

        return $membership->company;
    }
}
