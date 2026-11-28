<?php

declare(strict_types=1);

namespace App\Tests;

use App\Entity\Company;
use App\Entity\User;
use App\Entity\Vehicle;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class SaleLeadTest extends WebTestCase
{
    public function testAClientCanSendThreeMessagesPerDayForOneVehicle(): void
    {
        $browser = self::createClient();
        $manager = self::getContainer()->get(EntityManagerInterface::class);
        $suffix = bin2hex(random_bytes(6));
        $client = new User('Acheteur '.$suffix, 'unused-in-test', 'buyer-'.$suffix.'@example.test', '+22901'.random_int(10000000, 99999999));
        $client->verifyPhone(new \DateTimeImmutable());
        $company = new Company('Vendeur '.$suffix, 'vendeur-'.$suffix, 'Cotonou');
        $company->approve(new \DateTimeImmutable(), 30);
        $vehicle = new Vehicle($company, [
            'type' => 'Voiture', 'mode' => 'vente', 'brand' => 'Kia', 'model' => 'Sportage '.$suffix,
            'plate' => 'SALE-'.$suffix, 'year' => '2023', 'mileage' => '30000', 'dailyRate' => '',
            'salePrice' => '12000000', 'description' => 'Véhicule à vendre de test.',
        ]);
        $vehicle->addPhotos([str_repeat('7', 40).'.webp', str_repeat('8', 40).'.webp', str_repeat('9', 40).'.webp']);
        $vehicle->publish(new \DateTimeImmutable());
        $manager->persist($client);
        $manager->persist($company);
        $manager->persist($vehicle);
        $manager->flush();
        $vehicleId = $vehicle->getId();

        try {
            $browser->loginUser($client);
            for ($index = 1; $index <= 3; ++$index) {
                $browser->request('GET', '/vehicules/'.$vehicleId.'/achat');
                $browser->submitForm('Transmettre la demande', ['message' => 'Message numéro '.$index]);
                self::assertResponseRedirects('/vehicules/'.$vehicleId.'/achat', 303);
            }

            $browser->request('GET', '/vehicules/'.$vehicleId.'/achat');
            self::assertSelectorTextContains('main', 'Limite atteinte');
            self::assertSame(3, (int) $manager->getConnection()->fetchOne(
                'SELECT COUNT(*) FROM sale_lead WHERE vehicle_id = ? AND client_id = ?',
                [$vehicleId, $client->getId()],
            ));
        } finally {
            $connection = $manager->getConnection();
            $connection->delete('sale_lead', ['vehicle_id' => $vehicleId]);
            $connection->delete('vehicle', ['id' => $vehicleId]);
            $connection->delete('company', ['id' => $company->getId()]);
            $connection->delete('app_user', ['id' => $client->getId()]);
        }
    }
}
