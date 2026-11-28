<?php

declare(strict_types=1);

namespace App\Tests;

use App\Entity\Company;
use App\Entity\CompanyRole;
use App\Entity\Membership;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class AdminTrialTest extends WebTestCase
{
    public function testAdminMustOverrideAnExistingTrial(): void
    {
        $browser = self::createClient();
        $manager = self::getContainer()->get(EntityManagerInterface::class);
        $suffix = bin2hex(random_bytes(6));
        $admin = new User('Admin essai', 'unused-in-test', 'admin-'.$suffix.'@example.test', '+22901'.random_int(10000000, 99999999), true);
        $owner = new User('Propriétaire essai', 'unused-in-test', 'owner-'.$suffix.'@example.test', '+22901'.random_int(10000000, 99999999));
        $owner->verifyPhone(new \DateTimeImmutable());
        $verified = new Company('Déjà vérifiée '.$suffix, 'deja-verifiee-'.$suffix, 'Cotonou', '+2290100000401');
        $verified->approve(new \DateTimeImmutable(), 30);
        $pending = new Company(
            'Nouvel essai '.$suffix, 'nouvel-essai-'.$suffix, 'Cotonou', '+2290100000402', null, null,
            str_repeat('9', 40).'.pdf', hash('sha256', 'essai-'.$suffix),
        );
        $manager->persist($admin);
        $manager->persist($owner);
        $manager->persist($verified);
        $manager->persist($pending);
        $manager->persist(new Membership($verified, $owner, CompanyRole::Owner));
        $manager->persist(new Membership($pending, $owner, CompanyRole::Owner));
        $manager->flush();
        $pendingId = $pending->getId();

        try {
            $browser->loginUser($admin);
            $browser->request('GET', '/administration');
            self::assertResponseIsSuccessful();
            self::assertSelectorTextContains('main', 'Tableau de bord');
            self::assertSelectorTextContains('main', 'Dossiers à valider');
            self::assertSelectorTextContains('main', 'Conversion essai');

            $browser->request('GET', '/administration/entreprises');
            $form = $browser->getCrawler()->filter('form[action="/administration/entreprises/'.$pendingId.'/decision"]')
                ->selectButton('Valider et démarrer l’essai')->form();
            $browser->submit($form);
            self::assertResponseRedirects('/administration/entreprises', 303);
            $browser->followRedirect();
            self::assertSelectorTextContains('[role="alert"]', 'déjà une entreprise vérifiée');
            $manager->clear();
            self::assertTrue($manager->find(Company::class, $pendingId)->isPending());

            $browser->request('GET', '/administration/entreprises');
            $form = $browser->getCrawler()->filter('form[action="/administration/entreprises/'.$pendingId.'/decision"]')
                ->selectButton('Valider et démarrer l’essai')->form();
            $browser->submit($form, ['override_trial' => 'yes']);
            self::assertResponseRedirects('/administration/entreprises', 303);
            $manager->clear();
            self::assertTrue($manager->find(Company::class, $pendingId)->isVerified());
        } finally {
            $connection = $manager->getConnection();
            $connection->delete('audit_log', ['entity' => 'company', 'entity_id' => $pendingId]);
            $connection->delete('company', ['id' => $pendingId]);
            $connection->delete('company', ['id' => $verified->getId()]);
            $connection->delete('app_user', ['id' => $admin->getId()]);
            $connection->delete('app_user', ['id' => $owner->getId()]);
        }
    }
}
