<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/config/bootstrap.php';

use App\Support\Database;

$pdo = Database::connection();

try {
    $pdo->beginTransaction();

    // Test 1: INSERT must succeed.
    $pdo->exec("
        INSERT INTO audit_logs (action_code)
        VALUES ('SECURITY_PERMISSION_TEST')
    ");

    $auditId = (int) $pdo->lastInsertId();

    echo "INSERT: PASS\n";

    // Test 2: UPDATE must be denied.
    try {
        $statement = $pdo->prepare("
            UPDATE audit_logs
            SET action_code = 'MODIFIED'
            WHERE audit_id = ?
        ");

        $statement->execute([$auditId]);

        throw new RuntimeException(
            'UPDATE unexpectedly succeeded.'
        );

    } catch (PDOException $exception) {
        if ($exception->getCode() !== '42000') {
            throw $exception;
        }

        echo "UPDATE: PASS (permission denied)\n";
    }

    // Test 3: DELETE must be denied.
    try {
        $statement = $pdo->prepare("
            DELETE FROM audit_logs
            WHERE audit_id = ?
        ");

        $statement->execute([$auditId]);

        throw new RuntimeException(
            'DELETE unexpectedly succeeded.'
        );

    } catch (PDOException $exception) {
        if ($exception->getCode() !== '42000') {
            throw $exception;
        }

        echo "DELETE: PASS (permission denied)\n";
    }

    $pdo->rollBack();

    echo "ROLLBACK: PASS\n";
    echo "AUDIT PERMISSION TEST COMPLETED\n";

} catch (Throwable $exception) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    fwrite(STDERR, "TEST FAILED: " . $exception->getMessage() . "\n");

    exit(1);
}
