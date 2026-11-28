<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class ClientProfileController extends AbstractController
{
    #[Route('/mon-profil', name: 'client_profile', methods: ['GET', 'POST'])]
    public function profile(Request $request, #[CurrentUser] User $user, EntityManagerInterface $manager, UserRepository $users): Response
    {
        $values = ['name' => $user->getName(), 'email' => $user->getEmail() ?? ''];
        $error = null;

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('client_profile_'.$user->getId(), $request->request->getString('_csrf_token'))) {
                throw $this->createAccessDeniedException();
            }

            $values['name'] = trim($request->request->getString('name'));
            $values['email'] = trim($request->request->getString('email'));
            $email = $values['email'] === '' ? null : mb_strtolower($values['email']);

            try {
                $existing = $email === null ? null : $users->findOneBy(['email' => $email]);
                if ($existing !== null && $existing->getId() !== $user->getId()) {
                    throw new \InvalidArgumentException('Cette adresse e-mail est déjà utilisée par un autre compte.');
                }
                $user->updateProfile($values['name'], $email);
                $manager->flush();
                $this->addFlash('notice', 'Profil mis à jour.');

                return $this->redirectToRoute('client_profile', status: 303);
            } catch (\InvalidArgumentException $exception) {
                $error = $exception->getMessage();
            }
        }

        return $this->render('client/profile.html.twig', compact('user', 'values', 'error'));
    }
}
