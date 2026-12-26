<?php

namespace G1FEF\PasswordPolicy;

use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;

final class BreachChecker
{
    public function __construct(private readonly ClientInterface $http = new Client) {}

    // null means unavailable. A definitive LAN false must stop the lookup.
    public function compromised(#[\SensitiveParameter] string $password): ?bool
    {
        $digest = strtoupper(sha1($password));

        return $this->lan($digest) ?? $this->publicRange($digest);
    }

    private function lan(#[\SensitiveParameter] string $digest): ?bool
    {
        $server = trim((string) config('password-policy.breaches.server'));
        if ($server === '') {
            return null;
        }

        if (! str_contains($server, '://')) {
            $server = 'https://'.$server;
        }

        if (! preg_match('~\Ahttps://(?:[a-z0-9._-]+|\[[a-f0-9:]+\])(?::[0-9]{1,5})?(?:/v1/check)?/?\z~i', $server)
            || ! filter_var($server, FILTER_VALIDATE_URL)) {
            return null;
        }

        $host = strtolower(rtrim(parse_url($server, PHP_URL_HOST), '.'));
        if ($host === 'pwnedpasswords.com' || str_ends_with($host, '.pwnedpasswords.com')) {
            return null;
        }

        $url = rtrim($server, '/');
        if (! str_ends_with($url, '/v1/check')) {
            $url .= '/v1/check';
        }

        $ca = config('password-policy.breaches.ca');
        if ($ca && (! is_string($ca) || ! is_file($ca) || ! is_readable($ca))) {
            return null;
        }

        $body = $this->request('POST', $url, [
            'headers' => ['Content-Type' => 'text/plain', 'Accept' => 'application/json'],
            'body' => $digest,
            'verify' => $ca ?: true,
            'proxy' => '',
        ]);

        $answer = json_decode($body ?? '', true)['possibly_pwned'] ?? null;

        return is_bool($answer) ? $answer : null;
    }

    private function publicRange(#[\SensitiveParameter] string $digest): ?bool
    {
        $body = $this->request('GET', 'https://api.pwnedpasswords.com/range/'.substr($digest, 0, 5), [
            'headers' => ['Add-Padding' => 'true', 'User-Agent' => 'G1FEF-Laravel-Password-Policy'],
        ]);

        $found = false;
        foreach (explode("\n", trim($body ?? '')) as $line) {
            if (! preg_match('/\A([A-F0-9]{35}):([0-9]+)\z/i', rtrim($line, "\r"), $parts)) {
                return null;
            }
            if ((int) $parts[2] > 0 && hash_equals(substr($digest, 5), strtoupper($parts[1]))) {
                $found = true;
            }
        }

        return $found;
    }

    private function request(string $method, string $url, #[\SensitiveParameter] array $options): ?string
    {
        try {
            $response = $this->http->request($method, $url, $options + [
                'http_errors' => false,
                'allow_redirects' => false,
                'verify' => true,
                'connect_timeout' => max(0.1, (float) config('password-policy.breaches.connect_timeout', 1)),
                'timeout' => max(0.1, (float) config('password-policy.breaches.timeout', 3)),
            ]);

            return $response->getStatusCode() === 200 ? (string) $response->getBody() : null;
        } catch (GuzzleException|\RuntimeException|\InvalidArgumentException) {
            return null;
        }
    }
}
