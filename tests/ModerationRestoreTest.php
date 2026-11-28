<?php

declare(strict_types=1);

namespace App\Tests;

use App\Entity\Company;
use App\Entity\Report;
use App\Entity\User;
use App\Entity\Vehicle;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class ModerationRestoreTest extends WebTestCase
{
    public function testAnAdminCanRestoreAVehicleHiddenByModeration(): void
    {
        $browser = self::createClient();
        $container = self::getContainer();
        $manager = $container->get(EntityManagerInterface::class);
        $suffix = bin2hex(random_bytes(6));
        $admin = new User('Admin modération', 'unused-in-test', 'mod-admin-'.$suffix.'@example.test', '+22901'.random_int(10000000, 99999999), true);
        $client = new User('Client modération', 'unused-in-test', 'mod-client-'.$suffix.'@example.test', '+22901'.random_int(10000000, 99999999));
        $company = new Company('Modération '.$suffix, 'moderation-'.$suffix, 'Cotonou');
        $company->approve(new \DateTimeImmutable(), 30);
        $vehicle = new Vehicle($company, [
            'type' => 'Voiture', 'mode' => 'location', 'brand' => 'Toyota', 'model' => 'Yaris '.$suffix,
            'plate' => 'MOD-'.$suffix, 'year' => '2024', 'mileage' => '20000', 'dailyRate' => '16000',
            'salePrice' => '', 'description' => 'Véhicule de test de modération.',
        ]);
        $vehicle->addPhotos([str_repeat('4', 40).'.webp', str_repeat('5', 40).'.webp', str_repeat('6', 40).'.webp']);
        $vehicle->publish(new \DateTimeImmutable());
        $vehicle->hideByModeration();
        $manager->persist($admin);
        $manager->persist($client);
        $manager->persist($company);
        $manager->persist($vehicle);
        $manager->flush();

        $report = new Report($client, 'vehicle-'.$vehicle->getId(), 'Annonce douteuse.');
        $report->close('hidden', 'Contenu masqué après vérification.');
        $manager->persist($report);
        $manager->flush();
        $reportId = $report->getId();
        $vehicleId = $vehicle->getId();

        try {
            $browser->loginUser($admin);
            $browser->request('GET', '/administration/signalements');
            $token = $browser->getCrawler()
                ->filter('form[action="/administration/signalements/'.$reportId.'/retablir"] input[name="_csrf_token"]')
                ->attr('value');
            $browser->request('POST', '/administration/signalements/'.$reportId.'/retablir', ['_csrf_token' => $token]);
            self::assertResponseRedirects('/administration/signalements', 303);
            $manager->clear();
            self::assertFalse($manager->find(Vehicle::class, $vehicleId)->moderationHidden);

            $browser->loginUser($client);
            $browser->request('POST', '/administration/signalements/'.$reportId.'/retablir', ['_csrf_token' => $token]);
            self::assertResponseStatusCodeSame(403);
        } finally {
            $connection = $manager->getConnection();
            $connection->delete('audit_log', ['entity' => 'report', 'entity_id' => $reportId]);
            $connection->delete('report', ['id' => $reportId]);
            $connection->delete('vehicle', ['id' => $vehicleId]);
            $connection->delete('company', ['id' => $company->getId()]);
            $connection->delete('app_user', ['id' => $admin->getId()]);
            $connection->delete('app_user', ['id' => $client->getId()]);
        }
    }
}
