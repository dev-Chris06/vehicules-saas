<?php

declare(strict_types=1);

namespace App\Tests;

use App\Booking\RentalDates;
use App\Entity\Booking;
use App\Entity\BookingDocument;
use App\Entity\BookingStatus;
use App\Entity\Company;
use App\Entity\CompanyRole;
use App\Entity\Membership;
use App\Entity\User;
use App\Entity\Vehicle;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class CompanyPermissionsTest extends WebTestCase
{
    public function testRolesCompaniesAndClientDocumentsAreScoped(): void
    {
        $browser = self::createClient();
        $manager = self::getContainer()->get(EntityManagerInterface::class);
        $suffix = bin2hex(random_bytes(6));

        $createUser = static function (string $name) use ($manager, $suffix): User {
            $user = new User($name, 'unused-in-test', strtolower($name).'-'.$suffix.'@example.test', '+22901'.random_int(10000000, 99999999));
            $user->verifyPhone(new \DateTimeImmutable());
            $manager->persist($user);

            return $user;
        };
        $owner = $createUser('Proprietaire');
        $managerUser = $createUser('Gestionnaire');
        $agent = $createUser('Agent');
        $outsider = $createUser('Exterieur');
        $client = $createUser('Client');

        $company = new Company('Permissions '.$suffix, 'permissions-'.$suffix, 'Cotonou');
        $otherCompany = new Company('Autre '.$suffix, 'autre-'.$suffix, 'Abomey-Calavi');
        $company->approve(new \DateTimeImmutable(), 30);
        $otherCompany->approve(new \DateTimeImmutable(), 30);
        $manager->persist($company);
        $manager->persist($otherCompany);
        $manager->persist(new Membership($company, $owner, CompanyRole::Owner));
        $manager->persist(new Membership($company, $managerUser, CompanyRole::Manager));
        $manager->persist(new Membership($company, $agent, CompanyRole::Agent));
        $manager->persist(new Membership($otherCompany, $outsider, CompanyRole::Owner));

        $vehicle = new Vehicle($company, [
            'type' => 'Voiture', 'mode' => 'location', 'brand' => 'Toyota', 'model' => 'Yaris '.$suffix,
            'plate' => 'PERM-'.$suffix, 'year' => '2024', 'mileage' => '15000', 'dailyRate' => '18000',
            'salePrice' => '', 'description' => 'Véhicule de test des permissions.',
        ]);
        $vehicle->addPhotos([str_repeat('1', 40).'.webp', str_repeat('2', 40).'.webp', str_repeat('3', 40).'.webp']);
        $vehicle->publish(new \DateTimeImmutable());
        $manager->persist($vehicle);
        $manager->flush();

        $booking = Booking::online($vehicle, $client, new RentalDates(RentalDates::today(), RentalDates::today()->modify('+1 day')), new \DateTimeImmutable());
        $booking->respond(BookingStatus::Accepted, '', new \DateTimeImmutable());
        $manager->persist($booking);
        $manager->flush();
        $document = new BookingDocument($booking, 'identity', str_repeat('d', 40).'.jpg');
        $manager->persist($document);
        $manager->flush();

        try {
            $browser->loginUser($managerUser);
            $browser->request('GET', '/entreprises/'.$company->slug.'/parc');
            self::assertResponseIsSuccessful();
            foreach (['/abonnement', '/equipe', '/profil', '/export/parc'] as $path) {
                $browser->request('GET', '/entreprises/'.$company->slug.$path);
                self::assertResponseStatusCodeSame(404, $path);
            }

            $browser->loginUser($agent);
            $browser->request('GET', '/entreprises/'.$company->slug.'/reservations');
            self::assertResponseIsSuccessful();
            foreach (['/parc', '/planning', '/ventes', '/abonnement'] as $path) {
                $browser->request('GET', '/entreprises/'.$company->slug.$path);
                self::assertResponseStatusCodeSame(404, $path);
            }

            $browser->loginUser($outsider);
            foreach (['', '/reservations', '/parc'] as $path) {
                $browser->request('GET', '/entreprises/'.$company->slug.$path);
                self::assertResponseStatusCodeSame(404, $path);
            }
            $browser->request('GET', '/entreprises/'.$company->slug.'/reservations/'.$booking->getId().'/documents');
            self::assertResponseStatusCodeSame(404);
            $browser->request('GET', '/entreprises/'.$company->slug.'/reservations/'.$booking->getId().'/etat-des-lieux/depart');
            self::assertResponseStatusCodeSame(404);
            $browser->request('GET', '/mes-demandes/documents/'.$document->getId());
            self::assertResponseStatusCodeSame(404);
            $browser->request('GET', '/mes-demandes/'.$booking->getId().'/contrat');
            self::assertResponseStatusCodeSame(404);

            $browser->loginUser($client);
            $browser->request('GET', '/mes-demandes/'.$booking->getId().'/documents');
            self::assertResponseIsSuccessful();

            foreach (['/administration/entreprises', '/administration/abonnements', '/administration/signalements'] as $path) {
                $browser->request('GET', $path);
                self::assertResponseStatusCodeSame(403, $path);
            }
        } finally {
            $connection = $manager->getConnection();
            $connection->delete('booking_document', ['booking_id' => $booking->getId()]);
            $connection->delete('vehicle_booking', ['id' => $booking->getId()]);
            $connection->delete('vehicle', ['id' => $vehicle->getId()]);
            foreach ([$company, $otherCompany] as $created) {
                $connection->delete('company', ['id' => $created->getId()]);
            }
            foreach ([$owner, $managerUser, $agent, $outsider, $client] as $created) {
                $connection->delete('app_user', ['id' => $created->getId()]);
            }
        }
    }
}
