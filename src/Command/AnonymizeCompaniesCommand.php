<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\AuditLog;
use App\Entity\Company;
use App\Entity\CompanyStatus;
use App\Entity\Inspection;
use App\Fleet\VehiclePhotos;
use App\Identity\IdentityDocuments;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

#[AsCommand(name: 'app:companies:anonymize', description: 'Anonymise les entreprises expirées au-delà de la durée de conservation')]
final class AnonymizeCompaniesCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $manager,
        private readonly IdentityDocuments $documents,
        private readonly VehiclePhotos $images,
        #[Autowire('%env(int:DOCUMENT_RETENTION_MONTHS)%')] private readonly int $retentionMonths,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('apply', null, InputOption::VALUE_NONE, 'Anonymise réellement les entreprises (simulation par défaut)');
        $this->addOption('limit', null, InputOption::VALUE_REQUIRED, 'Nombre maximal d’entreprises traitées', '100');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if ($this->retentionMonths < 1) {
            $output->writeln('<error>DOCUMENT_RETENTION_MONTHS doit être supérieur ou égal à 1.</error>');

            return Command::INVALID;
        }

        $now = new \DateTimeImmutable();
        $threshold = $now->modify(sprintf('-%d months', $this->retentionMonths));
        $limit = max(1, (int) $input->getOption('limit'));
        $companies = $this->manager->createQueryBuilder()
            ->select('company')
            ->from(Company::class, 'company')
            ->where('company.status = :verified')
            ->andWhere('company.suspensionReason IS NULL')
            ->andWhere('company.anonymizedAt IS NULL')
            ->andWhere('COALESCE(company.paidUntil, company.trialEndsAt) IS NOT NULL')
            ->andWhere('COALESCE(company.paidUntil, company.trialEndsAt) < :threshold')
            ->andWhere('NOT EXISTS (SELECT payment.id FROM App\Entity\SubscriptionPayment payment
                WHERE payment.company = company AND payment.status = :pending)')
            ->setParameter('verified', CompanyStatus::Verified)
            ->setParameter('pending', 'pending')
            ->setParameter('threshold', $threshold, Types::DATETIMETZ_IMMUTABLE)
            ->orderBy('company.id', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        $apply = (bool) $input->getOption('apply');
        $anonymized = 0;
        $errors = 0;
        foreach ($companies as $company) {
            if (!$company instanceof Company) {
                continue;
            }

            $output->writeln(sprintf(
                '%sEntreprise %d · %s · accès terminé le %s',
                $apply ? '' : '[simulation] ',
                $company->getId(),
                $company->name,
                $company->accessEndsAt()?->format('d/m/Y') ?? 'inconnue',
            ));
            if (!$apply) {
                continue;
            }

            try {
                if ($company->identityDocument !== null) {
                    $this->documents->remove($company->identityDocument);
                }
                if ($company->logo !== null) {
                    $this->images->remove($company->logo);
                }

                $inspections = $this->manager->createQueryBuilder()
                    ->select('inspection')
                    ->from(Inspection::class, 'inspection')
                    ->join('inspection.booking', 'booking')
                    ->join('booking.vehicle', 'vehicle')
                    ->where('vehicle.company = :company AND inspection.contract IS NOT NULL')
                    ->setParameter('company', $company)
                    ->getQuery()
                    ->getResult();
                foreach ($inspections as $inspection) {
                    if ($inspection instanceof Inspection) {
                        $inspection->anonymizeContract();
                    }
                }

                $this->manager->getConnection()->executeStatement(
                    'UPDATE vehicle_booking SET offline_client = ?
                     WHERE offline_client IS NOT NULL
                       AND vehicle_id IN (SELECT id FROM vehicle WHERE company_id = ?)',
                    ['Client anonymisé', $company->getId()],
                );

                $company->anonymize($now);
                $this->manager->persist(new AuditLog(null, 'company_anonymized', 'company', (int) $company->getId()));
                ++$anonymized;
            } catch (\Throwable $exception) {
                ++$errors;
                $output->writeln('<error>Échec pour l’entreprise '.$company->getId().' : '.$exception->getMessage().'</error>');
            }
        }

        $this->manager->flush();
        $output->writeln($apply
            ? sprintf('%d entreprise(s) anonymisée(s), %d erreur(s).', $anonymized, $errors)
            : sprintf('%d entreprise(s) seraient anonymisée(s). Relance avec --apply pour exécuter.', count($companies)));

        return $errors > 0 ? Command::FAILURE : Command::SUCCESS;
    }
}
