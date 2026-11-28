<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\AuditLog;
use App\Entity\Company;
use App\Entity\CompanyStatus;
use App\Identity\IdentityDocuments;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

#[AsCommand(name: 'app:companies:purge-documents', description: 'Supprime les pièces d’entreprise après la durée de conservation')]
final class PurgeCompanyDocumentsCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $manager,
        private readonly IdentityDocuments $documents,
        #[Autowire('%env(int:DOCUMENT_RETENTION_MONTHS)%')] private readonly int $retentionMonths,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('apply', null, InputOption::VALUE_NONE, 'Supprime réellement les pièces (simulation par défaut)');
        $this->addOption('limit', null, InputOption::VALUE_REQUIRED, 'Nombre maximal d’entreprises traitées', '200');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if ($this->retentionMonths < 1) {
            $output->writeln('<error>DOCUMENT_RETENTION_MONTHS doit être supérieur ou égal à 1.</error>');

            return Command::INVALID;
        }

        $threshold = (new \DateTimeImmutable())->modify(sprintf('-%d months', $this->retentionMonths));
        $limit = max(1, (int) $input->getOption('limit'));
        $companies = $this->manager->createQueryBuilder()
            ->select('company')
            ->from(Company::class, 'company')
            ->where('company.identityDocument IS NOT NULL')
            ->andWhere('(company.status = :rejected AND company.rejectedAt IS NOT NULL AND company.rejectedAt < :threshold)
                OR (company.status = :verified AND company.suspensionReason IS NULL
                    AND COALESCE(company.paidUntil, company.trialEndsAt) IS NOT NULL
                    AND COALESCE(company.paidUntil, company.trialEndsAt) < :threshold)')
            ->setParameter('rejected', CompanyStatus::Rejected)
            ->setParameter('verified', CompanyStatus::Verified)
            ->setParameter('threshold', $threshold, Types::DATETIMETZ_IMMUTABLE)
            ->orderBy('company.id', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        $apply = (bool) $input->getOption('apply');
        $purged = 0;
        $errors = 0;
        foreach ($companies as $company) {
            if (!$company instanceof Company || $company->identityDocument === null) {
                continue;
            }

            $output->writeln(sprintf(
                '%sEntreprise %d · %s · pièce %s',
                $apply ? '' : '[simulation] ',
                $company->getId(),
                $company->name,
                $company->identityDocument,
            ));
            if (!$apply) {
                continue;
            }

            try {
                $this->documents->remove($company->identityDocument);
                $company->purgeIdentityDocument();
                $this->manager->persist(new AuditLog(null, 'company_identity_purged', 'company', (int) $company->getId()));
                ++$purged;
            } catch (\Throwable $exception) {
                ++$errors;
                $output->writeln('<error>Échec pour l’entreprise '.$company->getId().' : '.$exception->getMessage().'</error>');
            }
        }

        $this->manager->flush();
        $output->writeln($apply
            ? sprintf('%d pièce(s) d’entreprise supprimée(s), %d erreur(s).', $purged, $errors)
            : sprintf('%d pièce(s) seraient supprimée(s). Relance avec --apply pour exécuter.', count($companies)));

        return $errors > 0 ? Command::FAILURE : Command::SUCCESS;
    }
}
