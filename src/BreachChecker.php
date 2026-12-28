<?php

namespace G1FEF\PasswordPolicy;

use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Exception\RequestException;

final class BreachChecker
{
    public function __construct(private readonly ClientInterface $http = new Client) {}

    // null means unavailable. A definitive LAN false must stop the lookup.
    public function compromised(#[\SensitiveParameter] string $password): ?bool
    {
        $digest = strtoupper(sha1($password));
        $result = $this->lan($digest);
        if ($result instanceof LookupFailure) {
            $result = $this->publicRange($digest);
        }

        return is_bool($result) ? $result : null;
    }

    /**
     * Test both lookup APIs independently with LANHIBP's public positive control.
     *
     * @return array{lanhibp: array{available: bool, reason: ?string, http_status: ?int}, public_hibp: array{available: bool, reason: ?string, http_status: ?int}}
     */
    public function availability(): array
    {
        $digest = strtoupper(sha1('password'));

        return [
            'lanhibp' => $this->diagnostic($this->lan($digest)),
            'public_hibp' => $this->diagnostic($this->publicRange($digest)),
        ];
    }

    private function diagnostic(bool|LookupFailure $result): array
    {
        if ($result === false) {
            $result = new LookupFailure('The known compromised test value was not detected.', 200);
        }

        if ($result instanceof LookupFailure) {
            return ['available' => false, 'reason' => $result->reason, 'http_status' => $result->httpStatus];
        }

        return ['available' => true, 'reason' => null, 'http_status' => 200];
    }

    private function lan(#[\SensitiveParameter] string $digest): bool|LookupFailure
    {
        $server = trim((string) config('password-policy.breaches.server'));
        if ($server === '') {
            return new LookupFailure('LANHIBP_SERVER is not configured.');
        }

        if (! str_contains($server, '://')) {
            $server = 'https://'.$server;
        }

        if (! preg_match('~\Ahttps://(?:[a-z0-9._-]+|\[[a-f0-9:]+\])(?::[0-9]{1,5})?(?:/v1/check)?/?\z~i', $server)
            || ! filter_var($server, FILTER_VALIDATE_URL)) {
            return new LookupFailure('LANHIBP_SERVER must be a valid HTTPS host or /v1/check URL.');
        }

        $host = strtolower(rtrim(parse_url($server, PHP_URL_HOST), '.'));
        if ($host === 'pwnedpasswords.com' || str_ends_with($host, '.pwnedpasswords.com')) {
            return new LookupFailure('LANHIBP_SERVER cannot point to public HIBP.');
        }

        $url = rtrim($server, '/');
        if (! str_ends_with($url, '/v1/check')) {
            $url .= '/v1/check';
        }

        $ca = config('password-policy.breaches.ca');
        if ($ca && (! is_string($ca) || ! is_file($ca) || ! is_readable($ca))) {
            return new LookupFailure('LANHIBP_CA must point to a readable CA file.');
        }

        $body = $this->request('POST', $url, [
            'headers' => ['Content-Type' => 'text/plain', 'Accept' => 'application/json'],
            'body' => $digest,
            'verify' => $ca ?: true,
            'proxy' => '',
        ]);

        if ($body instanceof LookupFailure) {
            return $body;
        }

        $answer = json_decode($body, true)['possibly_pwned'] ?? null;

        return is_bool($answer) ? $answer : new LookupFailure('Expected a JSON boolean field named possibly_pwned.', 200);
    }

    private function publicRange(#[\SensitiveParameter] string $digest): bool|LookupFailure
    {
        $body = $this->request('GET', 'https://api.pwnedpasswords.com/range/'.substr($digest, 0, 5), [
            'headers' => ['Add-Padding' => 'true', 'User-Agent' => 'G1FEF-Laravel-Password-Policy'],
        ]);

        if ($body instanceof LookupFailure) {
            return $body;
        }

        $found = false;
        foreach (explode("\n", trim($body)) as $line) {
            if (! preg_match('/\A([A-F0-9]{35}):([0-9]+)\z/i', rtrim($line, "\r"), $parts)) {
                return new LookupFailure('Invalid Pwned Passwords range response.', 200);
            }
            if ((int) $parts[2] > 0 && hash_equals(substr($digest, 5), strtoupper($parts[1]))) {
                $found = true;
            }
        }

        return $found;
    }

    private function request(string $method, string $url, #[\SensitiveParameter] array $options): string|LookupFailure
    {
        try {
            $response = $this->http->request($method, $url, $options + [
                'http_errors' => false,
                'allow_redirects' => false,
                'verify' => true,
                'connect_timeout' => max(0.1, (float) config('password-policy.breaches.connect_timeout', 1)),
                'timeout' => max(0.1, (float) config('password-policy.breaches.timeout', 3)),
            ]);

            $status = $response->getStatusCode();
            if ($status !== 200) {
                $lan = $method === 'POST';
                $error = $lan && $status === 503 ? (json_decode((string) $response->getBody(), true)['error'] ?? null) : null;
                $reason = match (true) {
                    $error === 'initial_sync' => 'LANHIBP initial synchronisation is incomplete.',
                    $error === 'range_unavailable' => 'LANHIBP cannot read the requested range.',
                    $status === 403 && $lan => 'Access denied. Check the LANHIBP source IP allowlist.',
                    $status === 429 => 'The service rate limit was reached.',
                    $status >= 300 && $status < 400 => 'Redirect refused. Check the endpoint URL.',
                    $status === 404 => 'Lookup endpoint not found.',
                    default => "Unexpected HTTP status {$status}.",
                };

                return new LookupFailure($reason, $status);
            }

            return (string) $response->getBody();
        } catch (GuzzleException|\RuntimeException|\InvalidArgumentException $exception) {
            // Transport messages can contain the URL, proxy details or request data.
            $errno = $exception instanceof ConnectException || $exception instanceof RequestException
                ? ($exception->getHandlerContext()['errno'] ?? null) : null;

            return new LookupFailure(match ($errno) {
                5 => 'Proxy hostname could not be resolved.',
                6 => 'Server hostname could not be resolved (DNS).',
                7 => 'Could not connect to the server.',
                28 => 'Request timed out.',
                35 => 'TLS handshake failed.',
                51, 60 => 'TLS certificate verification failed.',
                77 => 'Could not load the CA certificate bundle.',
                default => 'Connection or request failed.',
            });
        }
    }
}
