<?php

declare(strict_types=1);

namespace App\Tests;

use App\Entity\Company;
use App\Entity\Vehicle;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class SitemapTest extends WebTestCase
{
    public function testPublicCompanyAndVehicleAreListed(): void
    {
        $browser = self::createClient();
        $manager = self::getContainer()->get(EntityManagerInterface::class);
        $suffix = bin2hex(random_bytes(6));
        $company = new Company('Sitemap '.$suffix, 'sitemap-'.$suffix, 'Cotonou');
        $company->approve(new \DateTimeImmutable(), 30);
        $vehicle = new Vehicle($company, [
            'type' => 'Voiture', 'mode' => 'location', 'brand' => 'Toyota', 'model' => 'Yaris '.$suffix,
            'plate' => 'SIT-'.$suffix, 'year' => '2024', 'mileage' => '5000', 'dailyRate' => '15000',
            'salePrice' => '', 'description' => 'Véhicule de test du sitemap.',
        ]);
        $vehicle->addPhotos([str_repeat('a', 40).'.webp', str_repeat('b', 40).'.webp', str_repeat('c', 40).'.webp']);
        $vehicle->publish(new \DateTimeImmutable());
        $manager->persist($company);
        $manager->persist($vehicle);
        $manager->flush();
        $vehicleId = $vehicle->getId();

        try {
            $browser->request('GET', '/sitemap.xml');
            self::assertResponseIsSuccessful();
            self::assertStringContainsString('/loueurs/'.$company->slug, $browser->getResponse()->getContent());
            self::assertStringContainsString('/vehicules/'.$vehicleId, $browser->getResponse()->getContent());

            $browser->request('GET', '/robots.txt');
            self::assertResponseIsSuccessful();
            self::assertStringContainsString('Sitemap:', $browser->getResponse()->getContent());
        } finally {
            $manager->getConnection()->delete('vehicle', ['id' => $vehicleId]);
            $manager->getConnection()->delete('company', ['id' => $company->getId()]);
        }
    }
}
