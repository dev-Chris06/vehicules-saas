<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Identity\EmailVerification;
use App\Identity\PhoneNumber;
use App\Identity\PhoneVerification;
use App\Identity\PhoneVerificationUnavailable;
use App\Repository\UserRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;

final class RegistrationController extends AbstractController
{
    private const SIGNUP = 'pending_registration';

    #[Route('/inscription', name: 'app_register', methods: ['GET', 'POST'])]
    public function register(
        Request $request,
        UserPasswordHasherInterface $hasher,
        PhoneVerification $verification,
        EmailVerification $emailVerification,
        UserRepository $users,
        #[Autowire(service: 'limiter.signup_ip')] RateLimiterFactoryInterface $ipLimiter,
        #[Autowire(service: 'limiter.signup_phone')] RateLimiterFactoryInterface $phoneLimiter,
    ): Response {
        if ($this->getUser() !== null) {
            return $this->redirectToRoute('company_index');
        }

        $error = null;
        $name = '';
        $phoneInput = '';
        $email = '';
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('register', $request->request->getString('_csrf_token'))) {
                throw $this->createAccessDeniedException();
            }

            $name = trim($request->request->getString('name'));
            $phoneInput = $request->request->getString('phone');
            $email = mb_strtolower(trim($request->request->getString('email')));
            $password = $request->request->getString('password');
            if (!$ipLimiter->create($request->getClientIp() ?? 'unknown')->consume()->isAccepted()) {
                return $this->render('security/register.html.twig', [
                    'name' => $name, 'phone' => $phoneInput, 'email' => $email, 'error' => 'Trop de demandes. Réessaie dans quinze minutes.',
                ], new Response(status: 429));
            }

            try {
                $phone = PhoneNumber::normalize($phoneInput);
                if (!str_starts_with($phone, '+229')) {
                    throw new \InvalidArgumentException('Saisis un numéro béninois à dix chiffres.');
                }
                if (mb_strlen($password) < 12 || strlen($password) > 72) {
                    throw new \InvalidArgumentException('Choisis un mot de passe de 12 caractères minimum et de 72 octets maximum.');
                }

                $user = new User($name, '', $email === '' ? null : $email, $phone);

                if ($users->loadUserByIdentifier($phone) !== null || !$phoneLimiter->create(hash('sha256', $phone))->consume()->isAccepted()) {
                    throw new \InvalidArgumentException('La vérification ne peut pas être lancée. Si tu as déjà un compte, tu peux te connecter.');
                }

                $emailResult = null;
                if ($email !== '') {
                    if ($users->loadUserByIdentifier($email) !== null || !$phoneLimiter->create('email:'.hash('sha256', $email))->consume()->isAccepted()) {
                        throw new \InvalidArgumentException('La vérification e-mail ne peut pas être lancée. Tu peux poursuivre avec ton téléphone.');
                    }
                    try {
                        $emailResult = $emailVerification->start($email);
                    } catch (\RuntimeException $exception) {
                        throw new \InvalidArgumentException($exception->getMessage());
                    }
                }

                $result = $verification->start($phone);
                $request->getSession()->set(self::SIGNUP, [
                    'name' => $name,
                    'phone' => $phone,
                    'email' => $email === '' ? null : $email,
                    'emailReference' => $emailResult['reference'] ?? null,
                    'passwordHash' => $hasher->hashPassword($user, $password),
                    'reference' => $result['reference'],
                    'expiresAt' => time() + 600,
                    'attempts' => 0,
                ]);
                if ($result['localCode'] !== null) {
                    $request->getSession()->getFlashBag()->set('local_phone_code', $result['localCode']);
                }

                if (isset($emailResult['localCode'])) {
                    $request->getSession()->getFlashBag()->set('local_email_code', $emailResult['localCode']);
                }

                return $this->redirectToRoute('app_verify_phone', status: 303);
            } catch (\InvalidArgumentException|PhoneVerificationUnavailable $exception) {
                $error = $exception->getMessage();
            }
        }

        return $this->render('security/register.html.twig', ['name' => $name, 'phone' => $phoneInput, 'email' => $email, 'error' => $error]);
    }

    #[Route('/inscription/verifier', name: 'app_verify_phone', methods: ['GET', 'POST'])]
    public function verify(Request $request, PhoneVerification $verification, EmailVerification $emailVerification, EntityManagerInterface $entityManager): Response
    {
        $session = $request->getSession();
        $signup = $session->get(self::SIGNUP);
        if (!is_array($signup) || $signup['expiresAt'] <= time() || $signup['attempts'] >= 5) {
            $session->remove(self::SIGNUP);
            $this->addFlash('notice', 'La vérification a expiré ou atteint la limite d’essais. Recommence l’inscription.');

            return $this->redirectToRoute('app_register', status: 303);
        }

        $error = null;
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('verify_phone', $request->request->getString('_csrf_token'))) {
                throw $this->createAccessDeniedException();
            }

            $code = trim($request->request->getString('code'));
            ++$signup['attempts'];
            $session->set(self::SIGNUP, $signup);

            try {
                if (($signup['emailReference'] ?? null) !== null && !$emailVerification->check(
                    $signup['emailReference'], $signup['email'], trim($request->request->getString('emailCode')),
                )) {
                    return $this->render('security/verify.html.twig', [
                        'phone' => $signup['phone'], 'email' => $signup['email'], 'error' => 'Code e-mail incorrect.',
                    ], new Response(status: 422));
                }
                if (!preg_match('/^[0-9]{6}$/D', $code) || !$verification->check($signup['reference'], $signup['phone'], $code)) {
                    return $this->render('security/verify.html.twig', [
                        'phone' => $signup['phone'], 'email' => $signup['email'] ?? null, 'error' => 'Code incorrect. Vérifie les six chiffres et réessaie.',
                    ], new Response(status: 422));
                }

                $session->remove(self::SIGNUP);
                $user = new User($signup['name'], $signup['passwordHash'], $signup['email'] ?? null, $signup['phone']);
                $user->verifyPhone(new \DateTimeImmutable('now', new \DateTimeZone('UTC')));
                $entityManager->persist($user);
                $entityManager->flush();

                $this->addFlash('notice', 'Ton numéro est vérifié. Tu peux maintenant te connecter.');

                return $this->redirectToRoute('app_login', status: 303);
            } catch (UniqueConstraintViolationException) {
                $this->addFlash('notice', 'Un identifiant est déjà associé à un compte. Connecte-toi pour continuer.');

                return $this->redirectToRoute('app_login', status: 303);
            } catch (PhoneVerificationUnavailable $exception) {
                $error = $exception->getMessage();
            }
        }

        return $this->render('security/verify.html.twig', ['phone' => $signup['phone'], 'email' => $signup['email'] ?? null, 'error' => $error]);
    }
}
