<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/config/bootstrap.php';
require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

use App\Repositories\MembershipRepository;
use App\Services\TenantAuthorizationService;
use App\Support\Database;

$passed = 0;
$failed = 0;
$assert = static function (bool $condition, string $name) use (&$passed, &$failed): void {
    if ($condition) {
        echo "PASS: {$name}\n";
        $passed++;
    } else {
        echo "FAIL: {$name}\n";
        $failed++;
    }
};

$pdo = Database::connection();
$pdo->beginTransaction();

try {
    $token = bin2hex(random_bytes(6));
    $pdo->exec(
        "INSERT INTO users (full_name,email,password_hash,account_status)
         VALUES ('Tenant Test','tenant-test-{$token}@example.test','test-hash','ACTIVE')"
    );
    $userId = (int) $pdo->lastInsertId();

    $pdo->exec(
        "INSERT INTO businesses (business_name,business_type,currency_code,timezone)
         VALUES ('Tenant Test','MIXED','TZS','Africa/Dar_es_Salaam')"
    );
    $businessId = (int) $pdo->lastInsertId();

    $roleId = (int) $pdo->query(
        "SELECT role_id FROM roles WHERE role_code='MANAGER'"
    )->fetchColumn();
    $pdo->prepare(
        'INSERT INTO business_memberships
         (user_id,business_id,role_id,membership_status)
         VALUES (:user_id,:business_id,:role_id,:membership_status)'
    )->execute([
        'user_id' => $userId,
        'business_id' => $businessId,
        'role_id' => $roleId,
        'membership_status' => 'ACTIVE',
    ]);
    $membershipId = (int) $pdo->lastInsertId();

    $service = new TenantAuthorizationService(
        new MembershipRepository($pdo)
    );

    $authorized = $service->authorize(
        $userId,
        $businessId,
        'SALES_CREATE'
    );
    $assert(is_array($authorized), 'Manager receives role-level permission on live baseline');

    $denied = $service->authorize(
        $userId,
        $businessId,
        'BUSINESS_UPDATE'
    );
    $assert($denied === null, 'Missing business readiness denies access');

    $denyPermissionId = (int) $pdo->query(
        "SELECT permission_id FROM permissions WHERE permission_code='SALES_CREATE'"
    )->fetchColumn();
    $statement = $pdo->prepare(
        'INSERT INTO membership_permissions
         (membership_id,permission_id,permission_effect)
         VALUES (:membership_id,:permission_id,:permission_effect)'
    );
    $statement->execute([
        'membership_id' => $membershipId,
        'permission_id' => $denyPermissionId,
        'permission_effect' => 'DENY',
    ]);

    $assert(
        $service->authorize($userId, $businessId, 'SALES_CREATE') === null,
        'Explicit membership DENY overrides role ALLOW'
    );

    $assert(
        $service->authorize($userId, $businessId + 999999, 'SALES_CREATE') === null,
        'Cross-business or missing business ID is denied'
    );

    $pdo->prepare(
        'UPDATE users SET account_status=:status WHERE user_id=:user_id'
    )->execute([
        'status' => 'DISABLED',
        'user_id' => $userId,
    ]);
    $assert(
        $service->authorize($userId, $businessId, 'SALES_CREATE') === null,
        'Inactive user is denied'
    );

    $pdo->rollBack();
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    echo "FAIL: Tenant authorization isolated test: " . $exception->getMessage() . "\n";
    $failed++;
}

echo "\nRESULT: {$passed} passed, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);
