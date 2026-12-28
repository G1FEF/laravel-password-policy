<?php

use G1FEF\PasswordPolicy\BreachChecker;
use G1FEF\PasswordPolicy\PasswordPolicy;
use G1FEF\PasswordPolicy\PasswordPolicyServiceProvider;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Validator;
use Orchestra\Testbench\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class PolicyTest extends TestCase
{
    private const PASS = 'ß!G6X8&z2X4ef-WGh50k ';

    private array $history = [];

    protected function getPackageProviders($app): array
    {
        return [PasswordPolicyServiceProvider::class];
    }

    protected function setUp(): void
    {
        parent::setUp();
        config(['password-policy.breaches.server' => 'https://lan.test:8443/',
            'password-policy.breaches.ca' => null, 'password-policy.breaches.enabled' => true]);
        $this->mockHttp();
    }

    private function mockHttp(...$queue): BreachChecker
    {
        $stack = HandlerStack::create(new MockHandler($queue));
        $stack->push(Middleware::history($this->history));
        $checker = new BreachChecker(new Client(['handler' => $stack]));
        app()->instance(BreachChecker::class, $checker);

        return $checker;
    }

    private function valid($value = self::PASS, string $profile = 'default', array $inputs = []): bool
    {
        return Validator::make(['password' => $value, 'password_confirmation' => $value],
            ['password' => PasswordPolicy::rules($profile, $inputs)])->passes();
    }

    private function loadProfileEnvironment(array $values): void
    {
        $original = $_SERVER;
        try {
            $_SERVER = $values + $_SERVER;
            $settings = require __DIR__.'/../config/password-policy.php';
            config(['password-policy.profiles' => $settings['profiles']]);
        } finally {
            $_SERVER = $original;
        }
    }

    public function test_profile_defaults_and_partial_override(): void
    {
        $default = ['min' => 15, 'max' => 128, 'score' => 3];
        self::assertSame($default, PasswordPolicy::profile('default'));
        self::assertSame(['min' => 16, 'max' => 128, 'score' => 4], PasswordPolicy::profile('staff'));

        $this->loadProfileEnvironment(['STAFF_PASSWORD_MIN_LENGTH' => '20']);
        self::assertSame($default, PasswordPolicy::profile('default'));
        self::assertSame(['min' => 20, 'max' => 128, 'score' => 4], PasswordPolicy::profile('staff'));
    }

    public function test_environment_controls_both_validation_and_meter(): void
    {
        $this->loadProfileEnvironment([
            'PASSWORD_MIN_LENGTH' => '18',
            'PASSWORD_MAX_LENGTH' => '22',
            'PASSWORD_MIN_SCORE' => '0',
            'STAFF_PASSWORD_MIN_LENGTH' => '20',
            'STAFF_PASSWORD_MAX_LENGTH' => '24',
            'STAFF_PASSWORD_MIN_SCORE' => '2',
        ]);
        config(['password-policy.breaches.enabled' => false]);

        foreach (['default' => [18, 22, 0], 'staff' => [20, 24, 2]] as $name => [$min, $max, $score]) {
            self::assertSame(compact('min', 'max', 'score'), PasswordPolicy::profile($name));
            $html = Blade::render('<x-password-policy::meter :profile="$name" />', compact('name'));
            foreach (compact('min', 'max', 'score') as $key => $number) {
                self::assertStringContainsString('data-'.$key.'="'.$number.'"', $html);
            }
            $sample = 'y7!B83Mq@2sX9&kL0w47Ga8Fz';
            self::assertFalse($this->valid(substr($sample, 0, $min - 1), $name));
            self::assertTrue($this->valid(substr($sample, 0, $min), $name));
            self::assertTrue($this->valid(substr($sample, 0, $max), $name));
            self::assertFalse($this->valid(substr($sample, 0, $max + 1), $name));
        }

        self::assertTrue($this->valid(str_repeat('a', 20)));
        self::assertFalse($this->valid(str_repeat('a', 20), 'staff'));
        self::assertSame([], $this->history);
    }

    public static function invalidSettings(): iterable
    {
        yield 'non-numeric score' => ['PASSWORD_MIN_SCORE', 'weak', 'default'];
        yield 'boolean' => ['STAFF_PASSWORD_MIN_SCORE', 'true', 'staff'];
        yield 'fraction' => ['PASSWORD_MIN_LENGTH', '15.5', 'default'];
        yield 'zero length' => ['STAFF_PASSWORD_MIN_LENGTH', '0', 'staff'];
        yield 'reversed limits' => ['PASSWORD_MAX_LENGTH', '14', 'default'];
        yield 'score above four' => ['STAFF_PASSWORD_MIN_SCORE', '5', 'staff'];
        yield 'negative score' => ['PASSWORD_MIN_SCORE', '-1', 'default'];
    }

    #[DataProvider('invalidSettings')]
    public function test_invalid_environment_is_rejected(string $key, string $value, string $profile): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->loadProfileEnvironment([$key => $value]);
        PasswordPolicy::rules($profile);
    }

    public function test_local_checks_run_before_network(): void
    {
        foreach ([null, [], 'short', str_repeat('x', 129), 'passwordpasswordpassword'] as $bad) {
            self::assertFalse($this->valid($bad));
        }
        self::assertFalse($this->valid(inputs: [self::PASS]));
        self::assertFalse(Validator::make(['password' => self::PASS],
            ['password' => PasswordPolicy::rules()])->passes());
        self::assertSame([], $this->history);
    }

    public function test_profiles_and_disabled_breach_checks(): void
    {
        config(['password-policy.breaches.enabled' => false,
            'password-policy.profiles.custom' => ['min' => 15, 'max' => 15, 'score' => 0]]);
        self::assertTrue($this->valid(str_repeat('a', 15), 'custom'));
        self::assertFalse($this->valid(str_repeat('a', 16), 'custom'));
        self::assertFalse($this->valid(str_repeat('a', 15)));
        self::assertTrue($this->valid(profile: 'staff'));
        self::assertSame([], $this->history);
        $this->expectException(InvalidArgumentException::class);
        PasswordPolicy::rules('missing');
    }

    public function test_either_lan_answer_is_final(): void
    {
        $this->mockHttp(new Response(200, [], '{"possibly_pwned":false}'),
            new Response(200, [], '{"possibly_pwned":true}'));
        self::assertTrue($this->valid());
        self::assertFalse($this->valid());
        self::assertCount(2, $this->history);
        foreach ($this->history as ['request' => $request, 'options' => $options]) {
            self::assertSame('POST', $request->getMethod());
            self::assertSame('https://lan.test:8443/v1/check', (string) $request->getUri());
            self::assertSame('text/plain', $request->getHeaderLine('Content-Type'));
            self::assertSame(strtoupper(sha1(self::PASS)), (string) $request->getBody());
            self::assertTrue($options['verify']);
            self::assertFalse($options['allow_redirects']);
            self::assertSame(3.0, $options['timeout']);
        }
    }

    public static function unavailable(): iterable
    {
        yield 'down' => [new Response(503)];
        yield 'redirect' => [new Response(307, ['Location' => 'https://other.test'])];
        yield 'timeout' => [new ConnectException('timeout', new Request('POST', 'https://lan.test'))];
        yield 'string boolean' => [new Response(200, [], '{"possibly_pwned":"false"}')];
        yield 'invalid JSON' => [new Response(200, [], '<html>')];
        yield 'missing field' => [new Response(200, [], '{}')];
    }

    #[DataProvider('unavailable')]
    public function test_fallback_sends_only_prefix_and_rejects_match($failure): void
    {
        $digest = strtoupper(sha1(self::PASS));
        $this->mockHttp($failure, new Response(200, [], str_repeat('A', 35).":0\r\n".substr($digest, 5).":1\r\n"));
        self::assertFalse($this->valid());
        self::assertCount(2, $this->history);
        $request = $this->history[1]['request'];
        self::assertSame('GET', $request->getMethod());
        self::assertSame('https://api.pwnedpasswords.com/range/'.substr($digest, 0, 5), (string) $request->getUri());
        self::assertSame('', (string) $request->getBody());
        self::assertSame('true', $request->getHeaderLine('Add-Padding'));
    }

    public function test_public_padding_and_unavailable_are_distinct(): void
    {
        config(['password-policy.breaches.server' => null]);
        $checker = $this->mockHttp(new Response(200, [], substr(sha1(self::PASS), 5).':0'),
            new Response(200, [], 'malformed'), new Response(429));
        self::assertFalse($checker->compromised(self::PASS));
        self::assertNull($checker->compromised(self::PASS));
        self::assertNull($checker->compromised(self::PASS));
    }

    public function test_insecure_lan_url_is_never_contacted(): void
    {
        config(['password-policy.breaches.server' => 'http://lan.test']);
        $this->mockHttp(new Response(503));
        self::assertTrue($this->valid());
        self::assertSame('api.pwnedpasswords.com', $this->history[0]['request']->getUri()->getHost());
    }

    public function test_double_outage_keeps_local_policy(): void
    {
        $this->mockHttp(new Response(503), new ConnectException('timeout', new Request('GET', 'https://example.org')));
        self::assertTrue($this->valid());
        self::assertFalse($this->valid('passwordpasswordpassword'));
        self::assertCount(2, $this->history);
    }

    public function test_private_ca_is_scoped_to_lan(): void
    {
        config(['password-policy.breaches.server' => 'lan.test:8443',
            'password-policy.breaches.ca' => __FILE__]);
        $this->mockHttp(new Response(503), new Response(200, [], str_repeat('B', 35).':77'));
        self::assertTrue($this->valid());
        self::assertSame('https://lan.test:8443/v1/check', (string) $this->history[0]['request']->getUri());
        self::assertSame(__FILE__, $this->history[0]['options']['verify']);
        self::assertTrue($this->history[1]['options']['verify']);
    }

    public function test_public_service_cannot_receive_full_digest_by_misconfiguration(): void
    {
        config(['password-policy.breaches.server' => 'https://api.pwnedpasswords.com']);
        $this->mockHttp(new Response(503));
        self::assertTrue($this->valid());
        self::assertSame('GET', $this->history[0]['request']->getMethod());
        self::assertSame('', (string) $this->history[0]['request']->getBody());
    }

    public function test_availability_checks_both_lookup_apis_even_when_validation_is_disabled(): void
    {
        config(['password-policy.breaches.enabled' => false]);
        $digest = strtoupper(sha1('password'));
        $checker = $this->mockHttp(new Response(200, [], '{"possibly_pwned":true}'),
            new Response(200, [], str_repeat('0', 35).":0\r\n".substr($digest, 5).":123\r\n"));
        $healthy = ['available' => true, 'reason' => null, 'http_status' => 200];
        self::assertSame(['lanhibp' => $healthy, 'public_hibp' => $healthy], $checker->availability());
        self::assertCount(2, $this->history);
        [$lan, $public] = array_column($this->history, 'request');
        self::assertSame('https://lan.test:8443/v1/check', (string) $lan->getUri());
        self::assertSame($digest, (string) $lan->getBody());
        self::assertSame('https://api.pwnedpasswords.com/range/5BAA6', (string) $public->getUri());
        self::assertSame('', (string) $public->getBody());
        self::assertSame('true', $public->getHeaderLine('Add-Padding'));
    }

    public static function diagnosticFailures(): iterable
    {
        yield 'initial sync' => [new Response(503, [], '{"error":"initial_sync"}'), 503, 'synchronisation'];
        yield 'range unavailable' => [new Response(503, [], '{"error":"range_unavailable"}'), 503, 'range'];
        yield 'forbidden' => [new Response(403), 403, 'allowlist'];
        yield 'redirect' => [new Response(302), 302, 'Redirect'];
        yield 'invalid JSON' => [new Response(200, [], 'sensitive detail'), 200, 'possibly_pwned'];
        yield 'negative test result' => [new Response(200, [], '{"possibly_pwned":false}'), 200, 'not detected'];
        yield 'unrecognised error' => [new Response(503, [], '{"error":"sensitive detail"}'), 503, 'HTTP status 503'];
        foreach ([6 => 'DNS', 7 => 'connect', 28 => 'timed out', 35 => 'TLS', 60 => 'certificate'] as $errno => $reason) {
            yield $reason => [new ConnectException('sensitive detail', new Request('POST', 'https://lan.test'),
                null, ['errno' => $errno]), null, $reason];
        }
    }

    #[DataProvider('diagnosticFailures')]
    public function test_diagnostics_report_independent_sanitised_failures($failure, ?int $status, string $reason): void
    {
        $result = $this->mockHttp($failure, new Response(429, [], 'sensitive detail'))->availability();
        self::assertFalse($result['lanhibp']['available']);
        self::assertSame($status, $result['lanhibp']['http_status']);
        self::assertStringContainsString($reason, $result['lanhibp']['reason']);
        self::assertFalse($result['public_hibp']['available']);
        self::assertSame(429, $result['public_hibp']['http_status']);
        self::assertStringContainsString('rate limit', $result['public_hibp']['reason']);
        self::assertStringNotContainsString('sensitive detail', json_encode($result));
    }

    public function test_invalid_lan_configuration_does_not_prevent_the_public_probe(): void
    {
        config(['password-policy.breaches.server' => null]);
        $result = $this->mockHttp(new Response(200, [], substr(sha1('password'), 5).':1'))->availability();
        self::assertSame(['available' => false, 'reason' => 'LANHIBP_SERVER is not configured.',
            'http_status' => null], $result['lanhibp']);
        self::assertTrue($result['public_hibp']['available']);
        self::assertCount(1, $this->history);

        config(['password-policy.breaches.server' => 'lan.test', 'password-policy.breaches.ca' => '/missing/ca.pem']);
        $result = $this->mockHttp(new Response(200, [], '<html>'))->availability();
        self::assertStringContainsString('LANHIBP_CA', $result['lanhibp']['reason']);
        self::assertStringContainsString('Invalid', $result['public_hibp']['reason']);
    }

    public function test_public_padding_does_not_count_as_a_successful_probe(): void
    {
        $result = $this->mockHttp(new Response(200, [], '{"possibly_pwned":true}'),
            new Response(200, [], substr(sha1('password'), 5).':0'))->availability();
        self::assertTrue($result['lanhibp']['available']);
        self::assertFalse($result['public_hibp']['available']);
        self::assertStringContainsString('not detected', $result['public_hibp']['reason']);
    }

    public function test_blade(): void
    {
        $html = Blade::render('<x-password-policy::meter /><x-password-policy::meter for="staff" profile="staff" />');
        if ($path = getenv('METER_FIXTURE')) {
            file_put_contents($path, $html);
        }
        self::assertSame(1, substr_count($html, '/meter.js'));
        self::assertSame(1, substr_count($html, '/zxcvbn.js'));
        self::assertStringContainsString('data-password-meter="staff"', $html);
        self::assertStringContainsString('data-min="16"', $html);
        self::assertStringContainsString('data-score="4"', $html);
    }
}
