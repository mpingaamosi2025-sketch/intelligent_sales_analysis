<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Support\Database;
use PDO;

class MembershipRepository
{
    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Database::connection();
    }

    private PDO $pdo;

    public function findActiveForUserAndBusiness(int $userId, int $businessId): ?array
    {
        $sql = 'SELECT bm.membership_id, bm.user_id, bm.business_id,
                       bm.role_id, r.role_code, bm.membership_status,
                       b.business_name
                FROM business_memberships bm
                INNER JOIN businesses b ON b.business_id = bm.business_id
                INNER JOIN roles r ON r.role_id = bm.role_id
                WHERE bm.user_id = :user_id
                  AND bm.business_id = :business_id
                  AND bm.membership_status = :membership_status';
        $parameters = [
            'user_id' => $userId,
            'business_id' => $businessId,
            'membership_status' => 'ACTIVE',
        ];

        if ($this->businessStatusColumnExists()) {
            $sql .= ' AND b.business_status = :business_status';
            $parameters['business_status'] = 'ACTIVE';
        }
        $sql .= ' LIMIT 1';

        $statement = $this->pdo->prepare($sql);
        $statement->execute($parameters);
        $membership = $statement->fetch();

        return is_array($membership) ? $membership : null;
    }

    public function findActiveBusinessesForUser(int $userId): array
    {
        $sql = 'SELECT bm.membership_id, bm.business_id, b.business_name,
                       r.role_code
                FROM business_memberships bm
                INNER JOIN businesses b ON b.business_id = bm.business_id
                INNER JOIN roles r ON r.role_id = bm.role_id
                WHERE bm.user_id = :user_id
                  AND bm.membership_status = :membership_status';
        $parameters = [
            'user_id' => $userId,
            'membership_status' => 'ACTIVE',
        ];

        if ($this->businessStatusColumnExists()) {
            $sql .= ' AND b.business_status = :business_status';
            $parameters['business_status'] = 'ACTIVE';
        }
        $sql .= ' ORDER BY b.business_name ASC, bm.membership_id ASC';

        $statement = $this->pdo->prepare($sql);
        $statement->execute($parameters);

        return $statement->fetchAll();
    }

    public function hasRolePermission(int $roleId, string $permissionCode): bool
    {
        $statement = $this->pdo->prepare(
            'SELECT 1
             FROM role_permissions rp
             INNER JOIN permissions p ON p.permission_id = rp.permission_id
             WHERE rp.role_id = :role_id
               AND p.permission_code = :permission_code
             LIMIT 1'
        );
        $statement->execute([
            'role_id' => $roleId,
            'permission_code' => $permissionCode,
        ]);

        return $statement->fetchColumn() !== false;
    }

    public function membershipPermissionEffect(
        int $membershipId,
        string $permissionCode
    ): ?string {
        $statement = $this->pdo->prepare(
            'SELECT mp.permission_effect
             FROM membership_permissions mp
             INNER JOIN permissions p ON p.permission_id = mp.permission_id
             WHERE mp.membership_id = :membership_id
               AND p.permission_code = :permission_code
             LIMIT 1'
        );
        $statement->execute([
            'membership_id' => $membershipId,
            'permission_code' => $permissionCode,
        ]);
        $effect = $statement->fetchColumn();

        return is_string($effect) ? $effect : null;
    }

    public function activeUserExists(int $userId): bool
    {
        $statement = $this->pdo->prepare(
            'SELECT 1 FROM users
             WHERE user_id = :user_id
               AND account_status = :account_status
             LIMIT 1'
        );
        $statement->execute([
            'user_id' => $userId,
            'account_status' => 'ACTIVE',
        ]);

        return $statement->fetchColumn() !== false;
    }

    public function lockActiveUser(int $userId): bool
    {
        $statement = $this->pdo->prepare(
            'SELECT user_id FROM users
             WHERE user_id = :user_id
               AND account_status = :account_status
             FOR UPDATE'
        );
        $statement->execute([
            'user_id' => $userId,
            'account_status' => 'ACTIVE',
        ]);

        return $statement->fetchColumn() !== false;
    }

    public function roleIdByCode(string $roleCode): ?int
    {
        $statement = $this->pdo->prepare(
            'SELECT role_id FROM roles WHERE role_code = :role_code LIMIT 1'
        );
        $statement->execute(['role_code' => $roleCode]);
        $roleId = $statement->fetchColumn();

        return $roleId === false ? null : (int) $roleId;
    }

    public function createActiveMembership(
        int $userId,
        int $businessId,
        int $roleId
    ): int {
        $statement = $this->pdo->prepare(
            'INSERT INTO business_memberships
                (user_id, business_id, role_id, membership_status)
             VALUES
                (:user_id, :business_id, :role_id, :membership_status)'
        );
        $statement->execute([
            'user_id' => $userId,
            'business_id' => $businessId,
            'role_id' => $roleId,
            'membership_status' => 'ACTIVE',
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function effectivePermissions(
        int $membershipId,
        int $roleId
    ): array {
        $statement = $this->pdo->prepare(
            'SELECT p.permission_code
             FROM role_permissions rp
             INNER JOIN permissions p ON p.permission_id = rp.permission_id
             WHERE rp.role_id = :role_id
               AND NOT EXISTS (
                    SELECT 1
                    FROM membership_permissions mp
                    WHERE mp.membership_id = :membership_id_for_deny
                      AND mp.permission_id = p.permission_id
                      AND mp.permission_effect = :deny_effect
               )
             UNION
             SELECT p.permission_code
             FROM membership_permissions mp
             INNER JOIN permissions p ON p.permission_id = mp.permission_id
             WHERE mp.membership_id = :membership_id_for_allow
               AND mp.permission_effect = :allow_effect
             ORDER BY permission_code'
        );
        $statement->execute([
            'role_id' => $roleId,
            'membership_id_for_deny' => $membershipId,
            'membership_id_for_allow' => $membershipId,
            'deny_effect' => 'DENY',
            'allow_effect' => 'ALLOW',
        ]);

        return $statement->fetchAll(PDO::FETCH_COLUMN);
    }

    public function ownershipTableExists(): bool
    {
        $statement = $this->pdo->prepare(
            'SELECT 1
             FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = :table_name
             LIMIT 1'
        );
        $statement->execute(['table_name' => 'business_ownerships']);

        return $statement->fetchColumn() !== false;
    }

    public function isCurrentOwner(int $businessId, int $membershipId): bool
    {
        return $this->currentOwnerMembershipId($businessId) === $membershipId;
    }

    public function currentOwnerMembershipId(int $businessId): ?int
    {
        if ($businessId <= 0 || !$this->ownershipTableExists()) {
            return null;
        }

        $statement = $this->pdo->prepare(
            'SELECT membership_id
             FROM business_ownerships
             WHERE business_id = :business_id
             LIMIT 1'
        );
        $statement->execute(['business_id' => $businessId]);
        $membershipId = $statement->fetchColumn();

        return $membershipId === false ? null : (int) $membershipId;
    }

    private function businessStatusColumnExists(): bool
    {
        $statement = $this->pdo->prepare(
            'SELECT 1
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = :table_name
               AND COLUMN_NAME = :column_name
             LIMIT 1'
        );
        $statement->execute([
            'table_name' => 'businesses',
            'column_name' => 'business_status',
        ]);

        return $statement->fetchColumn() !== false;
    }
}
