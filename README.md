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

Laravel discovers the provider automatically. With the standard Laravel Composer scripts enabled, the meter assets are published on installation and refreshed on updates. To customise the profiles beyond the built-in environment variables, optionally publish the configuration once.

```sh
php artisan vendor:publish --tag=password-policy-config
```

### Asset updates and browser caching

Laravel's `post-update-cmd` publishes the `laravel-assets` group. For deployments using `composer install` with a lock file, successful `php artisan package:discover` runs also restore missing or outdated assets. Keep `public/vendor/password-policy` writable during deployment. Local edits to the bundled scripts will be overwritten. Your published `config/password-policy.php` is left alone.

The Blade component adds a content hash to each script URL, for example `meter.js?v=…`. When a script changes, the next page load fetches the updated file automatically. If you use a CDN, include the query string in its cache key. Refresh any cached HTML or overridden meter view that still contains the old URLs.

If you disable Composer scripts or omit both Laravel hooks, run this command as part of deployment after installing dependencies and discovering the provider.

```sh
php artisan vendor:publish --tag=password-policy-assets --force
```

## Alternative installation methods

### Install from GitHub

```sh
composer config repositories.password-policy vcs https://github.com/G1FEF/laravel-password-policy.git
composer require 'g1fef/laravel-password-policy:^1.0'
```

### Install from the ZIP

Extract the package to `packages/laravel-password-policy` under the application root. Run these commands from that root.

```sh
composer config repositories.password-policy path packages/laravel-password-policy
composer require 'g1fef/laravel-password-policy:@dev'
```

Keep the extracted package directory in your deployment when using the ZIP.

## Configure

### Password profiles

From v1.1.0, set any of these six variables in your application's `.env`. Omitted settings keep the defaults shown below. The server-side validator and the Blade meter use the same values when given the same profile.

```dotenv
PASSWORD_MIN_LENGTH=15
PASSWORD_MAX_LENGTH=128
PASSWORD_MIN_SCORE=3

STAFF_PASSWORD_MIN_LENGTH=16
STAFF_PASSWORD_MAX_LENGTH=128
STAFF_PASSWORD_MIN_SCORE=4
```

Lengths must be positive integers with the maximum at least as large as the minimum. Keep the maximum bounded because scoring long inputs is expensive. The minimum zxcvbn score is an integer from 0 to 4. A score of 0 removes the strength threshold while leaving length and breach checks in place.

For example, set only `STAFF_PASSWORD_MIN_LENGTH=20` to require at least 20 characters for staff while keeping the default profile unchanged. You can define additional profiles in `config/password-policy.php`.

Run `php artisan config:cache` after changing settings on deployments that cache configuration.

### Upgrading from v1.0.0

Run `composer require g1fef/laravel-password-policy:^1.1`. If you previously published `config/password-policy.php`, its existing profiles take precedence. Merge the integer helper and the two profile definitions from `vendor/g1fef/laravel-password-policy/config/password-policy.php` into your application's copy, preserving any custom defaults, extra profiles and breach settings. Rebuild the configuration cache after merging. Applications without a published config pick up the new settings automatically.

### Breach checks

To check passwords on your own network, follow the [LANHIBP installation instructions](https://github.com/G1FEF/LANHIBP) to set up a local server. If you leave `LANHIBP_SERVER` unset, the package queries public HIBP directly.

Set a trusted LANHIBP origin in the application's .env. Use the hostname on its certificate. The optional CA file must be readable by PHP.

```dotenv
LANHIBP_SERVER=https://hibp.lan.example:8443
# LANHIBP_CA=/etc/ssl/private-lan-ca.pem
PASSWORD_BREACH_CHECK=true
```

Run `php artisan config:cache` on deployments that cache configuration. A bare host with optional port uses HTTPS. A URL ending in /v1/check is also accepted. Keep this setting under operator control.

## Validate a new password

Use the rules at registration, password change and reset. Choose the profile on the server. Use the target account's details when resetting passwords.

```php
use G1FEF\PasswordPolicy\PasswordPolicy;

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

The meter updates while you type, without requiring a click or a change of focus. It also checks for silent autofill and clearing while the page is visible. If an application script replaces a password, dispatch an `input` event on the field so even same-length replacements are detected.

Match the profile to the server rule. Use distinct input IDs for multiple meters. The scripts load once per page. Serve assets from your own trusted origin. The advisory meter reads the password in the browser and makes no lookups while typing. PHP makes the final decision and can score differently due to account context and implementation differences. Validation still works without JavaScript.

## Breach lookup and privacy

1. [LANHIBP](https://github.com/G1FEF/LANHIBP/blob/main/ribbon/API.md) receives a sensitive 40-character SHA-1 digest over verified HTTPS as text/plain via POST /v1/check. HTTP 200 with a boolean possibly_pwned is final. True rejects even a probable match. False accepts the breach check. Neither result triggers a public call.
2. An unset or invalid server, connection error, TLS failure, redirect, non-200 response or invalid reply triggers [Pwned Passwords](https://haveibeenpwned.com/API/v3#SearchingPwnedPasswordsByRange). Only the first five hex characters go in the public request. Padding is requested and zero-count rows are ignored. A positive matching count rejects the password.
3. If both services are unavailable, the local rules decide. Internally BreachChecker returns null for an unavailable lookup. There is no outage validation error. The defaults allow one second to connect and three seconds total per service, with no redirects or retries. Two timeouts may take about six seconds.

Set PASSWORD_BREACH_CHECK=false to disable both services. Do not log passwords, validation payloads or LAN request bodies in APM, Telescope, proxies or debug middleware. Monitor the LAN service independently. An outage allows passwords absent from local strength checks to pass without breach verification.

### Check service availability

Call `availability()` from a trusted admin tool or monitoring job. It checks both lookup APIs on demand, even when automatic breach checks are disabled or the LAN lookup succeeds. It never takes a user password.

```php
use G1FEF\PasswordPolicy\BreachChecker;

$status = app(BreachChecker::class)->availability();

foreach ($status as $service => $check) {
    if (! $check['available']) {
        logger()->warning("{$service} unavailable", $check);
    }
}
```

For a one-off check from the application directory, use this command.

```sh
php artisan tinker --execute='dump(app(\G1FEF\PasswordPolicy\BreachChecker::class)->availability());'
```

This example shows a LAN server still syncing.

```json
{
    "lanhibp": {"available": false, "reason": "LANHIBP initial synchronisation is incomplete.", "http_status": 503},
    "public_hibp": {"available": true, "reason": null, "http_status": 200}
}
```

Each API must detect the [documented LANHIBP test value](https://github.com/G1FEF/LANHIBP/blob/main/ribbon/API.md) `password`. The LAN server receives its fixed digest and public HIBP receives only `5BAA6`. This verifies one known range. It does not establish that every range is current. The probes run sequentially with the configured timeouts.

An unset LAN server is reported as unavailable with a configuration reason. The HTTP status is null if no response was received. An invalid response or missing known match can report HTTP 200 with `available` set to false. Transport details such as DNS, timeouts and certificate failures depend on the HTTP handler exposing a cURL error number. Reasons omit raw exceptions, request URLs and response bodies. Keep diagnostics separate from normal password validation, which continues to use LAN first and only falls back on failure.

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
