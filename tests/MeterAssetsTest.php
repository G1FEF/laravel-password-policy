<?php

use G1FEF\PasswordPolicy\MeterAssets;
use G1FEF\PasswordPolicy\PasswordPolicyServiceProvider;
use Illuminate\Console\Events\CommandFinished;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;
use Orchestra\Testbench\TestCase;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

final class MeterAssetsTest extends TestCase
{
    private string $directory;

    protected function getPackageProviders($app): array
    {
        return [PasswordPolicyServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $this->directory = sys_get_temp_dir().'/password-policy-'.bin2hex(random_bytes(8));
        $app->usePublicPath($this->directory);
    }

    protected function tearDown(): void
    {
        if (isset($this->directory)) {
            (new Filesystem)->deleteDirectory($this->directory);
        }

        parent::tearDown();
    }

    public function test_publish_tags_include_only_the_assets(): void
    {
        foreach (['laravel-assets', 'password-policy-assets'] as $tag) {
            $paths = ServiceProvider::pathsToPublish(PasswordPolicyServiceProvider::class, $tag);
            self::assertSame([$this->directory.'/vendor/password-policy'], array_values($paths));
            self::assertSame(realpath(__DIR__.'/../public'), realpath(array_key_first($paths)));
        }
    }

    public function test_discovery_publishes_missing_and_stale_files_only_when_needed(): void
    {
        // Laravel skips forwarding Symfony console events under PHPUnit.
        $output = new BufferedOutput;
        $discovered = new CommandFinished('package:discover', new ArrayInput([]), $output, 0);
        event(new CommandFinished('package:discover', new ArrayInput([]), $output, 1));
        event(new CommandFinished('config:cache', new ArrayInput([]), $output, 0));
        self::assertFalse(is_dir($this->directory));
        self::assertTrue(MeterAssets::needsPublishing());
        event($discovered);
        self::assertFalse(MeterAssets::needsPublishing());

        $output->fetch();
        event($discovered);
        self::assertSame('', $output->fetch());

        $directory = public_path('vendor/password-policy');
        file_put_contents($directory.'/meter.js', 'old script');
        file_put_contents($directory.'/custom.js', 'application script');
        self::assertTrue(MeterAssets::needsPublishing());
        event($discovered);
        self::assertFileEquals(__DIR__.'/../public/meter.js', $directory.'/meter.js');
        self::assertSame('application script', file_get_contents($directory.'/custom.js'));
        self::assertFalse(MeterAssets::needsPublishing());
    }

    public function test_rendered_scripts_use_independent_content_hashes_in_load_order(): void
    {
        $html = Blade::render('<x-password-policy::meter /><x-password-policy::meter />');
        preg_match_all('/<script defer src="([^"]+)"/', $html, $matches);
        $expected = [];
        foreach (['zxcvbn.js', 'meter.js'] as $file) {
            $expected[] = asset('vendor/password-policy/'.$file).'?v='.hash_file('xxh128', __DIR__.'/../public/'.$file);
        }
        self::assertSame($expected, $matches[1]);
    }
}
