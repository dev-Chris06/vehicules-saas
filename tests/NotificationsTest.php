<?php

declare(strict_types=1);

namespace App\Tests;

use App\Entity\Company;
use App\Entity\CompanyRole;
use App\Entity\Membership;
use App\Entity\User;
use App\Notification\Notifications;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class NotificationsTest extends KernelTestCase
{
    public function testOwnersAndManagersReceiveCompanyNotifications(): void
    {
        self::bootKernel();
        $container = self::getContainer();
        $manager = $container->get(EntityManagerInterface::class);
        $notifications = $container->get(Notifications::class);
        $suffix = bin2hex(random_bytes(6));
        $owner = new User('Propriétaire', 'unused-in-test', 'notif-owner-'.$suffix.'@example.test', '+22901'.random_int(10000000, 99999999));
        $companyManager = new User('Gestionnaire', 'unused-in-test', 'notif-manager-'.$suffix.'@example.test', '+22901'.random_int(10000000, 99999999));
        $agent = new User('Agent', 'unused-in-test', 'notif-agent-'.$suffix.'@example.test', '+22901'.random_int(10000000, 99999999));
        $company = new Company('Notifications '.$suffix, 'notifications-'.$suffix, 'Cotonou');
        $manager->persist($owner);
        $manager->persist($companyManager);
        $manager->persist($agent);
        $manager->persist($company);
        $manager->persist(new Membership($company, $owner, CompanyRole::Owner));
        $manager->persist(new Membership($company, $companyManager, CompanyRole::Manager));
        $manager->persist(new Membership($company, $agent, CompanyRole::Agent));
        $manager->flush();

        $key = 'notification-test-'.$suffix;
        $ownerKey = 'notification-owner-'.$suffix;
        $connection = $manager->getConnection();

        try {
            $notifications->toCompany($company, $key, 'Sujet', 'Corps', false);
            $recipients = $connection->fetchFirstColumn(
                'SELECT recipient FROM notification_outbox WHERE event_key = ? ORDER BY recipient',
                [$key],
            );
            self::assertSame(
                [$companyManager->getEmail(), $owner->getEmail()],
                $recipients,
            );

            $notifications->toCompany($company, $ownerKey, 'Sujet', 'Corps', false, [CompanyRole::Owner]);
            self::assertSame(
                [$owner->getEmail()],
                $connection->fetchFirstColumn('SELECT recipient FROM notification_outbox WHERE event_key = ?', [$ownerKey]),
            );
        } finally {
            $connection->delete('notification_outbox', ['event_key' => $key]);
            $connection->delete('notification_outbox', ['event_key' => $ownerKey]);
            $connection->delete('company', ['id' => $company->getId()]);
            foreach ([$owner, $companyManager, $agent] as $user) {
                $connection->delete('app_user', ['id' => $user->getId()]);
            }
        }
    }
}
