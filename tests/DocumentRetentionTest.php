<?php

declare(strict_types=1);

namespace App\Tests;

use App\Booking\RentalDates;
use App\Command\PurgeDocumentsCommand;
use App\Entity\Booking;
use App\Entity\BookingDocument;
use App\Entity\Company;
use App\Entity\User;
use App\Entity\Vehicle;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class DocumentRetentionTest extends WebTestCase
{
    public function testOnlyDocumentsPastTheRetentionPeriodAreDeleted(): void
    {
        $container = self::getContainer();
        $manager = $container->get(EntityManagerInterface::class);
        $suffix = bin2hex(random_bytes(6));
        $today = RentalDates::today();
        $company = new Company('Conservation '.$suffix, 'conservation-'.$suffix, 'Cotonou');
        $company->approve(new \DateTimeImmutable(), 30);
        $client = new User('Client conservation', 'unused-in-test', 'retention-'.$suffix.'@example.test', '+22901'.random_int(10000000, 99999999));
        $client->verifyPhone(new \DateTimeImmutable());
        $vehicle = new Vehicle($company, [
            'type' => 'Voiture', 'mode' => 'location', 'brand' => 'Toyota', 'model' => 'Yaris '.$suffix,
            'plate' => 'RET-'.$suffix, 'year' => '2024', 'mileage' => '10000', 'dailyRate' => '15000',
            'salePrice' => '', 'description' => 'Véhicule de test de conservation.', 'fuel' => 'Essence',
        ]);
        $manager->persist($company);
        $manager->persist($client);
        $manager->persist($vehicle);
        $manager->flush();

        $oldBooking = Booking::manual($vehicle, new RentalDates($today, $today->modify('+1 day')), new \DateTimeImmutable(), 'Client hors ligne');
        $recentBooking = Booking::manual($vehicle, new RentalDates($today->modify('+5 days'), $today->modify('+6 days')), new \DateTimeImmutable(), 'Client hors ligne');
        $manager->persist($oldBooking);
        $manager->persist($recentBooking);
        $manager->flush();
        $oldDocument = new BookingDocument($oldBooking, 'identity', str_repeat('a', 40).'.jpg');
        $recentDocument = new BookingDocument($recentBooking, 'identity', str_repeat('b', 40).'.jpg');
        $manager->persist($oldDocument);
        $manager->persist($recentDocument);
        $manager->flush();

        $oldDocumentId = $oldDocument->getId();
        $recentDocumentId = $recentDocument->getId();

        $manager->getConnection()->executeStatement(
            'UPDATE vehicle_booking SET starts_on = ?, ends_on = ? WHERE id = ?',
            [$today->modify('-13 months')->format('Y-m-d'), $today->modify('-13 months')->modify('+1 day')->format('Y-m-d'), $oldBooking->getId()],
        );

        try {
            $tester = new CommandTester($container->get(PurgeDocumentsCommand::class));
            $tester->execute([]);

            self::assertStringContainsString('1 pièce(s) client supprimée(s)', $tester->getDisplay());
            self::assertNull($manager->getRepository(BookingDocument::class)->find($oldDocumentId));
            self::assertNotNull($manager->getRepository(BookingDocument::class)->find($recentDocumentId));
        } finally {
            $connection = $manager->getConnection();
            if ($oldBooking->getId() !== null) {
                $connection->delete('vehicle_booking', ['id' => $oldBooking->getId()]);
            }
            if ($recentBooking->getId() !== null) {
                $connection->delete('vehicle_booking', ['id' => $recentBooking->getId()]);
            }
            $connection->delete('vehicle', ['id' => $vehicle->getId()]);
            $connection->delete('company', ['id' => $company->getId()]);
            $connection->delete('app_user', ['id' => $client->getId()]);
        }
    }
}
