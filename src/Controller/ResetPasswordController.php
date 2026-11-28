<?php

declare(strict_types=1);

namespace App\Controller;

use App\Identity\EmailVerification;
use App\Identity\PhoneNumber;
use App\Identity\PhoneVerification;
use App\Identity\PhoneVerificationUnavailable;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;

final class ResetPasswordController extends AbstractController
{
    private const SESSION_KEY = 'pending_password_reset';

    #[Route('/mot-de-passe-oublie', name: 'password_reset', methods: ['GET', 'POST'])]
    public function start(
        Request $request,
        UserRepository $users,
        PhoneVerification $verification,
        EmailVerification $emailVerification,
        #[Autowire(service: 'limiter.signup_ip')] RateLimiterFactoryInterface $ipLimiter,
        #[Autowire(service: 'limiter.signup_phone')] RateLimiterFactoryInterface $phoneLimiter,
    ): Response {
        $error = null;
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('password_reset', $request->request->getString('_csrf_token'))) {
                throw $this->createAccessDeniedException();
            }

            try {
                $identifier = mb_strtolower(trim($request->request->getString('identifier')));
                $email = str_contains($identifier, '@');
                if ($email && (strlen($identifier) > 254 || !filter_var($identifier, FILTER_VALIDATE_EMAIL))) {
                    throw new \InvalidArgumentException('Adresse e-mail invalide.');
                }
                if (!$email) {
                    $identifier = PhoneNumber::normalize($identifier);
                }
                if (!$ipLimiter->create('reset:'.($request->getClientIp() ?? 'unknown'))->consume()->isAccepted()
                    || !$phoneLimiter->create('reset:'.hash('sha256', $identifier))->consume()->isAccepted()) {
                    throw new \InvalidArgumentException('Trop de demandes. Réessaie dans quinze minutes.');
                }

                $request->getSession()->remove(self::SESSION_KEY);
                $user = $users->loadUserByIdentifier($identifier);
                $result = null;
                if ($user !== null) {
                    try {
                        if ($email) {
                            $result = $emailVerification->start($identifier);
                        } elseif ($user->hasVerifiedPhone()) {
                            $result = $verification->start($identifier);
                        }
                    } catch (\RuntimeException) {
                        $result = null;
                    }
                }

                $request->getSession()->set(self::SESSION_KEY, [
                    'identifier' => $identifier, 'email' => $email, 'reference' => $result['reference'] ?? null,
                    'expiresAt' => time() + 600, 'attempts' => 0,
                ]);
                if (isset($result['localCode'])) {
                    $request->getSession()->getFlashBag()->set('local_reset_code', $result['localCode']);
                }

                return $this->redirectToRoute('password_reset_verify', status: 303);
            } catch (\InvalidArgumentException $exception) {
                $error = $exception->getMessage();
            }
        }

        return $this->render('security/reset.html.twig', ['error' => $error, 'verifying' => false]);
    }

    #[Route('/mot-de-passe-oublie/verifier', name: 'password_reset_verify', methods: ['GET', 'POST'])]
    public function verify(Request $request, UserRepository $users, PhoneVerification $verification, EmailVerification $emailVerification, UserPasswordHasherInterface $hasher, EntityManagerInterface $manager): Response
    {
        $session = $request->getSession();
        $pending = $session->get(self::SESSION_KEY);
        if (!is_array($pending) || !isset($pending['identifier']) || $pending['expiresAt'] <= time() || $pending['attempts'] >= 5) {
            $session->remove(self::SESSION_KEY);

            return $this->redirectToRoute('password_reset', status: 303);
        }

        $error = null;
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('reset_verify', $request->request->getString('_csrf_token'))) {
                throw $this->createAccessDeniedException();
            }

            $code = trim($request->request->getString('code'));
            $password = $request->request->getString('password');
            ++$pending['attempts'];
            $session->set(self::SESSION_KEY, $pending);

            try {
                if (mb_strlen($password) < 12 || strlen($password) > 72) {
                    throw new \InvalidArgumentException('Le mot de passe doit contenir au moins 12 caractères et au plus 72 octets.');
                }
                $user = $users->loadUserByIdentifier($pending['identifier']);
                if ($pending['reference'] === null || $user === null || !preg_match('/^[0-9]{6}$/D', $code)) {
                    throw new \InvalidArgumentException('Code incorrect ou expiré.');
                }
                $valid = $pending['email']
                    ? $emailVerification->check($pending['reference'], $pending['identifier'], $code)
                    : $user->hasVerifiedPhone() && $verification->check($pending['reference'], $pending['identifier'], $code);
                if (!$valid) {
                    throw new \InvalidArgumentException('Code incorrect ou expiré.');
                }

                $user->replacePasswordHash($hasher->hashPassword($user, $password));
                $manager->flush();
                $session->remove(self::SESSION_KEY);
                $this->addFlash('notice', 'Ton mot de passe a été modifié.');

                return $this->redirectToRoute('app_login', status: 303);
            } catch (\InvalidArgumentException|PhoneVerificationUnavailable $exception) {
                $error = $exception->getMessage();
            }
        }

        return $this->render('security/reset.html.twig', ['error' => $error, 'verifying' => true]);
    }
}
