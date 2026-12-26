# Laravel Password Policy

[![Latest Stable Version](https://poser.pugx.org/g1fef/laravel-password-policy/v/stable)](https://packagist.org/packages/g1fef/laravel-password-policy)
[![Total Downloads](https://poser.pugx.org/g1fef/laravel-password-policy/downloads)](https://packagist.org/packages/g1fef/laravel-password-policy/stats)
[![Licence](https://poser.pugx.org/g1fef/laravel-password-policy/license)](https://github.com/G1FEF/laravel-password-policy/blob/main/LICENSE)

Reusable password validation for Laravel 12 and 13. Requires PHP 8.2 or later within the framework's supported range. Enable PHP cURL for separate connection and total timeouts. The meter runs locally with bundled zxcvbn 4.4.2. No CDN or frontend build is required.

## Install from Packagist (recommended)

From the root of your Laravel application, install [g1fef/laravel-password-policy](https://packagist.org/packages/g1fef/laravel-password-policy) with Composer. No custom repository configuration is required.

```sh
composer require g1fef/laravel-password-policy
```

Laravel discovers the service provider automatically. Publish the assets to use the live Blade meter and the configuration file to customise the password rules.

```sh
php artisan vendor:publish --tag=password-policy-assets
php artisan vendor:publish --tag=password-policy-config
```

After upgrading, republish the meter assets with `php artisan vendor:publish --tag=password-policy-assets --force` and merge any new configuration keys manually.

## Alternative installation methods

### Install from GitHub

```sh
composer config repositories.password-policy vcs https://github.com/G1FEF/laravel-password-policy.git
composer require 'g1fef/laravel-password-policy:^1.0'
php artisan vendor:publish --tag=password-policy-assets
php artisan vendor:publish --tag=password-policy-config
```

### Install from the ZIP

Extract the package to `packages/laravel-password-policy` under the application root. Run these commands from that root.

```sh
composer config repositories.password-policy path packages/laravel-password-policy
composer require 'g1fef/laravel-password-policy:@dev'
php artisan vendor:publish --tag=password-policy-assets
php artisan vendor:publish --tag=password-policy-config
```

Keep the extracted package directory in your deployment when using the ZIP.

## Configure

To check passwords on your own network, follow the [LANHIBP installation instructions](https://github.com/G1FEF/LANHIBP) to set up a local server. If you leave `LANHIBP_SERVER` unset, the package queries public HIBP directly.

Set a trusted LANHIBP origin in the application's .env. Use the hostname on its certificate. The optional CA file must be readable by PHP.

```dotenv
LANHIBP_SERVER=https://hibp.lan.example:8443
# LANHIBP_CA=/etc/ssl/private-lan-ca.pem
PASSWORD_BREACH_CHECK=true
```

Run `php artisan config:cache` on deployments that cache configuration. A bare host with optional port uses HTTPS. A URL ending in /v1/check is also accepted. Keep this setting under operator control.

Edit `config/password-policy.php` to add or adjust profiles. Each needs integer min, max and score values. Scores run from 0 to 4. Keep maximum lengths bounded because scoring is computationally expensive.

| Profile | Characters | Minimum score |
| --- | --- | --- |
| default | 15–128 | 3 |
| staff | 16–128 | 4 |

## Validate a new password

Use the rules at registration, password change and reset. Choose the profile on the server. Use the target account's details when resetting passwords.

```php
use G1FEF\\PasswordPolicy\\PasswordPolicy;

$validated = $request->validate([
    'password' => PasswordPolicy::rules('default', [
        $request->input('name'),
        $request->input('email'),
    ]),
]);
```

For staff use `PasswordPolicy::rules('staff', [$user->name, $user->email])`. The application name is included automatically. Rules require a string and a matching password_confirmation before scoring. All local failures stop processing before any remote check. Do not chain Laravel's uncompromised() rule as it would make a separate public request.

Keep normal login verification, rate limiting, MFA and password storage in the application. Use a password hasher that supports the full allowed byte length, such as Argon2id. Account for bcrypt's 72-byte limit in existing applications. Never store the lookup digest as a password verifier.

## Blade

```blade
<label for="password">New password</label>
<input id="password" name="password" type="password" autocomplete="new-password"
       aria-describedby="strength" required>
<x-password-policy::meter id="strength" for="password" profile="default" />
@error('password') <p role="alert">{{ $message }}</p> @enderror
<label for="confirmation">Confirm password</label>
<input id="confirmation" name="password_confirmation" type="password"
       autocomplete="new-password" required>
```

Match the profile to the server rule. Use distinct input IDs for multiple meters. The scripts load once per page. Serve assets from your own trusted origin. The advisory meter reads the password in the browser and makes no lookups while typing. PHP makes the final decision and can score differently due to account context and implementation differences. Validation still works without JavaScript.

## Breach lookup and privacy

1. [LANHIBP](https://github.com/G1FEF/LANHIBP/blob/main/ribbon/API.md) receives a sensitive 40-character SHA-1 digest over verified HTTPS as text/plain via POST /v1/check. HTTP 200 with a boolean possibly_pwned is final. True rejects even a probable match. False accepts the breach check. Neither result triggers a public call.
2. An unset or invalid server, connection error, TLS failure, redirect, non-200 response or invalid reply triggers [Pwned Passwords](https://haveibeenpwned.com/API/v3#SearchingPwnedPasswordsByRange). Only the first five hex characters go in the public request. Padding is requested and zero-count rows are ignored. A positive matching count rejects the password.
3. If both services are unavailable, the local rules decide. Internally BreachChecker returns null for an unavailable lookup. There is no outage validation error. The defaults allow one second to connect and three seconds total per service, with no redirects or retries. Two timeouts may take about six seconds.

Set PASSWORD_BREACH_CHECK=false to disable both services. Do not log passwords, validation payloads or LAN request bodies in APM, Telescope, proxies or debug middleware. Monitor the LAN service independently. An outage allows passwords absent from local strength checks to pass without breach verification.

## Tests

Run from the package directory. PHPUnit uses Orchestra Testbench and simulated Guzzle transports. No real password services are contacted.

```sh
composer install
METER_FIXTURE="$PWD/meter-test.html" composer test
npm install --no-save --package-lock=false jsdom@26 playwright
node tests/dom.cjs meter-test.html
npx playwright install chromium webkit
node tests/meter.cjs meter-test.html
```

The optional Node tests use the rendered Blade fixture. Set CHROME_CHANNEL=chrome to use installed Google Chrome. Node dependencies are for development only.

## Licensing

MIT. Bundled zxcvbn retains its own MIT notice in public/zxcvbn.LICENSE.txt.
