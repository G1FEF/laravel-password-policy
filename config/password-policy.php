<?php

// A loose integer cast could silently turn a malformed score into zero.
$integer = static function (string $key, int $default): int {
    $value = env($key, $default);
    $number = filter_var($value, FILTER_VALIDATE_INT);
    if (is_bool($value) || $number === false) {
        throw new InvalidArgumentException("{$key} must be an integer.");
    }

    return $number;
};

return [
    'profiles' => [
        'default' => [
            'min' => $integer('PASSWORD_MIN_LENGTH', 15),
            'max' => $integer('PASSWORD_MAX_LENGTH', 128),
            'score' => $integer('PASSWORD_MIN_SCORE', 3),
        ],
        'staff' => [
            'min' => $integer('STAFF_PASSWORD_MIN_LENGTH', 16),
            'max' => $integer('STAFF_PASSWORD_MAX_LENGTH', 128),
            'score' => $integer('STAFF_PASSWORD_MIN_SCORE', 4),
        ],
    ],
    'breaches' => [
        'enabled' => env('PASSWORD_BREACH_CHECK', true),
        'server' => env('LANHIBP_SERVER'),
        'ca' => env('LANHIBP_CA'),
        'connect_timeout' => 1,
        'timeout' => 3,
    ],
];
