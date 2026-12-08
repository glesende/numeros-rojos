<?php

return [
    'default' => env('MAIL_MAILER', 'smtp'),

    'mailers' => [
        'smtp' => [
            'transport'  => 'smtp',
            'host'       => env('MAIL_HOST', 'in-v3.mailjet.com'),
            'port'       => env('MAIL_PORT', 587),
            'encryption' => env('MAIL_ENCRYPTION', 'tls'),
            'username'   => env('MAIL_USERNAME'),
            'password'   => env('MAIL_PASSWORD'),
            'timeout'    => null,
        ],

        'array' => [
            'transport' => 'array',
        ],
    ],

    // Destinatario de los avisos operativos (novedades y fallos de las sincronizaciones).
    'admin_address' => env('ADMIN_EMAIL'),

    'from' => [
        'address' => env('MAIL_FROM_ADDRESS', 'noreply@numerosrojos.ar'),
        'name'    => env('MAIL_FROM_NAME', 'Números Rojos'),
    ],
];
