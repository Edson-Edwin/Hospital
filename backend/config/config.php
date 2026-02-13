<?php

declare(strict_types=1);

return [
    'db' => [
        'host' => '127.0.0.1',
        'port' => '3306',
        'database' => 'hospital_admin',
        'username' => 'root',
        'password' => '',
        'charset' => 'utf8mb4',
    ],
    'jwt' => [
        'secret' => 'change-this-secret-in-production',
        'issuer' => 'hospital-admin-api',
        'expiry_seconds' => 60 * 60 * 8,
    ],
    'cors' => [
        'allowed_origins' => [
            'http://localhost:3000',
            'http://localhost:5173',
        ],
    ],
];
