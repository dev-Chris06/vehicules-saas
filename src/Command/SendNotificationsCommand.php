<?php

declare(strict_types=1);

namespace App\Command;

use App\Notification\NotificationTransport;
use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:notifications:send', description: 'Traite la file de notifications')]
final class SendNotificationsCommand
{
    public function __construct(private readonly Connection $connection, private readonly NotificationTransport $transport)
    {
    }

    public function __invoke(OutputInterface $output): int
    {
        $sent = 0;
        $failed = 0;
        for ($index = 0; $index < 100; ++$index) {
            $record = $this->connection->fetchAssociative(
                "UPDATE notification_outbox SET available_at = NOW() + INTERVAL '5 minutes', attempts = attempts + 1
                 WHERE id = (SELECT id FROM notification_outbox
                   WHERE sent_at IS NULL AND available_at <= NOW() AND attempts < 10 ORDER BY available_at, id
                   LIMIT 1 FOR UPDATE SKIP LOCKED)
                 RETURNING id, channel, recipient, subject, body, attempts",
            );
            if ($record === false) {
                break;
            }

            try {
                $this->transport->send($record);
            } catch (\Exception) {
                ++$failed;
                $delay = min(60, 2 ** (int) $record['attempts']);
                $this->connection->executeStatement(
                    "UPDATE notification_outbox SET available_at = NOW() + (? * INTERVAL '1 minute') WHERE id = ?",
                    [$delay, $record['id']],
                );

                continue;
            }

            $this->connection->executeStatement('UPDATE notification_outbox SET sent_at = NOW() WHERE id = ?', [$record['id']]);
            ++$sent;
        }

        $output->writeln(sprintf('%d notification(s) traitée(s), %d échec(s) de transmission.', $sent, $failed));

        return $failed > 0 ? 1 : 0;
    }
}
