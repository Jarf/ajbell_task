<?php

declare(strict_types=1);

$base = 'https://cdn.core3-dev.ajbbuild.uk/interview';

return [
    'database' => dirname(__DIR__) . '/var/funds.sqlite',
    'sources' => [
        'BYW8RV9' => "{$base}/BYW8RV9.json",
        'BYW8RX1' => "{$base}/BYW8RX1.json",
        'BYW8VG2' => "{$base}/BYW8VG2.json",
        'BN0S2V9' => "{$base}/BN0S2V9.json",
    ],
    // Seconds, per request.
    'timeout' => 10.0,
    'connect_timeout' => 5.0,
];
