<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2)
    . '/config/bootstrap.php';

use App\Support\Database;

try {
    $pdo = Database::connection();

    $statement = $pdo->query(
        "SELECT
            DATABASE() AS database_name,
            VERSION() AS mysql_version,
            @@character_set_connection AS connection_charset,
            CURRENT_USER() AS database_account"
    );

    $result = $statement->fetch();

    if ($result['database_name'] !== 'sales_intelligence_db') {
        throw new RuntimeException(
            'Connected to an unexpected database.'
        );
    }

    if ($result['database_account'] !== 'sis_app@127.0.0.1') {
        throw new RuntimeException(
            'Application is not using the expected database account.'
        );
    }

    echo "DATABASE CONNECTION SUCCESSFUL\n";
    echo "Database: " . $result['database_name'] . "\n";
    echo "MySQL version: " . $result['mysql_version'] . "\n";
    echo "Connection charset: " . $result['connection_charset'] . "\n";
    echo "Database account: " . $result['database_account'] . "\n";

} catch (Throwable $exception) {

    fwrite(
        STDERR,
        "DATABASE CONNECTION FAILED\n"
        . $exception->getMessage()
        . "\n"
    );

    exit(1);
}