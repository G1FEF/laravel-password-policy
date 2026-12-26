<?php

return [
    'profiles' => [
        'default' => ['min' => 15, 'max' => 128, 'score' => 3],
        'staff' => ['min' => 16, 'max' => 128, 'score' => 4],
    ],
    'breaches' => [
        'enabled' => env('PASSWORD_BREACH_CHECK', true),
        'server' => env('LANHIBP_SERVER'),
        'ca' => env('LANHIBP_CA'),
        'connect_timeout' => 1,
        'timeout' => 3,
    ],
];
