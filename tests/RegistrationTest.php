<?php

declare(strict_types=1);

namespace App\Tests;

use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class RegistrationTest extends WebTestCase
{
    public function testRegistrationRequiresCorrectCodeAndAllowsLogin(): void
    {
        $browser = self::createClient();
        $clientIp = '192.0.2.'.random_int(1, 254);
        $browser->setServerParameter('REMOTE_ADDR', $clientIp);
        $phone = '+22901'.random_int(10000000, 99999999);
        $password = 'Mot de passe de test';
        $email = bin2hex(random_bytes(6)).'@example.test';

        try {
            $browser->request('GET', '/inscription');
            $browser->submitForm('Recevoir le code', [
                'name' => 'Compte de test',
                'phone' => substr($phone, 4),
                'email' => $email,
                'password' => $password,
            ]);
            self::assertResponseRedirects('/inscription/verifier', 303);
            $browser->followRedirect();
            $code = $browser->getCrawler()->filter('[data-local-code]')->text();
            $mailCode = $browser->getCrawler()->filter('[data-local-email-code]')->text();

            $browser->submitForm('Vérifier le code', ['code' => '000000', 'emailCode' => $mailCode]);
            self::assertResponseStatusCodeSame(422);
            self::assertSelectorTextContains('[role="alert"]', 'Code incorrect');
            self::assertNull(self::getContainer()->get(UserRepository::class)->loadUserByIdentifier($phone));

            $browser->submitForm('Vérifier le code', ['code' => $code, 'emailCode' => $mailCode]);
            self::assertResponseRedirects('/connexion', 303);
            $browser->followRedirect();
            self::assertSelectorTextContains('[role="status"]', 'Ton numéro est vérifié');

            $user = self::getContainer()->get(UserRepository::class)->loadUserByIdentifier($phone);
            self::assertInstanceOf(User::class, $user);
            self::assertTrue($user->hasVerifiedPhone());
            self::assertSame($email, $user->getEmail());

            $browser->submitForm('Se connecter', ['_username' => substr($phone, 4), '_password' => $password]);
            self::assertResponseRedirects('/entreprises');
            $browser->followRedirect();
            self::assertSelectorTextContains('h1', 'Mes entreprises');
            self::assertSelectorTextContains('main a.button', 'Créer une entreprise');

            $browser->submitForm('Se déconnecter');
            $browser->request('GET', '/mot-de-passe-oublie');
            $browser->submitForm('Recevoir le code', ['identifier' => $email]);
            self::assertResponseRedirects('/mot-de-passe-oublie/verifier', 303);
            $browser->followRedirect();
            $resetCode = $browser->getCrawler()->filter('[data-local-reset-code]')->text();
            $newPassword = 'Autre mot de passe de test';
            $browser->submitForm('Changer le mot de passe', ['code' => $resetCode, 'password' => $newPassword]);
            self::assertResponseRedirects('/connexion', 303);
            $browser->followRedirect();
            $browser->submitForm('Se connecter', ['_username' => $email, '_password' => $newPassword]);
            self::assertResponseRedirects('/entreprises');

        } finally {
            self::getContainer()->get(EntityManagerInterface::class)->getConnection()->delete('app_user', ['phone' => $phone]);
        }
    }
}
