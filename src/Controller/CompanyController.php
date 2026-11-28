<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Booking;
use App\Entity\BookingStatus;
use App\Entity\Company;
use App\Entity\CompanyRole;
use App\Entity\Membership;
use App\Entity\SubscriptionSettings;
use App\Entity\User;
use App\Entity\Vehicle;
use App\Fleet\VehiclePhotos;
use App\Identity\IdentityDocuments;
use App\Identity\PhoneNumber;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use App\Repository\MembershipRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\String\Slugger\AsciiSlugger;

final class CompanyController extends AbstractController
{
    #[Route('/entreprises', name: 'company_index', methods: ['GET'])]
    public function index(#[CurrentUser] User $user, MembershipRepository $memberships): Response
    {
        return $this->render('company/index.html.twig', ['memberships' => $memberships->forUser($user)]);
    }

    #[Route('/entreprises/nouvelle', name: 'company_create', methods: ['GET', 'POST'], priority: 10)]
    public function create(
        Request $request,
        #[CurrentUser] User $user,
        EntityManagerInterface $entityManager,
        IdentityDocuments $documents,
    ): Response {
        if (!$user->hasVerifiedPhone()) {
            throw $this->createAccessDeniedException();
        }

        $values = ['name' => '', 'city' => '', 'phone' => '', 'description' => '', 'taxId' => ''];
        $error = null;
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('company_create', $request->request->getString('_csrf_token'))) {
                throw $this->createAccessDeniedException();
            }

            foreach ($values as $key => $value) {
                $values[$key] = trim($request->request->getString($key));
            }
            $file = $request->files->get('identityDocument');
            $saved = null;

            try {
                if ($values['name'] === '' || mb_strlen($values['name']) > 150) {
                    throw new \InvalidArgumentException('Saisis le nom de l’entreprise (150 caractères maximum).');
                }
                if (!in_array($values['city'], Company::CITIES, true)) {
                    throw new \InvalidArgumentException('Choisis Cotonou ou Abomey-Calavi.');
                }
                if (mb_strlen($values['description']) > 1000 || mb_strlen($values['taxId']) > 50) {
                    throw new \InvalidArgumentException('La description ou l’identifiant fiscal est trop long.');
                }
                if (!$file instanceof UploadedFile) {
                    throw new \InvalidArgumentException('Ajoute la pièce d’identité du responsable.');
                }

                $phone = PhoneNumber::normalize($values['phone']);
                $slug = rtrim(substr((new AsciiSlugger())->slug($values['name'])->lower()->toString(), 0, 120), '-');
                $slug = ($slug === '' ? 'entreprise' : $slug).'-'.bin2hex(random_bytes(6));
                $saved = $documents->save($file);
                $taxId = preg_replace('/\s+/u', '', mb_strtoupper($values['taxId']));
                $company = new Company(
                    $values['name'],
                    $slug,
                    $values['city'],
                    $phone,
                    $values['description'] === '' ? null : $values['description'],
                    $taxId === '' ? null : $taxId,
                    $saved['name'],
                    $saved['digest'],
                );
                $entityManager->persist($company);
                $entityManager->persist(new Membership($company, $user, CompanyRole::Owner));
                $entityManager->flush();

                return $this->redirectToRoute('company_show', ['slug' => $company->slug], 303);
            } catch (\InvalidArgumentException $exception) {
                if ($saved !== null) {
                    $documents->remove($saved['name']);
                }
                $error = $exception->getMessage();
            } catch (\Throwable $exception) {
                if ($saved !== null) {
                    $documents->remove($saved['name']);
                }
                throw $exception;
            }
        }

        return $this->render('company/create.html.twig', ['values' => $values, 'cities' => Company::CITIES, 'error' => $error, 'trialDays' => $entityManager->find(SubscriptionSettings::class, SubscriptionSettings::ID)?->trialDays ?? 30]);
    }

    #[Route('/entreprises/{slug}', name: 'company_show', methods: ['GET'])]
    public function show(string $slug, #[CurrentUser] User $user, MembershipRepository $memberships, EntityManagerInterface $manager): Response
    {
        $membership = $memberships->forUserAndCompanySlug($user, $slug);
        if ($membership === null) {
            throw $this->createNotFoundException();
        }

        $checklist = null;
        $company = $membership->company;
        if ($membership->role === CompanyRole::Owner && $company->accessStatusAt(new \DateTimeImmutable()) === 'trial') {
            $published = $manager->getRepository(Vehicle::class)->count(['company' => $company, 'published' => true, 'archived' => false]);
            $responded = (int) $manager->createQueryBuilder()->select('COUNT(b.id)')->from(Booking::class, 'b')
                ->join('b.vehicle', 'v')->where('v.company = :company AND b.client IS NOT NULL AND b.status IN (:statuses)')
                ->setParameter('company', $company)->setParameter('statuses', array_column([
                    BookingStatus::Accepted, BookingStatus::Rejected, BookingStatus::Ongoing, BookingStatus::Completed,
                ], 'value'))->getQuery()->getSingleScalarResult() > 0;
            $checklist = ['published' => $published, 'responded' => $responded];
        }

        return $this->render('company/show.html.twig', compact('membership', 'checklist'));
    }

    #[Route('/entreprises/{slug}/preferences', name: 'company_preferences', methods: ['POST'])]
    public function preferences(string $slug, Request $request, #[CurrentUser] User $user, MembershipRepository $memberships, EntityManagerInterface $manager): Response
    {
        $membership = $memberships->forUserAndCompanySlug($user, $slug);
        if ($membership?->role !== CompanyRole::Owner || !$membership->company->isPublicAt(new \DateTimeImmutable())
            || !$this->isCsrfTokenValid('company_preferences_'.$slug, $request->request->getString('_csrf_token'))) {
            throw $this->createAccessDeniedException();
        }

        try {
            match ($request->request->getString('operation')) {
                'shared' => $membership->company->markSiteShared(),
                'timeout' => $membership->company->configureBookingTimeout($request->request->getInt('hours')),
                default => throw new \InvalidArgumentException('Opération indisponible.'),
            };
            $manager->flush();
            $this->addFlash('notice', 'Préférences enregistrées.');
        } catch (\InvalidArgumentException $exception) {
            $this->addFlash('error', $exception->getMessage());
        }

        return $this->redirectToRoute('company_show', ['slug' => $slug], 303);
    }
    #[Route('/entreprises/{slug}/profil', name: 'company_profile', methods: ['GET', 'POST'])]
    public function profile(string $slug, Request $request, #[CurrentUser] User $user, MembershipRepository $memberships, EntityManagerInterface $manager, VehiclePhotos $images): Response
    {
        $membership = $memberships->forUserAndCompanySlug($user, $slug);
        if ($membership?->role !== CompanyRole::Owner || !$membership->company->canPrepareFleetAt(new \DateTimeImmutable())) {
            throw $this->createNotFoundException();
        }
        $company = $membership->company;
        $values = ['name' => $company->name, 'city' => $company->city, 'phone' => $company->phone, 'description' => $company->description];
        $error = null;
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('profile_'.$slug, $request->request->getString('_csrf_token'))) {
                throw $this->createAccessDeniedException();
            }

            foreach (array_keys($values) as $key) {
                $values[$key] = trim($request->request->getString($key));
            }
            $newLogo = null;
            $oldLogo = null;
            try {
                $file = $request->files->get('logo');
                if ($file !== null && !$file instanceof UploadedFile) {
                    throw new \InvalidArgumentException('Le logo est invalide.');
                }
                if ($file !== null) {
                    $newLogo = $images->save($file);
                }
                $manager->wrapInTransaction(function (EntityManagerInterface $em) use ($company, $values, $newLogo, &$oldLogo): void {
                    $em->refresh($company, LockMode::PESSIMISTIC_WRITE);
                    if (!$company->canPrepareFleetAt(new \DateTimeImmutable())) {
                        throw $this->createAccessDeniedException();
                    }
                    $oldLogo = $company->logo;
                    $company->updateProfile(
                        $values['name'], $values['city'], PhoneNumber::normalize($values['phone']),
                        $values['description'] === '' ? null : $values['description'], $newLogo,
                    );
                });
            } catch (\Throwable $exception) {
                if ($newLogo !== null) {
                    $images->remove($newLogo);
                }
                if (!$exception instanceof \InvalidArgumentException) {
                    throw $exception;
                }
                $error = $exception->getMessage();
            }

            if ($error === null) {
                if ($newLogo !== null && $oldLogo !== null) {
                    $images->remove($oldLogo);
                }
                $this->addFlash('notice', 'Profil mis à jour.');

                return $this->redirectToRoute('company_show', ['slug' => $slug], 303);
            }
        }

        return $this->render('company/profile.html.twig', ['company' => $company, 'values' => $values, 'cities' => Company::CITIES, 'error' => $error]);
    }

}
