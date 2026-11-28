<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\CompanyInvitation;
use App\Entity\CompanyRole;
use App\Entity\Membership;
use App\Entity\User;
use App\Identity\PhoneNumber;
use App\Repository\MembershipRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class TeamController extends AbstractController
{
    public function __construct(private readonly EntityManagerInterface $manager, private readonly MembershipRepository $memberships)
    {
    }

    #[Route('/entreprises/{slug}/equipe', name: 'team_index', methods: ['GET', 'POST'])]
    public function index(string $slug, Request $request, #[CurrentUser] User $user): Response
    {
        $membership = $this->memberships->forUserAndCompanySlug($user, $slug);
        if ($membership?->role !== CompanyRole::Owner) {
            throw $this->createNotFoundException();
        }
        $company = $membership->company;
        $active = $company->isPublicAt(new \DateTimeImmutable());

        if ($request->isMethod('POST')) {
            if (!$active || !$this->isCsrfTokenValid('invite_'.$slug, $request->request->getString('_csrf_token'))) {
                throw $this->createAccessDeniedException();
            }
            try {
                $phone = PhoneNumber::normalize($request->request->getString('phone'));
                $role = CompanyRole::tryFrom($request->request->getString('role'));
                if ($role === null || $role === CompanyRole::Owner) {
                    throw new \InvalidArgumentException('Choisis un rôle pour l’invitation.');
                }

                $token = bin2hex(random_bytes(32));
                $this->manager->wrapInTransaction(function (EntityManagerInterface $em) use ($company, $phone, $role, $token): void {
                    $em->refresh($company, LockMode::PESSIMISTIC_READ);
                    if (!$company->isPublicAt(new \DateTimeImmutable())) {
                        throw new \DomainException('L’entreprise n’a plus accès aux invitations.');
                    }
                    $em->persist(new CompanyInvitation($company, $phone, $role, hash('sha256', $token), new \DateTimeImmutable('+7 days')));
                });
                $this->addFlash('invitation_link', $this->generateUrl('team_accept', ['token' => $token], referenceType: UrlGeneratorInterface::ABSOLUTE_URL));
            } catch (\InvalidArgumentException|\DomainException $exception) {
                $this->addFlash('error', $exception->getMessage());
            }

            return $this->redirectToRoute('team_index', ['slug' => $slug], 303);
        }

        return $this->render('company/team.html.twig', ['company' => $company, 'members' => $this->memberships->forCompany($company), 'active' => $active]);
    }

    #[Route('/entreprises/{slug}/equipe/{id}/retirer', name: 'team_remove', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function remove(string $slug, int $id, Request $request, #[CurrentUser] User $user): Response
    {
        $owner = $this->memberships->forUserAndCompanySlug($user, $slug);
        if ($owner?->role !== CompanyRole::Owner || !$owner->company->isPublicAt(new \DateTimeImmutable())
            || !$this->isCsrfTokenValid('team_remove_'.$id, $request->request->getString('_csrf_token'))) {
            throw $this->createAccessDeniedException();
        }

        $member = $this->memberships->findOneBy(['id' => $id, 'company' => $owner->company]);
        if (!$member instanceof Membership || $member->role === CompanyRole::Owner) {
            throw $this->createNotFoundException();
        }
        $this->manager->remove($member);
        $this->manager->flush();
        $this->addFlash('notice', 'Accès retiré.');

        return $this->redirectToRoute('team_index', ['slug' => $slug], 303);
    }

    #[Route('/equipe/invitation/{token}', name: 'team_accept', requirements: ['token' => '[a-f0-9]{64}'], methods: ['GET', 'POST'])]
    public function accept(string $token, Request $request, #[CurrentUser] User $user): Response
    {
        $hash = hash('sha256', $token);
        $invite = $this->manager->getRepository(CompanyInvitation::class)->findOneBy(['tokenHash' => $hash]);
        if ($invite === null || !$invite->isAvailable(new \DateTimeImmutable()) || !$user->hasVerifiedPhone() || $user->getPhone() !== $invite->phone) {
            throw $this->createNotFoundException();
        }

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('accept_'.$token, $request->request->getString('_csrf_token'))) {
                throw $this->createAccessDeniedException();
            }
            try {
                $this->manager->wrapInTransaction(function (EntityManagerInterface $em) use ($invite, $user): void {
                    $em->refresh($invite->company, LockMode::PESSIMISTIC_READ);
                    $em->refresh($invite, LockMode::PESSIMISTIC_WRITE);
                    $em->persist($invite->accept($user, new \DateTimeImmutable()));
                });

                return $this->redirectToRoute('company_show', ['slug' => $invite->company->slug], 303);
            } catch (UniqueConstraintViolationException) {
                return $this->redirectToRoute('company_show', ['slug' => $invite->company->slug], 303);
            } catch (\DomainException) {
                throw $this->createNotFoundException();
            }
        }

        return $this->render('company/invitation.html.twig', ['invitation' => $invite, 'token' => $token], new Response(headers: ['Referrer-Policy' => 'no-referrer']));
    }
}
