<?php

namespace G1FEF\PasswordPolicy;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use InvalidArgumentException;
use ZxcvbnPhp\Zxcvbn;

final class PasswordPolicy implements ValidationRule
{
    private function __construct(private int $score, private array $inputs) {}

    public static function profile(string $name): array
    {
        $profile = config('password-policy.profiles')[$name] ?? [];
        $min = $profile['min'] ?? null;
        $max = $profile['max'] ?? null;
        $score = $profile['score'] ?? null;
        if (! is_int($min) || ! is_int($max) || $min < 1 || $max < $min
            || ! is_int($score) || $score < 0 || $score > 4) {
            throw new InvalidArgumentException("Invalid password profile [$name].");
        }

        return $profile;
    }

    public static function rules(string $profile = 'default', array $inputs = []): array
    {
        $policy = self::profile($profile);

        return [
            'bail', 'required', 'string', 'confirmed',
            'min:'.$policy['min'], 'max:'.$policy['max'],
            new self($policy['score'], $inputs),
        ];
    }

    public function validate(string $attribute, #[\SensitiveParameter] mixed $value, Closure $fail): void
    {
        $inputs = array_filter([...$this->inputs, config('app.name')],
            fn ($v) => is_string($v) && $v !== '' && strlen($v) <= 1024);

        if ((new Zxcvbn)->passwordStrength($value, array_values($inputs))['score'] < $this->score) {
            $fail('This password is too predictable. Try several unrelated words or a password manager.');

            return;
        }

        if (config('password-policy.breaches.enabled', true)
            && app(BreachChecker::class)->compromised($value) === true) {
            $fail('This password appears in breach data. Choose a different password.');
        }
    }
}
