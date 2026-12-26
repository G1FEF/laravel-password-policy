<?php

namespace G1FEF\PasswordPolicy;

final class MeterAssets
{
    private const SCRIPTS = ['zxcvbn.js', 'meter.js'];

    private const DIRECTORY = 'vendor/password-policy';

    public static function paths(): array
    {
        return [__DIR__.'/../public' => public_path(self::DIRECTORY)];
    }

    public static function urls(): array
    {
        $urls = [];
        foreach (self::SCRIPTS as $file) {
            $version = hash_file('xxh128', __DIR__.'/../public/'.$file);
            $urls[] = asset(self::DIRECTORY.'/'.$file).'?v='.$version;
        }

        return $urls;
    }

    public static function needsPublishing(): bool
    {
        foreach ([...self::SCRIPTS, 'zxcvbn.LICENSE.txt'] as $file) {
            $published = public_path(self::DIRECTORY.'/'.$file);
            if (! is_file($published)
                || hash_file('xxh128', $published) !== hash_file('xxh128', __DIR__.'/../public/'.$file)) {
                return true;
            }
        }

        return false;
    }
}
