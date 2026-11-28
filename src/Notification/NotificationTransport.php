<?php

declare(strict_types=1);

namespace App\Notification;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class NotificationTransport
{
    public function __construct(
        private readonly MailerInterface $mailer,
        private readonly HttpClientInterface $http,
        #[Autowire('%kernel.environment%')] private readonly string $environment,
        #[Autowire('%env(MAILER_DSN)%')] private readonly string $mailDsn,
        #[Autowire('%env(MAIL_FROM)%')] private readonly string $mailFrom,
        #[Autowire('%env(TWILIO_ACCOUNT_SID)%')] private readonly string $accountSid,
        #[Autowire('%env(TWILIO_AUTH_TOKEN)%')] private readonly string $authToken,
        #[Autowire('%env(TWILIO_MESSAGING_SERVICE_SID)%')] private readonly string $messagingServiceSid,
    ) {
    }

    public function send(array $record, bool $force = false): void
    {
        if (!$force && in_array($this->environment, ['test', 'dev'], true)) {
            return;
        }

        if ($record['channel'] === 'email') {
            if ($this->mailDsn === 'null://null' || !filter_var($this->mailFrom, FILTER_VALIDATE_EMAIL)) {
                throw new \RuntimeException('L’envoi d’e-mails doit être configuré.');
            }

            $this->mailer->send((new Email())->from($this->mailFrom)->to($record['recipient'])
                ->subject($record['subject'])->text($record['body']));

            return;
        }

        if ($record['channel'] !== 'sms' || !preg_match('/^AC[a-fA-F0-9]{32}$/D', $this->accountSid)
            || !preg_match('/^MG[a-fA-F0-9]{32}$/D', $this->messagingServiceSid) || $this->authToken === '') {
            throw new \RuntimeException('L’envoi des SMS doit être configuré.');
        }

        $result = $this->http->request('POST', "https://api.twilio.com/2010-04-01/Accounts/{$this->accountSid}/Messages.json", [
            'auth_basic' => [$this->accountSid, $this->authToken],
            'body' => ['To' => $record['recipient'], 'MessagingServiceSid' => $this->messagingServiceSid, 'Body' => $record['body']],
            'timeout' => 5,
            'max_duration' => 10,
            'max_redirects' => 0,
        ])->toArray();
        if (!isset($result['sid']) || in_array($result['status'] ?? '', ['canceled', 'failed', 'undelivered'], true)) {
            throw new \RuntimeException('Le prestataire SMS a refusé le message.');
        }
    }
}
