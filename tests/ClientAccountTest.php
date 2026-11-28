<?php

declare(strict_types=1);

namespace App\Tests;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class ClientAccountTest extends WebTestCase
{
    public function testClientCanUpdateNameAndEmailButNotUseAnotherAccountEmail(): void
    {
        $browser = self::createClient();
        $manager = self::getContainer()->get(EntityManagerInterface::class);
        $suffix = bin2hex(random_bytes(6));
        $user = new User('Client profil '.$suffix, 'unused-in-test', 'profil-'.$suffix.'@example.test', '+22901'.random_int(10000000, 99999999));
        $user->verifyPhone(new \DateTimeImmutable());
        $other = new User('Autre client '.$suffix, 'unused-in-test', 'autre-'.$suffix.'@example.test', '+22901'.random_int(10000000, 99999999));
        $manager->persist($user);
        $manager->persist($other);
        $manager->flush();
        $userId = $user->getId();
        $otherEmail = $other->getEmail();

        try {
            $browser->request('GET', '/mon-profil');
            self::assertResponseRedirects('/connexion');

            $browser->loginUser($user);
            $browser->request('GET', '/mon-profil');
            self::assertResponseIsSuccessful();
            self::assertSelectorExists('footer a[href="/conditions-generales"]');
            self::assertInputValueSame('name', $user->getName());

            $browser->submitForm('Enregistrer le profil', [
                'name' => 'Nouveau nom '.$suffix,
                'email' => 'nouveau-'.$suffix.'@example.test',
            ]);
            self::assertResponseRedirects('/mon-profil', 303);
            $manager->clear();
            $updated = $manager->find(User::class, $userId);
            self::assertSame('Nouveau nom '.$suffix, $updated->getName());
            self::assertSame('nouveau-'.$suffix.'@example.test', $updated->getEmail());

            $browser->request('GET', '/mon-profil');
            $browser->submitForm('Enregistrer le profil', [
                'name' => 'Nom refusé '.$suffix,
                'email' => $otherEmail,
            ]);
            self::assertResponseIsSuccessful();
            self::assertSelectorTextContains('[role="alert"]', 'déjà utilisée');
            $manager->clear();
            self::assertSame('Nouveau nom '.$suffix, $manager->find(User::class, $userId)->getName());
        } finally {
            $connection = $manager->getConnection();
            $connection->delete('app_user', ['id' => $userId]);
            $connection->delete('app_user', ['id' => $other->getId()]);
        }
    }
}
