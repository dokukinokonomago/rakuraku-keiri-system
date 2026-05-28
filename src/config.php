<?php

declare(strict_types=1);

$appTimezone = $_ENV['APP_TIMEZONE'] ?? getenv('APP_TIMEZONE') ?: 'Asia/Tokyo';
date_default_timezone_set($appTimezone);

return [
    'app_name' => $_ENV['APP_NAME'] ?? getenv('APP_NAME') ?: '経理・請求ダッシュボード',
    'app_url' => $_ENV['APP_URL'] ?? getenv('APP_URL') ?: 'http://localhost:18080',
    'invoice' => [
        'default_tax_rate' => (float) ($_ENV['DEFAULT_TAX_RATE'] ?? getenv('DEFAULT_TAX_RATE') ?: 0.10),
    ],
    'db' => [
        'host' => $_ENV['DB_HOST'] ?? getenv('DB_HOST') ?: '127.0.0.1',
        'port' => (int) ($_ENV['DB_PORT'] ?? getenv('DB_PORT') ?: 3306),
        'name' => $_ENV['DB_NAME'] ?? getenv('DB_NAME') ?: 'freelance_dashboard',
        'user' => $_ENV['DB_USER'] ?? getenv('DB_USER') ?: 'root',
        'pass' => $_ENV['DB_PASS'] ?? getenv('DB_PASS') ?: '',
    ],
];
