<?php

declare(strict_types=1);

namespace App\Command;

use App\Booking\RentalDates;
use App\Entity\Booking;
use App\Entity\BookingStatus;
use App\Entity\Company;
use App\Entity\CompanyRole;
use App\Entity\Inspection;
use App\Entity\Membership;
use App\Entity\Report;
use App\Entity\Review;
use App\Entity\SaleLead;
use App\Entity\SubscriptionPayment;
use App\Entity\SubscriptionSettings;
use App\Entity\User;
use App\Entity\Vehicle;
use App\Storage\PrivateFiles;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[AsCommand(name: 'app:demo:seed', description: 'Charge les données fictives sur une base de développement')]
final readonly class SeedDemoCommand
{
    private const PASSWORD = 'VehiculesDemo2026!';
    private const MARKER = 'demo-littoral';

    public function __construct(
        private EntityManagerInterface $manager,
        private UserPasswordHasherInterface $hasher,
        private PrivateFiles $files,
        #[Autowire('%kernel.environment%')] private string $environment,
        #[Autowire('%kernel.project_dir%/assets/demo')] private string $assets,
        #[Autowire('%env(S3_BUCKET)%')] private string $bucket,
    ) {
    }

    public function __invoke(OutputInterface $output): int
    {
        $connection = $this->manager->getConnection();
        if ($this->environment !== 'dev' || $this->bucket !== ''
            || !preg_match('/(?:^|[_-])(?:demo|test|dev)(?:[_-]|$)/D', (string) $connection->getDatabase())) {
            $output->writeln('<error>Utilise APP_ENV=dev, un stockage local et une base contenant le segment demo, test ou dev dans son nom.</error>');

            return Command::INVALID;
        }

        $loaded = $this->manager->wrapInTransaction(function (EntityManagerInterface $em): bool {
            $em->getConnection()->executeQuery('SELECT pg_advisory_xact_lock(1927000421)');
            if ($em->getRepository(Company::class)->findOneBy(['slug' => self::MARKER]) !== null) {
                return false;
            }

            $this->seed(new \DateTimeImmutable('now', new \DateTimeZone('Africa/Porto-Novo')));

            return true;
        });

        $output->writeln($loaded
            ? '<info>Démonstration chargée. Connecte-toi avec loueur@example.test, client@example.test, agent@example.test ou admin-demo@example.test.</info>'
            : '<info>La démonstration existe déjà. Les données présentes ont été conservées.</info>');
        if ($loaded) {
            $output->writeln('Mot de passe de ces comptes fictifs : '.self::PASSWORD);
        }

        return Command::SUCCESS;
    }

    private function seed(\DateTimeImmutable $now): void
    {
        $owner = $this->user('Aïcha Mensah', 'loueur@example.test', '01', $now);
        $client = $this->user('Nadia Hounkpatin', 'client@example.test', '02', $now);
        $agent = $this->user('Sèna Adjovi', 'agent@example.test', '03', $now);
        $admin = $this->user('Administration démo', 'admin-demo@example.test', '04', $now, true);
        $client2 = $this->user('Joël Agossou', 'client2@example.test', '05', $now);

        $littoral = $this->company('Littoral Mobilité', self::MARKER, 'Cotonou', '01');
        $calavi = $this->company('Calavi Auto & Moto', 'demo-calavi', 'Abomey-Calavi', '02');
        $pending = $this->company('Porto-Bénin Location', 'demo-verification', 'Cotonou', '03', true);
        $expired = $this->company('Évasion Location', 'demo-expiree', 'Abomey-Calavi', '04');
        $littoral->approve($now->modify('-6 days'), 30);
        $littoral->markSiteShared();
        $calavi->approve($now->modify('-33 days'), 30);
        $proof = $this->document('paiement');
        $approved = new SubscriptionPayment($calavi, 3, 25000, 'DEMO-MOMO-0001', '+2290100000999', $proof);
        $approved->review($admin, 'approved', '', $now);
        $this->manager->persist($approved);
        $expired->approve($now->modify('-38 days'), 30);
        foreach ([$littoral, $calavi, $pending, $expired] as $company) {
            $this->manager->persist(new Membership($company, $owner, CompanyRole::Owner));
        }
        $this->manager->persist(new Membership($littoral, $agent, CompanyRole::Agent));

        $yaris = $this->vehicle($littoral, 'yaris', ['Toyota', 'Yaris', 'Voiture', 'location', 2021, 41200, 24500, 0], '001', $now);
        $scooter = $this->vehicle($littoral, 'scooter', ['Yamaha', 'NMAX 155', 'Moto', 'location', 2023, 9700, 8500, 0], '002', $now);
        $corolla = $this->vehicle($littoral, 'corolla', ['Toyota', 'Corolla Cross', 'Voiture', 'location et vente', 2024, 21800, 38000, 13200000], '003', $now);
        $sportage = $this->vehicle($calavi, 'sportage', ['Kia', 'Sportage', 'Voiture', 'vente', 2023, 35600, 0, 11800000], '004', $now);
        $calaviScooter = $this->vehicle($calavi, 'scooter', ['Yamaha', 'NMAX 155', 'Moto', 'vente', 2022, 16100, 0, 1390000], '005', $now);
        $maintenance = $this->vehicle($littoral, 'sportage', ['Kia', 'Sportage', 'Voiture', 'location', 2023, 28000, 34000, 0], '006', $now);
        $maintenance->setMaintenance(true);
        $this->vehicle($expired, 'yaris', ['Toyota', 'Yaris', 'Voiture', 'location', 2020, 55400, 19500, 0], '007', $now->modify('-20 days'));
        $this->vehicle($pending, 'corolla', ['Toyota', 'Corolla Cross', 'Voiture', 'location', 2024, 19100, 36500, 0], '008');

        $today = RentalDates::today();
        $urgent = Booking::online($yaris, $client, $this->dates($today, 2, 5), $now->modify('-11 hours'));
        $waiting = Booking::online($corolla, $client2, $this->dates($today, 6, 9), $now->modify('-3 hours'));
        $departure = Booking::online($scooter, $client2, $this->dates($today, 0, 2), $now);
        $departure->respond(BookingStatus::Accepted, '', $now);
        $return = Booking::manual($corolla, $this->dates($today, 0, 1), $now, 'Mathis Kora');
        $return->respond(BookingStatus::Ongoing, '', $now);
        $declined = Booking::online($corolla, $client, $this->dates($today, 10, 11), $now);
        $declined->respond(BookingStatus::Rejected, 'Le lieu de remise demandé est hors de la zone desservie.', $now);
        $finished = Booking::online($yaris, $client, $this->dates($today, 0, 1), $now);
        $finished->respond(BookingStatus::Accepted, '', $now);
        $finished->respond(BookingStatus::Ongoing, '', $now);
        $finished->respond(BookingStatus::Completed, '', $now);
        $block = Booking::manual($scooter, $this->dates($today, 5, 7), $now, null);
        foreach ([$urgent, $waiting, $departure, $return, $declined, $finished, $block] as $booking) {
            $this->manager->persist($booking);
        }
        $this->manager->flush();
        // Place a started rental on the return day so the agent has a handover to process.
        $this->manager->getConnection()->executeStatement(
            'UPDATE vehicle_booking SET starts_on = ?, ends_on = ? WHERE id = ?',
            [$today->modify('-2 days')->format('Y-m-d'), $today->format('Y-m-d'), $return->getId()],
        );
        $this->manager->refresh($return);
        $this->manager->persist(new Inspection($return, 'depart', 21800, 75, 'État intact au départ.', [$corolla->photos[0]], [
            'company' => $littoral->name, 'city' => $littoral->city, 'client' => 'Mathis Kora', 'vehicle' => $corolla->getName(),
            'plate' => $corolla->plate, 'start' => $return->startsOn->format('d/m/Y'), 'end' => $return->endsOn->format('d/m/Y'), 'price' => 76000,
        ]));
        $this->manager->persist(new SaleLead($corolla, $client, 'Serait-il possible de voir le véhicule samedi matin ?'));
        $this->manager->persist(new SaleLead($sportage, $client2, 'Bonjour, je souhaite connaître les horaires pour un essai.'));
        $review = new Review($finished, 5, 'Véhicule propre, prise en charge rapide. L’équipe a expliqué clairement les conditions.');
        $review->moderate(true);
        $this->manager->persist($review);
        $this->manager->persist(new Report($client2, 'vehicle-'.$calaviScooter->getId(), 'Signalement fictif pour essayer le traitement côté administration.'));

        $this->manager->persist(new SubscriptionPayment($littoral, 1, 9000, 'DEMO-MOMO-0002', '+2290100000999', $proof));
        if ($this->manager->find(SubscriptionSettings::class, SubscriptionSettings::ID) === null) {
            $settings = new SubscriptionSettings();
            $settings->configure(30, '+2290100000999', 9000, 25000, 89000);
            $this->manager->persist($settings);
        }
    }

    private function user(string $name, string $email, string $suffix, \DateTimeImmutable $now, bool $administrator = false): User
    {
        $user = new User($name, '', $email, '+22901000001'.$suffix, $administrator);
        $user->replacePasswordHash($this->hasher->hashPassword($user, self::PASSWORD));
        $user->verifyPhone($now);
        $this->manager->persist($user);

        return $user;
    }

    private function company(string $name, string $slug, string $city, string $suffix, bool $document = false): Company
    {
        $path = $document ? $this->document($slug) : null;
        $company = new Company($name, $slug, $city, '+22901000002'.$suffix, 'Profil fictif pour découvrir la gestion du parc et les parcours de réservation.', 'DEMO-IFU-'.$suffix, $path, $path === null ? null : hash('sha256', $slug));
        $this->manager->persist($company);

        return $company;
    }

    private function document(string $suffix): string
    {
        $name = substr(hash('sha256', 'vehicules-demo-document-'.$suffix), 0, 40).'.pdf';
        $this->files->put('company/'.$name, $this->assets.'/justificatif-fictif.pdf', 'application/pdf');

        return $name;
    }

    private function vehicle(Company $company, string $photo, array $spec, string $suffix, ?\DateTimeImmutable $publishedAt = null): Vehicle
    {
        [$brand, $model, $type, $mode, $year, $mileage, $dailyRate, $salePrice] = $spec;
        $vehicle = new Vehicle($company, [
            'type' => $type, 'mode' => $mode, 'brand' => $brand, 'model' => $model, 'plate' => 'DEMO-'.$suffix,
            'year' => (string) $year, 'mileage' => (string) $mileage, 'dailyRate' => (string) $dailyRate, 'salePrice' => (string) $salePrice,
            'description' => $type === 'Moto' ? 'Scooter automatique pour les trajets urbains. Casque inclus selon la formule.' : 'Climatisation, boîte automatique et cinq places. Remise du véhicule au point convenu avec le loueur.',
            'fuel' => 'Essence', 'transmission' => 'Automatique', 'seats' => $type === 'Moto' ? '2' : '5',
            'condition' => 'Bon état', 'includedMileage' => '150',
            'deposit' => $dailyRate > 0 ? (string) ($dailyRate * 2) : '',
        ]);
        $images = [];
        foreach ([$photo, $photo.'-2', $photo.'-3'] as $image) {
            $name = substr(hash('sha256', 'vehicules-demo-photo-'.$image), 0, 40).'.webp';
            $this->files->put('vehicles/'.$name, $this->assets.'/'.$image.'.webp', 'image/webp');
            $images[] = $name;
        }
        $vehicle->addPhotos($images);
        if ($publishedAt !== null) {
            $vehicle->publish($publishedAt);
        }
        $this->manager->persist($vehicle);

        return $vehicle;
    }

    private function dates(\DateTimeImmutable $today, int $start, int $end): RentalDates
    {
        return new RentalDates($today->modify('+'.$start.' days'), $today->modify('+'.$end.' days'));
    }
}
