<?php

declare(strict_types=1);

namespace App\Support;

use PDO;
use RuntimeException;

final class Database
{
    private static ?PDO $connection = null;

    public static function connection(): PDO
    {
        if (self::$connection !== null) {
            return self::$connection;
        }

        $config = require dirname(__DIR__, 2)
            . '/config/database.php';

        if ($config['driver'] !== 'mysql') {
            throw new RuntimeException(
                'Unsupported database driver.'
            );
        }

        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=%s',
            $config['host'],
            $config['port'],
            $config['database'],
            $config['charset']
        );

        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,

            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,

            PDO::ATTR_EMULATE_PREPARES => false,
        ];

        self::$connection = new PDO(
            $dsn,
            $config['username'],
            $config['password'],
            $options
        );
        self::$connection->exec("SET time_zone = '+00:00'");

        return self::$connection;
    }
}