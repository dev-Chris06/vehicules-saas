<?php

declare(strict_types=1);

namespace App\Tests;

use App\Entity\Company;
use App\Entity\CompanyRole;
use App\Entity\Membership;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class CompanyAccessTest extends WebTestCase
{
    private const PASSWORD = 'Un mot de passe de test';

    private string $companySlug;
    private string $otherCompanySlug;
    private string $email;
    private string $phone;

    public function testUserCanOpenOnlyTheirCompanies(): void
    {
        $browser = self::createClient();
        $this->createCompanies();

        $browser->request('GET', '/entreprises');
        self::assertResponseRedirects('/connexion');

        $browser->followRedirect();
        $browser->submitForm('Se connecter', [
            '_username' => strtoupper($this->email),
            '_password' => self::PASSWORD,
        ]);
        self::assertResponseRedirects('/entreprises');
        $browser->followRedirect();
        self::assertSelectorTextContains('main li', 'Entreprise membre');
        self::assertSelectorTextNotContains('main', 'Entreprise extérieure');

        $browser->request('GET', '/entreprises/'.$this->companySlug);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'Gestionnaire');

        $browser->request('GET', '/entreprises/'.$this->otherCompanySlug);
        self::assertResponseStatusCodeSame(404);
    }

    public function testPhoneLoginRequiresCsrfAndUserCanLogOut(): void
    {
        $browser = self::createClient();
        $this->createCompanies();

        $browser->request('POST', '/connexion', [
            '_username' => substr($this->phone, 4),
            '_password' => self::PASSWORD,
        ]);
        self::assertResponseRedirects('/connexion');
        $browser->followRedirect();
        self::assertSelectorExists('[role="alert"]');

        $browser->submitForm('Se connecter', [
            '_username' => substr($this->phone, 4),
            '_password' => self::PASSWORD,
        ]);
        self::assertResponseRedirects('/entreprises');
        $browser->followRedirect();
        self::assertSelectorTextContains('main li', 'Entreprise membre');

        $browser->submitForm('Se déconnecter');
        self::assertResponseRedirects('/connexion');
        $browser->request('GET', '/entreprises');
        self::assertResponseRedirects('/connexion');
    }

    protected function tearDown(): void
    {
        if (isset($this->email)) {
            $connection = self::getContainer()->get(EntityManagerInterface::class)->getConnection();
            $connection->delete('app_user', ['email' => $this->email]);
            $connection->delete('company', ['slug' => $this->companySlug]);
            $connection->delete('company', ['slug' => $this->otherCompanySlug]);
        }

        parent::tearDown();
    }

    private function createCompanies(): void
    {
        $suffix = bin2hex(random_bytes(6));
        $this->companySlug = 'entreprise-membre-'.$suffix;
        $this->otherCompanySlug = 'entreprise-exterieure-'.$suffix;
        $this->email = $suffix.'@example.test';
        $this->phone = '+22901'.random_int(10000000, 99999999);

        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $user = new User('Gestionnaire de test', '', $this->email, $this->phone);
        $user->replacePasswordHash($hasher->hashPassword($user, self::PASSWORD));
        $company = new Company('Entreprise membre', $this->companySlug, 'Cotonou');
        $otherCompany = new Company('Entreprise extérieure', $this->otherCompanySlug, 'Abomey-Calavi');

        $entityManager->persist($user);
        $entityManager->persist($company);
        $entityManager->persist($otherCompany);
        $entityManager->persist(new Membership($company, $user, CompanyRole::Manager));
        $entityManager->flush();
    }
}
