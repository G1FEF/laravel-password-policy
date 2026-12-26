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
