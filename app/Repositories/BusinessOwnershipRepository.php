<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Support\Database;
use PDO;

class BusinessOwnershipRepository
{
    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Database::connection();
    }

    private PDO $pdo;

    public function supportsOnboarding(): bool
    {
        return $this->tableExists('business_ownerships')
            && $this->tableExists('business_ownership_history')
            && $this->hasColumn('business_ownerships', 'business_id')
            && $this->hasColumn('business_ownerships', 'membership_id')
            && $this->hasColumn(
                'business_ownerships',
                'assigned_by_membership_id'
            )
            && $this->hasColumn(
                'business_ownership_history',
                'business_id'
            )
            && $this->hasColumn(
                'business_ownership_history',
                'previous_owner_membership_id'
            )
            && $this->hasColumn(
                'business_ownership_history',
                'new_owner_membership_id'
            )
            && $this->hasColumn(
                'business_ownership_history',
                'actor_membership_id'
            )
            && $this->hasSingleColumnBusinessPrimaryKey()
            && $this->hasTenantMembershipForeignKey(
                'business_ownerships',
                'membership_id'
            )
            && $this->hasTenantMembershipForeignKey(
                'business_ownership_history',
                'new_owner_membership_id'
            )
            && $this->hasTenantMembershipForeignKey(
                'business_ownership_history',
                'previous_owner_membership_id'
            )
            && $this->hasTenantMembershipForeignKey(
                'business_ownership_history',
                'actor_membership_id'
            );
    }

    public function createInitialOwner(
        int $businessId,
        int $membershipId
    ): void {
        $statement = $this->pdo->prepare(
            'INSERT INTO business_ownerships
                (business_id, membership_id, assigned_by_membership_id)
             VALUES
                (:business_id, :membership_id, NULL)'
        );
        $statement->execute([
            'business_id' => $businessId,
            'membership_id' => $membershipId,
        ]);
    }

    public function recordInitialOwner(
        int $businessId,
        int $membershipId
    ): void {
        $statement = $this->pdo->prepare(
            'INSERT INTO business_ownership_history
                (business_id, previous_owner_membership_id,
                 new_owner_membership_id, actor_membership_id)
             VALUES
                (:business_id, NULL, :new_owner_membership_id,
                 :actor_membership_id)'
        );
        $statement->execute([
            'business_id' => $businessId,
            'new_owner_membership_id' => $membershipId,
            'actor_membership_id' => $membershipId,
        ]);
    }

    private function tableExists(string $table): bool
    {
        $statement = $this->pdo->prepare(
            'SELECT 1
             FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = :table_name
             LIMIT 1'
        );
        $statement->execute(['table_name' => $table]);

        return $statement->fetchColumn() !== false;
    }

    private function hasColumn(string $table, string $column): bool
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
            'table_name' => $table,
            'column_name' => $column,
        ]);

        return $statement->fetchColumn() !== false;
    }

    private function hasSingleColumnBusinessPrimaryKey(): bool
    {
        $statement = $this->pdo->prepare(
            "SELECT COUNT(*) AS key_columns,
                    SUM(CASE WHEN COLUMN_NAME = 'business_id'
                             AND ORDINAL_POSITION = 1 THEN 1 ELSE 0 END)
                        AS business_id_columns
             FROM information_schema.KEY_COLUMN_USAGE
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = 'business_ownerships'
               AND CONSTRAINT_NAME = 'PRIMARY'"
        );
        $statement->execute();
        $result = $statement->fetch(PDO::FETCH_ASSOC);

        return is_array($result)
            && (int) $result['key_columns'] === 1
            && (int) $result['business_id_columns'] === 1;
    }

    private function hasTenantMembershipForeignKey(
        string $table,
        string $membershipColumn
    ): bool {
        $statement = $this->pdo->prepare(
            'SELECT 1
             FROM information_schema.KEY_COLUMN_USAGE
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = :table_name
               AND REFERENCED_TABLE_NAME = :referenced_table
             GROUP BY CONSTRAINT_NAME
             HAVING COUNT(*) = 2
                AND SUM(
                    CASE WHEN COLUMN_NAME = :membership_column
                              AND REFERENCED_COLUMN_NAME = :referenced_membership
                         THEN 1 ELSE 0 END
                ) = 1
                AND SUM(
                    CASE WHEN COLUMN_NAME = :business_column
                              AND REFERENCED_COLUMN_NAME = :referenced_business
                         THEN 1 ELSE 0 END
                ) = 1
             LIMIT 1'
        );
        $statement->execute([
            'table_name' => $table,
            'referenced_table' => 'business_memberships',
            'membership_column' => $membershipColumn,
            'referenced_membership' => $membershipColumn,
            'business_column' => 'business_id',
            'referenced_business' => 'business_id',
        ]);

        return $statement->fetchColumn() !== false;
    }
}
