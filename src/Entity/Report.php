<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'uniq_report_reporter_target', columns: ['reporter_id', 'target_key'])]
class Report
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 12)]
    public private(set) string $status = 'open';

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    public private(set) ?string $resolution = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    public readonly \DateTimeImmutable $reportedAt;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        public readonly User $reporter,
        #[ORM\Column(length: 36)]
        public readonly string $targetKey,
        #[ORM\Column(type: Types::TEXT)]
        public readonly string $reason,
    ) {
        if ($reason === '' || mb_strlen($reason) > 1000) {
            throw new \InvalidArgumentException('Décris le problème en 1 à 1 000 caractères.');
        }

        $this->reportedAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function close(string $status, string $resolution): void
    {
        if ($this->status !== 'open' || !in_array($status, ['dismissed', 'hidden'], true)
            || $resolution === '' || mb_strlen($resolution) > 1000) {
            throw new \DomainException('Un motif de résolution est requis pour traiter un signalement ouvert.');
        }

        $this->status = $status;
        $this->resolution = $resolution;
    }
}
