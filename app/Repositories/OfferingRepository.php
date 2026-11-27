<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Support\Database;
use PDO;

final class OfferingRepository
{
    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Database::connection();
    }

    private PDO $pdo;

    public function list(int $businessId, string $search = ''): array
    {
        $sql = 'SELECT * FROM offerings
                WHERE business_id = :business_id';
        $parameters = ['business_id' => $businessId];

        if (trim($search) !== '') {
            $sql .= ' AND (offering_name LIKE :search'
                . ' OR description LIKE :search)';
            $parameters['search'] = '%' . trim($search) . '%';
        }
        $sql .= ' ORDER BY offering_name ASC, offering_id ASC';

        $statement = $this->pdo->prepare($sql);
        $statement->execute($parameters);

        return $statement->fetchAll();
    }

    public function find(int $businessId, int $offeringId): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT * FROM offerings
             WHERE business_id = :business_id
               AND offering_id = :offering_id
             LIMIT 1'
        );
        $statement->execute([
            'business_id' => $businessId,
            'offering_id' => $offeringId,
        ]);
        $offering = $statement->fetch();

        return is_array($offering) ? $offering : null;
    }

    public function create(int $businessId, array $values): int
    {
        $hasSku = $this->columnExists('offerings', 'sku');
        $columns = [
            'business_id',
            'category_id',
            'offering_type',
            'offering_name',
            'description',
            'default_unit_price',
            'unit_cost',
            'offering_status',
        ];
        $parameters = [
            'business_id' => $businessId,
            'category_id' => $values['category_id'],
            'offering_type' => $values['offering_type'],
            'offering_name' => $values['offering_name'],
            'description' => $values['description'],
            'default_unit_price' => $values['default_unit_price'],
            'unit_cost' => $values['unit_cost'],
            'offering_status' => 'ACTIVE',
        ];
        $placeholders = [
            ':business_id',
            ':category_id',
            ':offering_type',
            ':offering_name',
            ':description',
            ':default_unit_price',
            ':unit_cost',
            ':offering_status',
        ];

        if ($hasSku) {
            array_splice($columns, 4, 0, 'sku');
            array_splice($placeholders, 4, 0, ':sku');
            $parameters['sku'] = $values['sku'];
        }

        $statement = $this->pdo->prepare(
            'INSERT INTO offerings (' . implode(', ', $columns) . ')
             VALUES (' . implode(', ', $placeholders) . ')'
        );
        $statement->execute($parameters);

        return (int) $this->pdo->lastInsertId();
    }

    public function update(int $businessId, int $offeringId, array $values): bool
    {
        $set = [
            'category_id = :category_id',
            'offering_type = :offering_type',
            'offering_name = :offering_name',
            'description = :description',
            'default_unit_price = :default_unit_price',
            'unit_cost = :unit_cost',
            'offering_status = :offering_status',
        ];
        $parameters = [
            'business_id' => $businessId,
            'offering_id' => $offeringId,
            'category_id' => $values['category_id'],
            'offering_type' => $values['offering_type'],
            'offering_name' => $values['offering_name'],
            'description' => $values['description'],
            'default_unit_price' => $values['default_unit_price'],
            'unit_cost' => $values['unit_cost'],
            'offering_status' => $values['offering_status'],
        ];

        if ($this->columnExists('offerings', 'sku')) {
            $set[] = 'sku = :sku';
            $parameters['sku'] = $values['sku'];
        }

        $statement = $this->pdo->prepare(
            'UPDATE offerings SET ' . implode(', ', $set)
            . ' WHERE business_id = :business_id'
            . ' AND offering_id = :offering_id'
        );
        $statement->execute($parameters);

        return $statement->rowCount() >= 0;
    }

    private function columnExists(string $table, string $column): bool
    {
        $statement = $this->pdo->prepare(
            'SELECT 1 FROM information_schema.COLUMNS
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
