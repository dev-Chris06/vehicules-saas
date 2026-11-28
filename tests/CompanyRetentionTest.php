<?php

declare(strict_types=1);

namespace App\Tests;

use App\Booking\RentalDates;
use App\Command\AnonymizeCompaniesCommand;
use App\Command\PurgeCompanyDocumentsCommand;
use App\Entity\Booking;
use App\Entity\Company;
use App\Entity\Inspection;
use App\Entity\Vehicle;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class CompanyRetentionTest extends WebTestCase
{
    public function testCompanyDocumentsAndIdentityArePurgedThenAnonymized(): void
    {
        $container = self::getContainer();
        $manager = $container->get(EntityManagerInterface::class);
        $suffix = bin2hex(random_bytes(6));
        $today = RentalDates::today();
        $identity = str_repeat('e', 40).'.pdf';
        $logo = str_repeat('f', 40).'.webp';

        $expired = new Company(
            'Entreprise expirée '.$suffix, 'expiree-'.$suffix, 'Cotonou', '+2290100000301', 'Description à anonymiser',
            'IFU-'.$suffix, $identity, hash('sha256', $suffix),
        );
        $expired->approve(new \DateTimeImmutable(), 30);
        $expired->updateProfile($expired->name, 'Cotonou', '+2290100000301', 'Description à anonymiser', $logo);
        $rejected = new Company(
            'Entreprise refusée '.$suffix, 'refusee-'.$suffix, 'Abomey-Calavi', '+2290100000302',
            null, null, $identity, hash('sha256', 'refusee-'.$suffix),
        );
        $rejected->reject('Dossier incomplet.');
        $manager->persist($expired);
        $manager->persist($rejected);

        $vehicle = new Vehicle($expired, [
            'type' => 'Voiture', 'mode' => 'location', 'brand' => 'Toyota', 'model' => 'Yaris '.$suffix,
            'plate' => 'RET-'.$suffix, 'year' => '2024', 'mileage' => '10000', 'dailyRate' => '15000',
            'salePrice' => '', 'description' => 'Véhicule de test.',
        ]);
        $manager->persist($vehicle);
        $manager->flush();

        $booking = Booking::manual($vehicle, new RentalDates($today, $today->modify('+1 day')), new \DateTimeImmutable(), 'Jean Client');
        $manager->persist($booking);
        $manager->flush();
        $inspection = new Inspection($booking, 'depart', 10000, 60, 'RAS', [str_repeat('a', 40).'.webp'], [
            'company' => $expired->name, 'city' => 'Cotonou', 'client' => 'Jean Client', 'vehicle' => 'Toyota Yaris',
            'plate' => 'RET-'.$suffix, 'start' => '01/01/2026', 'end' => '02/01/2026', 'price' => 15000,
        ]);
        $manager->persist($inspection);
        $manager->flush();

        $expiredId = $expired->getId();
        $rejectedId = $rejected->getId();
        $bookingId = $booking->getId();
        $inspectionId = $inspection->getId();
        $vehicleId = $vehicle->getId();

        $connection = $manager->getConnection();
        $connection->executeStatement("UPDATE company SET trial_ends_at = NOW() - INTERVAL '14 months' WHERE id = ?", [$expiredId]);
        $connection->executeStatement("UPDATE company SET rejected_at = NOW() - INTERVAL '14 months' WHERE id = ?", [$rejectedId]);
        $manager->clear();

        try {
            $purge = new CommandTester($container->get(PurgeCompanyDocumentsCommand::class));
            $purge->execute([]);
            self::assertStringContainsString('seraient supprimée(s)', $purge->getDisplay());
            self::assertNotNull($manager->find(Company::class, $expiredId)->identityDocument);
            self::assertNotNull($manager->find(Company::class, $rejectedId)->identityDocument);

            $purge->execute(['--apply' => true]);
            self::assertStringContainsString('2 pièce(s) d’entreprise supprimée(s)', $purge->getDisplay());
            $manager->clear();
            self::assertNull($manager->find(Company::class, $expiredId)->identityDocument);
            self::assertNull($manager->find(Company::class, $rejectedId)->identityDocument);
            self::assertSame($logo, $manager->find(Company::class, $expiredId)->logo);

            $anonymize = new CommandTester($container->get(AnonymizeCompaniesCommand::class));
            $anonymize->execute([]);
            self::assertStringContainsString('seraient anonymisée(s)', $anonymize->getDisplay());
            $manager->clear();
            self::assertNotSame('Entreprise #'.$expiredId, $manager->find(Company::class, $expiredId)->name);

            $anonymize->execute(['--apply' => true]);
            self::assertStringContainsString('1 entreprise(s) anonymisée(s)', $anonymize->getDisplay());
            $manager->clear();

            $anonymized = $manager->find(Company::class, $expiredId);
            self::assertSame('Entreprise #'.$expiredId, $anonymized->name);
            self::assertNull($anonymized->phone);
            self::assertNull($anonymized->description);
            self::assertNull($anonymized->logo);
            self::assertNull($anonymized->taxIdentifier);
            self::assertNull($anonymized->identityDocument);
            self::assertNull($anonymized->identityDigest);
            self::assertNotNull($anonymized->anonymizedAt);
            self::assertNotSame('Entreprise #'.$rejectedId, $manager->find(Company::class, $rejectedId)->name);

            self::assertSame('Client anonymisé', $manager->find(Booking::class, $bookingId)->offlineClient);
            $contract = $manager->find(Inspection::class, $inspectionId)->contract;
            self::assertSame('Client anonymisé', $contract['client']);
            self::assertSame('Entreprise anonymisée', $contract['company']);
            self::assertArrayNotHasKey('plate', $contract);
        } finally {
            $manager->getConnection()->delete('inspection', ['id' => $inspectionId]);
            $manager->getConnection()->delete('vehicle_booking', ['id' => $bookingId]);
            $manager->getConnection()->delete('vehicle', ['id' => $vehicleId]);
            $manager->getConnection()->delete('audit_log', ['entity' => 'company', 'entity_id' => $expiredId]);
            $manager->getConnection()->delete('company', ['id' => $expiredId]);
            $manager->getConnection()->delete('company', ['id' => $rejectedId]);
        }
    }
}
