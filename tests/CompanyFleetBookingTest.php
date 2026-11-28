<?php

declare(strict_types=1);

namespace App\Tests;

use App\Booking\RentalDates;
use App\Entity\BookingStatus;
use App\Entity\Company;
use App\Entity\Inspection;
use App\Entity\User;
use App\Entity\Vehicle;
use App\Fleet\VehiclePhotos;
use App\Identity\IdentityDocuments;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class CompanyFleetBookingTest extends WebTestCase
{
    public function testCompanyReviewPublicationAndConflictingBookings(): void
    {
        $browser = self::createClient();
        $manager = self::getContainer()->get(EntityManagerInterface::class);
        $suffix = bin2hex(random_bytes(6));

        $createUser = static function (string $name, bool $admin = false) use ($manager, $suffix): User {
            $phone = '+22901'.random_int(10000000, 99999999);
            $user = new User($name, 'unused-in-test', strtolower($name).'-'.$suffix.'@example.test', $phone, $admin);
            $user->verifyPhone(new \DateTimeImmutable());
            $manager->persist($user);

            return $user;
        };
        $owner = $createUser('Loueur');
        $admin = $createUser('Admin', true);
        $firstClient = $createUser('ClientA');
        $secondClient = $createUser('ClientB');
        $manager->flush();

        $file = tempnam(sys_get_temp_dir(), 'vehicle-qa-');
        $image = imagecreatetruecolor(80, 60);
        imagejpeg($image, $file);
        $companyId = null;
        $vehicleId = null;
        $storedImages = [];
        $oldSettings = $manager->getConnection()->fetchAssociative('SELECT * FROM subscription_settings WHERE id = 1');
        $document = null;

        try {
            $browser->loginUser($owner);
            $browser->request('GET', '/entreprises/nouvelle');
            $browser->submitForm('Envoyer le dossier', [
                'name' => 'Agence Test '.$suffix, 'city' => 'Cotonou', 'phone' => '01 23 45 67 89',
                'identityDocument' => $file,
            ]);
            self::assertResponseStatusCodeSame(303);
            $companyUrl = $browser->getResponse()->headers->get('Location');
            $slug = basename($companyUrl);
            $company = self::getContainer()->get(EntityManagerInterface::class)->getRepository(Company::class)->findOneBy(['slug' => $slug]);
            $companyId = $company->getId();
            $document = $company->identityDocument;
            $browser->followRedirect();
            self::assertSelectorTextContains('main', 'En attente de vérification');

            $browser->request('GET', '/administration/entreprises/'.$companyId.'/document');
            self::assertResponseStatusCodeSame(403);

            $browser->request('GET', $companyUrl.'/parc/nouveau');
            $browser->submitForm('Enregistrer la fiche', [
                'type' => 'Voiture', 'mode' => 'location', 'brand' => 'Toyota', 'model' => 'Yaris '.$suffix,
                'plate' => 'PLAQUE-PRIVEE', 'year' => '2024', 'mileage' => '30000',
                'dailyRate' => '18000', 'description' => 'Véhicule de test.',
            ]);
            self::assertResponseStatusCodeSame(303);
            $vehicleUrl = $browser->getResponse()->headers->get('Location');
            $vehicleId = (int) basename($vehicleUrl);
            $browser->followRedirect();

            $uploadForm = $browser->getCrawler()->selectButton('Importer les photos')->form();
            $files = array_map(static fn (int $index): UploadedFile => new UploadedFile($file, "test-$index.jpg", 'image/jpeg', test: true), [1, 2, 3]);
            $browser->request('POST', $uploadForm->getUri(), $uploadForm->getPhpValues(), ['photos' => $files]);
            self::assertResponseStatusCodeSame(303);
            $browser->followRedirect();
            self::assertSelectorTextContains('main', '3 / 10 photos');
            $vehicle = self::getContainer()->get(EntityManagerInterface::class)->find(Vehicle::class, $vehicleId);
            $storedImages = $vehicle->photos;
            $browser->submitForm('Publier l’annonce');
            $browser->followRedirect();
            self::assertSelectorTextContains('[role="alert"]', 'La publication exige un accès actif');
            $browser->request('GET', '/vehicules/'.$vehicleId);
            self::assertResponseStatusCodeSame(404);

            $browser->loginUser($admin);
            $browser->request('GET', '/administration/entreprises/'.$companyId.'/document');
            self::assertResponseIsSuccessful();
            self::assertResponseHeaderSame('X-Content-Type-Options', 'nosniff');
            self::assertStringContainsString('attachment', $browser->getResponse()->headers->get('Content-Disposition'));
            $browser->request('GET', '/administration/entreprises');
            $decision = $browser->getCrawler()->filter('form[action="/administration/entreprises/'.$companyId.'/decision"] button[value="approve"]')->form();
            $browser->submit($decision);
            self::assertResponseRedirects('/administration/entreprises', 303);

            $browser->loginUser($owner);
            $browser->request('GET', $companyUrl);
            self::assertSelectorTextContains('main', 'Vérifiée');
            self::assertSelectorTextContains('main', 'Fin de l’essai');
            $browser->request('GET', $vehicleUrl);
            $browser->submitForm('Publier l’annonce');
            self::assertResponseStatusCodeSame(303);
            $browser->request('GET', '/vehicules/'.$vehicleId);
            self::assertResponseIsSuccessful();
            self::assertSelectorTextContains('h1', 'Toyota Yaris');
            self::assertSelectorTextNotContains('main', 'PLAQUE-PRIVEE');
            $browser->request('GET', '/vehicules/'.$vehicleId.'/photos/'.$storedImages[0]);
            self::assertResponseHeaderSame('Content-Type', 'image/webp');
            self::assertResponseHeaderSame('Cache-Control', 'max-age=86400, public, stale-while-revalidate=86400');

            $start = RentalDates::today()->format('Y-m-d');
            $end = RentalDates::today()->modify('+2 days')->format('Y-m-d');
            $browser->request('GET', '/?'.http_build_query(['mode' => 'location', 'q' => $suffix, 'start' => $start, 'end' => $end]));
            $listing = $browser->getCrawler()->filter('.vehicle-card')->link();
            self::assertStringContainsString('start='.$start, $listing->getUri());
            $browser->click($listing);
            self::assertSelectorTextContains('.listing-price', '36 000');
            self::assertSelectorTextContains('.listing-availability', 'Disponible sur ces dates');
            $browser->loginUser($firstClient);
            $browser->clickLink('Demander une réservation');
            self::assertInputValueSame('start', $start);
            self::assertInputValueSame('end', $end);

            foreach ([$firstClient, $secondClient] as $client) {
                $browser->loginUser($client);
                $browser->request('GET', '/vehicules/'.$vehicleId.'/reserver');
                $browser->submitForm('Vérifier les dates et le prix', ['start' => $start, 'end' => $end]);
                self::assertSelectorTextContains('main', '36 000 FCFA');
                $browser->submitForm('Envoyer la demande');
                self::assertResponseRedirects('/mes-demandes', 303);
            }

            $browser->loginUser($owner);
            $browser->request('GET', $companyUrl.'/reservations');
            $browser->submitForm('Accepter');
            self::assertResponseStatusCodeSame(303);
            $browser->followRedirect();
            self::assertSelectorTextContains('main', 'Acceptée');
            $browser->submitForm('Accepter');
            $browser->followRedirect();
            self::assertSelectorTextContains('[role="alert"]', 'Les dates chevauchent une réservation');
            $connection = self::getContainer()->get(EntityManagerInterface::class)->getConnection();
            self::assertSame(1, (int) $connection->fetchOne(
                'SELECT COUNT(*) FROM vehicle_booking WHERE vehicle_id = ? AND status = ?',
                [$vehicleId, BookingStatus::Accepted->value],
            ));

            $browser->request('GET', '/?'.http_build_query(['q' => $suffix, 'start' => $start, 'end' => $end]));
            self::assertResponseIsSuccessful();
            self::assertSelectorTextContains('.empty-state', 'Aucun véhicule');

            $acceptedId = (int) $connection->fetchOne(
                'SELECT id FROM vehicle_booking WHERE vehicle_id = ? AND status = ?',
                [$vehicleId, BookingStatus::Accepted->value],
            );
            self::assertGreaterThanOrEqual(1, (int) $connection->fetchOne(
                "SELECT COUNT(*) FROM audit_log WHERE action = 'booking_accepted' AND entity = 'booking' AND entity_id = ?",
                [$acceptedId],
            ));
            $inspectionUrl = $companyUrl.'/reservations/'.$acceptedId.'/etat-des-lieux/';
            $browser->request('GET', $inspectionUrl.'depart');
            $form = $browser->getCrawler()->selectButton('Enregistrer l’état des lieux')->form(['mileage' => '30000', 'fuel' => '80', 'price' => '70000']);
            $browser->request('POST', $form->getUri(), $form->getPhpValues(), ['photos' => [
                new UploadedFile($file, 'etat.jpg', 'image/jpeg', test: true),
            ]]);
            self::assertResponseStatusCodeSame(303);
            $departure = self::getContainer()->get(EntityManagerInterface::class)->getRepository(Inspection::class)->findOneBy(['booking' => $acceptedId, 'phase' => 'depart']);
            array_push($storedImages, ...$departure->photos);

            $acceptedClientId = (int) $connection->fetchOne('SELECT client_id FROM vehicle_booking WHERE id = ?', [$acceptedId]);
            $acceptedClient = $acceptedClientId === $firstClient->getId() ? $firstClient : $secondClient;
            $otherClient = $acceptedClient === $firstClient ? $secondClient : $firstClient;

            $browser->loginUser($acceptedClient);
            $browser->request('GET', '/mes-demandes/'.$acceptedId);
            self::assertResponseIsSuccessful();
            self::assertSelectorTextContains('main', 'Contrat PDF');
            self::assertSelectorTextContains('main', 'État des lieux de départ');
            $browser->request('GET', $companyUrl.'/reservations/'.$acceptedId.'/etat-des-lieux/depart/photos/'.$departure->photos[0]);
            self::assertResponseHeaderSame('Content-Type', 'image/webp');
            $browser->loginUser($otherClient);
            $browser->request('GET', '/mes-demandes/'.$acceptedId);
            self::assertResponseStatusCodeSame(404);

            $browser->loginUser($owner);
            $browser->request('GET', $companyUrl.'/parc');
            self::assertSelectorTextContains('main', 'En location');
            $browser->request('GET', $companyUrl.'/reservations/'.$acceptedId.'/contrat');
            self::assertResponseHeaderSame('Content-Type', 'application/pdf');
            self::assertStringStartsWith('%PDF-', $browser->getResponse()->getContent());

            $connection->executeStatement("UPDATE company SET trial_ends_at = NOW() - INTERVAL '1 hour' WHERE id = ?", [$companyId]);
            $browser->request('GET', '/vehicules/'.$vehicleId);
            self::assertResponseStatusCodeSame(404);
            $browser->request('GET', $vehicleUrl);
            self::assertSelectorTextContains('main', 'lecture seule');
            self::assertSelectorTextContains('.notice', 'Accès restreint');
            $browser->request('GET', $inspectionUrl.'retour');
            $form = $browser->getCrawler()->selectButton('Enregistrer l’état des lieux')->form(['mileage' => '30400', 'fuel' => '55']);
            $browser->request('POST', $form->getUri(), $form->getPhpValues(), ['photos' => [
                new UploadedFile($file, 'retour.jpg', 'image/jpeg', test: true),
            ]]);
            self::assertResponseStatusCodeSame(303);
            $returned = self::getContainer()->get(EntityManagerInterface::class)->getRepository(Inspection::class)->findOneBy(['booking' => $acceptedId, 'phase' => 'retour']);
            array_push($storedImages, ...$returned->photos);

            $browser->request('GET', $companyUrl.'/reservations/'.$acceptedId);
            self::assertResponseIsSuccessful();
            self::assertSelectorTextContains('main', 'Comparaison des états des lieux');
            self::assertSelectorTextContains('main', '400 km');
            self::assertSelectorTextContains('main', 'Écart de carburant');

            $browser->loginUser($admin);
            $browser->request('GET', '/administration/abonnements/parametres');
            $browser->submitForm('Enregistrer les paramètres', [
                'mobileNumber' => '01 23 45 67 89', 'trialDays' => 30,
                'oneMonth' => 10000, 'threeMonths' => 27000, 'twelveMonths' => 100000,
            ]);
            self::assertResponseRedirects('/administration/abonnements', 303);

            $browser->loginUser($owner);
            $browser->request('GET', $companyUrl.'/abonnement');
            self::assertSelectorTextContains('main', 'L’abonnement a expiré');
            $browser->submitForm('Déclarer le paiement', ['months' => '1', 'reference' => 'TEST-'.$suffix]);
            self::assertResponseStatusCodeSame(303);

            $browser->loginUser($admin);
            $browser->request('GET', '/administration/abonnements');
            $paymentId = (int) $connection->fetchOne('SELECT id FROM subscription_payment WHERE company_id = ?', [$companyId]);
            $form = $browser->getCrawler()->filter('form[action="/administration/abonnements/paiements/'.$paymentId.'"] button[value="approved"]')->form();
            $browser->submit($form);
            self::assertResponseRedirects('/administration/abonnements', 303);
            $until = $connection->fetchOne('SELECT paid_until FROM company WHERE id = ?', [$companyId]);
            self::assertNotEmpty($until);
            $browser->request('POST', $form->getUri(), $form->getPhpValues());
            self::assertResponseRedirects('/administration/abonnements', 303);
            self::assertSame($until, $connection->fetchOne('SELECT paid_until FROM company WHERE id = ?', [$companyId]));

            $browser->loginUser($owner);
            $browser->request('GET', '/vehicules/'.$vehicleId);
            self::assertResponseIsSuccessful();
            $browser->request('GET', $companyUrl.'/abonnement/recus/'.$paymentId);
            self::assertResponseHeaderSame('Content-Type', 'application/pdf');
            self::assertStringStartsWith('%PDF-', $browser->getResponse()->getContent());
        } finally {
            $connection = self::getContainer()->get(EntityManagerInterface::class)->getConnection();
            if ($vehicleId !== null) {
                $connection->delete('vehicle_booking', ['vehicle_id' => $vehicleId]);
                $connection->delete('vehicle', ['id' => $vehicleId]);
            }
            if ($companyId !== null) {
                $connection->delete('subscription_payment', ['company_id' => $companyId]);
                $connection->delete('company', ['id' => $companyId]);
            }
            foreach ([$owner, $admin, $firstClient, $secondClient] as $user) {
                $connection->delete('app_user', ['id' => $user->getId()]);
            }
            if ($document !== null) {
                self::getContainer()->get(IdentityDocuments::class)->remove($document);
            }
            foreach ($storedImages as $photo) {
                self::getContainer()->get(VehiclePhotos::class)->remove($photo);
            }
            $connection->delete('subscription_settings', ['id' => 1]);
            if ($oldSettings !== false) {
                $connection->insert('subscription_settings', $oldSettings);
            }
            unlink($file);
        }
    }
}
