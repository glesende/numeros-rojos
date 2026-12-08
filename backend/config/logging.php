<?php

use App\Logging\RedactingLineFormatter;
use Monolog\Handler\StreamHandler;
use Monolog\Processor\PsrLogMessageProcessor;

// Solo se redefinen los canales que escriben logs de la app (el resto sale del framework),
// para que todos enmascaren secretos. Producción usa `stderr`; en local, `stack` → `single`.
return [
    'channels' => [
        'single' => [
            'driver' => 'single',
            'path' => storage_path('logs/laravel.log'),
            'level' => env('LOG_LEVEL', 'debug'),
            'replace_placeholders' => true,
            'formatter' => RedactingLineFormatter::class,
        ],

        'daily' => [
            'driver' => 'daily',
            'path' => storage_path('logs/laravel.log'),
            'level' => env('LOG_LEVEL', 'debug'),
            'max_files' => env('LOG_DAILY_DAYS', 14),
            'replace_placeholders' => true,
            'formatter' => RedactingLineFormatter::class,
        ],

        'stderr' => [
            'driver' => 'monolog',
            'level' => env('LOG_LEVEL', 'debug'),
            'handler' => StreamHandler::class,
            'handler_with' => [
                'stream' => 'php://stderr',
            ],
            'formatter' => RedactingLineFormatter::class,
            'processors' => [PsrLogMessageProcessor::class],
        ],
    ],
];
