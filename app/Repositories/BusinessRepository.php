<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Support\Database;
use PDO;

class BusinessRepository
{
    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Database::connection();
    }

    private PDO $pdo;

    public function find(int $businessId): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT * FROM businesses WHERE business_id = :business_id LIMIT 1'
        );
        $statement->execute(['business_id' => $businessId]);
        $business = $statement->fetch();

        return is_array($business) ? $business : null;
    }

    public function create(array $values): int
    {
        $hasStatus = $this->columnExists('businesses', 'business_status');
        $columns = [
            'business_name',
            'business_type',
            'currency_code',
            'timezone',
            'contact_information',
        ];
        $parameters = [
            'business_name' => $values['business_name'],
            'business_type' => $values['business_type'],
            'currency_code' => 'TZS',
            'timezone' => $values['timezone'],
            'contact_information' => $values['contact_information'],
        ];
        if ($this->columnExists('businesses', 'business_description')) {
            array_splice($columns, 1, 0, 'business_description');
            $parameters['business_description'] =
                $values['business_description'] ?? null;
        }
        $placeholders = [
            ':business_name',
            ':business_type',
            ':currency_code',
            ':timezone',
            ':contact_information',
        ];
        if (array_key_exists('business_description', $parameters)) {
            array_splice($placeholders, 1, 0, ':business_description');
        }

        if ($hasStatus) {
            $columns[] = 'business_status';
            $parameters['business_status'] = 'ACTIVE';
            $placeholders[] = ':business_status';
        }

        $statement = $this->pdo->prepare(
            'INSERT INTO businesses (' . implode(', ', $columns) . ')
             VALUES (' . implode(', ', $placeholders) . ')'
        );
        $statement->execute($parameters);

        return (int) $this->pdo->lastInsertId();
    }

    public function supportsBusinessOnboarding(): bool
    {
        return $this->columnExists('businesses', 'business_description')
            && $this->columnExists('businesses', 'business_status');
    }

    public function updateProfile(
        int $businessId,
        array $values
    ): bool {
        $set = [
            'business_name = :business_name',
            'business_type = :business_type',
            'timezone = :timezone',
            'contact_information = :contact_information',
        ];
        $parameters = [
            'business_id' => $businessId,
            'business_name' => $values['business_name'],
            'business_type' => $values['business_type'],
            'timezone' => $values['timezone'],
            'contact_information' => $values['contact_information'],
        ];

        if ($this->columnExists('businesses', 'business_description')) {
            $set[] = 'business_description = :business_description';
            $parameters['business_description'] =
                $values['business_description'] ?? null;
        }

        $statement = $this->pdo->prepare(
            'UPDATE businesses SET ' . implode(', ', $set)
            . ' WHERE business_id = :business_id'
        );
        $statement->execute($parameters);

        return $statement->rowCount() >= 0;
    }

    public function connection(): PDO
    {
        return $this->pdo;
    }

    private function columnExists(string $table, string $column): bool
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
}
