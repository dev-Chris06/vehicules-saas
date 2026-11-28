<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'notification_outbox')]
#[ORM\UniqueConstraint(name: 'uniq_notification_event_channel', columns: ['event_key', 'channel', 'recipient'])]
#[ORM\Index(name: 'idx_notification_due', columns: ['available_at', 'sent_at'])]
class Notification
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 120)]
    private string $eventKey;

    #[ORM\Column(length: 8)]
    private string $channel;

    #[ORM\Column(length: 254)]
    private string $recipient;

    #[ORM\Column(length: 150)]
    private string $subject;

    #[ORM\Column(type: Types::TEXT)]
    private string $body;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $availableAt;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $sentAt = null;

    #[ORM\Column(options: ['default' => 0])]
    private int $attempts = 0;
}
