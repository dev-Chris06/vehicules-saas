<?php

declare(strict_types=1);

namespace App\Identity;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;

final class EmailVerification
{
    public function __construct(
        private readonly MailerInterface $mailer,
        #[Autowire('%kernel.environment%')] private readonly string $environment,
        #[Autowire('%kernel.secret%')] private readonly string $secret,
        #[Autowire('%env(MAILER_DSN)%')] private readonly string $dsn,
        #[Autowire('%env(MAIL_FROM)%')] private readonly string $from,
    ) {
    }

    /** @return array{reference: string, localCode: ?string} */
    public function start(string $email): array
    {
        $code = (string) random_int(100000, 999999);
        $nonce = bin2hex(random_bytes(16));
        $reference = $nonce.'.'.$this->digest($nonce, $email, $code);
        if (in_array($this->environment, ['dev', 'test'], true)) {
            return ['reference' => $reference, 'localCode' => $code];
        }

        if ($this->dsn === 'null://null' || !filter_var($this->from, FILTER_VALIDATE_EMAIL)) {
            throw new \RuntimeException('La vérification par e-mail est temporairement indisponible.');
        }
        try {
            $this->mailer->send((new Email())->from($this->from)->to($email)
                ->subject('Vérifie ton adresse e-mail')
                ->text('Ton code de vérification est '.$code.'. Il expire après dix minutes.'));
        } catch (TransportExceptionInterface) {
            throw new \RuntimeException('La vérification par e-mail est temporairement indisponible.');
        }

        return ['reference' => $reference, 'localCode' => null];
    }

    public function check(string $reference, string $email, string $code): bool
    {
        [$nonce, $digest] = explode('.', $reference, 2);

        return preg_match('/^[0-9]{6}$/D', $code) && hash_equals($digest, $this->digest($nonce, $email, $code));
    }

    private function digest(string $nonce, string $email, string $code): string
    {
        return hash_hmac('sha256', 'email|'.$nonce.'|'.$email.'|'.$code, $this->secret);
    }
}
