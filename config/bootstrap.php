<?php

declare(strict_types=1);

use Dotenv\Dotenv;

$rootPath = dirname(__DIR__);

require_once $rootPath . '/vendor/autoload.php';

$dotenv = Dotenv::createImmutable($rootPath);
$dotenv->load();

$requiredVariables = [
    'APP_NAME',
    'APP_ENV',
    'APP_DEBUG',
    'APP_URL',
    'APP_TIMEZONE',
    'DB_CONNECTION',
    'DB_HOST',
    'DB_PORT',
    'DB_DATABASE',
    'DB_USERNAME',
    'DB_PASSWORD',
    'DB_CHARSET',
];

foreach ($requiredVariables as $variable) {
    if (!array_key_exists($variable, $_ENV)) {
        throw new RuntimeException(
            "Missing required environment variable: {$variable}"
        );
    }
}

if (!in_array($_ENV['APP_ENV'], [
    'development',
    'testing',
    'production',
], true)) {
    throw new RuntimeException(
        'APP_ENV must be development, testing, or production.'
    );
}

$debug = filter_var(
    $_ENV['APP_DEBUG'],
    FILTER_VALIDATE_BOOLEAN,
    FILTER_NULL_ON_FAILURE
);

if ($debug === null) {
    throw new RuntimeException(
        'APP_DEBUG must be true or false.'
    );
}

$_ENV['APP_DEBUG'] = $debug;

if (trim($_ENV['APP_NAME']) === '') {
    throw new RuntimeException('APP_NAME cannot be empty.');
}

if (!in_array($_ENV['DB_CONNECTION'], ['mysql'], true)) {
    throw new RuntimeException(
        'Unsupported database driver.'
    );
}

if (trim($_ENV['DB_HOST']) === '') {
    throw new RuntimeException('DB_HOST cannot be empty.');
}

if (trim($_ENV['DB_DATABASE']) === '') {
    throw new RuntimeException('DB_DATABASE cannot be empty.');
}

if (trim($_ENV['DB_USERNAME']) === '') {
    throw new RuntimeException('DB_USERNAME cannot be empty.');
}

$port = filter_var(
    $_ENV['DB_PORT'],
    FILTER_VALIDATE_INT,
    [
        'options' => [
            'min_range' => 1,
            'max_range' => 65535,
        ],
    ]
);

if ($port === false) {
    throw new RuntimeException(
        'DB_PORT must be a valid port between 1 and 65535.'
    );
}

$_ENV['DB_PORT'] = (string) $port;

if ($_ENV['DB_CHARSET'] !== 'utf8mb4') {
    throw new RuntimeException(
        'Only utf8mb4 is supported.'
    );
}

if (!in_array(
    $_ENV['DB_CHARSET'],
    ['utf8mb4'],
    true
)) {
    throw new RuntimeException('Invalid database charset.');
}

$url = filter_var($_ENV['APP_URL'], FILTER_VALIDATE_URL);

if ($url === false) {
    throw new RuntimeException('APP_URL is invalid.');
}

$urlParts = parse_url($_ENV['APP_URL']);

if (!in_array($urlParts['scheme'] ?? '', ['http', 'https'], true)) {
    throw new RuntimeException(
        'APP_URL must use HTTP or HTTPS.'
    );
}

try {
    new DateTimeZone($_ENV['APP_TIMEZONE']);
} catch (Throwable $exception) {
    throw new RuntimeException(
        'APP_TIMEZONE is invalid.',
        0,
        $exception
    );
}

date_default_timezone_set($_ENV['APP_TIMEZONE']);