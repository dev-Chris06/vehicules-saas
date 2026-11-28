<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\BookingDocument;
use App\Identity\IdentityDocuments;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

#[AsCommand(name: 'app:documents:purge', description: 'Supprime les pièces clients au-delà de la durée de conservation')]
final class PurgeDocumentsCommand
{
    private const BATCH_SIZE = 500;

    public function __construct(
        private readonly EntityManagerInterface $manager,
        private readonly IdentityDocuments $documents,
        #[Autowire('%env(int:DOCUMENT_RETENTION_MONTHS)%')] private readonly int $retentionMonths,
    ) {
    }

    public function __invoke(OutputInterface $output): int
    {
        if ($this->retentionMonths < 1) {
            $output->writeln('<error>DOCUMENT_RETENTION_MONTHS doit être supérieur ou égal à 1.</error>');

            return Command::INVALID;
        }

        $threshold = (new \DateTimeImmutable('today', new \DateTimeZone('Africa/Porto-Novo')))
            ->modify(sprintf('-%d months', $this->retentionMonths));

        $documents = $this->manager->createQueryBuilder()
            ->select('document', 'booking')
            ->from(BookingDocument::class, 'document')
            ->join('document.booking', 'booking')
            ->where('booking.endsOn < :threshold')
            ->setParameter('threshold', $threshold, 'date_immutable')
            ->orderBy('document.id', 'ASC')
            ->setMaxResults(self::BATCH_SIZE)
            ->getQuery()
            ->getResult();

        $removed = 0;
        foreach ($documents as $document) {
            if (!$document instanceof BookingDocument) {
                continue;
            }

            $this->documents->remove($document->storageKey);
            $this->manager->remove($document);
            ++$removed;

            if ($removed % 100 === 0) {
                $this->manager->flush();
            }
        }

        $this->manager->flush();
        $output->writeln(sprintf('%d pièce(s) client supprimée(s) (conservation : %d mois).', $removed, $this->retentionMonths));

        return Command::SUCCESS;
    }
}
