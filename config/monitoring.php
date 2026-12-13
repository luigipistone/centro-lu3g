<?php

$interval = filter_var(env('MONITORING_CAPTURE_INTERVAL_MINUTES', 5), FILTER_VALIDATE_INT);

return [
    'dotta' => ['connection_id' => env('MONITORING_DOTTA_CONNECTION_ID')],
    'ai' => ['allow_no_expiration' => env('MONITORING_AI_ALLOW_NO_EXPIRATION', false) === true],
    'capture' => [
        'enabled' => env('MONITORING_CAPTURE_ENABLED', false),
        // Divisors of one hour keep cron intervals uniform across the hour boundary.
        'interval_minutes' => in_array($interval, [1, 2, 3, 4, 5, 6, 10, 12, 15, 20, 30, 60], true) ? $interval : 5,
    ],
];
