<?php

declare(strict_types=1);

namespace App\Identity;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class PhoneVerification
{
    public function __construct(
        private readonly HttpClientInterface $http,
        #[Autowire('%kernel.environment%')] private readonly string $environment,
        #[Autowire('%kernel.secret%')] private readonly string $secret,
        #[Autowire('%env(TWILIO_VERIFY_SERVICE_SID)%')] private readonly string $serviceSid,
        #[Autowire('%env(TWILIO_ACCOUNT_SID)%')] private readonly string $accountSid,
        #[Autowire('%env(TWILIO_AUTH_TOKEN)%')] private readonly string $authToken,
    ) {
    }

    /** @return array{reference: string, localCode: ?string} */
    public function start(string $phone): array
    {
        if ($this->isLocal()) {
            $code = (string) random_int(100000, 999999);
            $nonce = bin2hex(random_bytes(16));

            return ['reference' => $nonce.'.'.$this->digest($nonce, $phone, $code), 'localCode' => $code];
        }

        $result = $this->call('Verifications', ['To' => $phone, 'Channel' => 'sms', 'Locale' => 'fr']);
        if (($result['status'] ?? null) !== 'pending' || !is_string($result['sid'] ?? null)) {
            throw new PhoneVerificationUnavailable('Le service SMS ne peut pas démarrer la vérification.');
        }

        return ['reference' => $result['sid'], 'localCode' => null];
    }

    public function check(string $reference, string $phone, string $code): bool
    {
        if ($this->isLocal()) {
            [$nonce, $digest] = explode('.', $reference, 2);

            return hash_equals($digest, $this->digest($nonce, $phone, $code));
        }

        $result = $this->call('VerificationCheck', ['VerificationSid' => $reference, 'Code' => $code]);

        return ($result['status'] ?? null) === 'approved' && ($result['to'] ?? null) === $phone;
    }

    private function isLocal(): bool
    {
        return in_array($this->environment, ['dev', 'test'], true);
    }

    private function digest(string $nonce, string $phone, string $code): string
    {
        return hash_hmac('sha256', $nonce.'|'.$phone.'|'.$code, $this->secret);
    }

    private function call(string $action, array $body): array
    {
        if (!preg_match('/^VA[a-fA-F0-9]{32}$/D', $this->serviceSid) || $this->accountSid === '' || $this->authToken === '') {
            throw new PhoneVerificationUnavailable('Le service SMS doit être configuré.');
        }

        try {
            $response = $this->http->request('POST', "https://verify.twilio.com/v2/Services/{$this->serviceSid}/{$action}", [
                'auth_basic' => [$this->accountSid, $this->authToken],
                'body' => $body,
                'timeout' => 5,
                'max_duration' => 8,
                'max_redirects' => 0,
            ]);

            if ($action === 'VerificationCheck' && $response->getStatusCode() === 404) {
                return [];
            }

            return $response->toArray();
        } catch (ExceptionInterface) {
            throw new PhoneVerificationUnavailable('Le service SMS est temporairement indisponible.');
        }
    }
}
