<?php

declare(strict_types=1);

namespace App\Notification;

use App\Entity\Company;
use App\Entity\CompanyRole;
use App\Entity\User;
use App\Repository\MembershipRepository;
use Doctrine\DBAL\Connection;

final class Notifications
{
    public function __construct(private readonly Connection $connection, private readonly MembershipRepository $memberships)
    {
    }

    /** @param list<CompanyRole> $roles */
    public function toCompany(
        Company $company,
        string $key,
        string $subject,
        string $body,
        bool $alsoSms = true,
        array $roles = [CompanyRole::Owner, CompanyRole::Manager],
    ): void {
        foreach ($this->memberships->forCompany($company) as $membership) {
            if (in_array($membership->role, $roles, true)) {
                $this->toUser($membership->getMember(), $key, $subject, $body, $alsoSms);
            }
        }
    }

    public function toUser(User $user, string $key, string $subject, string $body, bool $alsoSms = true): void
    {
        $email = $user->getEmail();
        $phone = $user->getPhone();
        if ($email !== null) {
            $this->insert($key, 'email', $email, $subject, $body);
        }
        if ($alsoSms && $phone !== null && $user->hasVerifiedPhone()) {
            $this->insert($key, 'sms', $phone, $subject, $body);
        }
    }

    private function insert(string $key, string $channel, string $recipient, string $subject, string $body): void
    {
        $this->connection->executeStatement(
            'INSERT INTO notification_outbox (event_key, channel, recipient, subject, body, available_at)
             VALUES (?, ?, ?, ?, ?, NOW()) ON CONFLICT (event_key, channel, recipient) DO NOTHING',
            [$key, $channel, $recipient, $subject, $body],
        );
    }
}
