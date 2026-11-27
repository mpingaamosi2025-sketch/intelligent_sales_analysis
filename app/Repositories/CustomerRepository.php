<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Support\Database;
use PDO;

final class CustomerRepository
{
    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Database::connection();
    }

    private PDO $pdo;

    public function list(int $businessId, string $search = ''): array
    {
        $sql = 'SELECT * FROM customers WHERE business_id = :business_id';
        $parameters = ['business_id' => $businessId];
        if (trim($search) !== '') {
            $sql .= ' AND (customer_name LIKE :search OR phone_number LIKE :search'
                . ' OR email LIKE :search)';
            $parameters['search'] = '%' . trim($search) . '%';
        }
        $sql .= ' ORDER BY customer_name ASC, customer_id ASC';
        $statement = $this->pdo->prepare($sql);
        $statement->execute($parameters);

        return $statement->fetchAll();
    }

    public function find(int $businessId, int $customerId): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT * FROM customers
             WHERE business_id = :business_id
               AND customer_id = :customer_id
             LIMIT 1'
        );
        $statement->execute([
            'business_id' => $businessId,
            'customer_id' => $customerId,
        ]);
        $customer = $statement->fetch();

        return is_array($customer) ? $customer : null;
    }

    public function create(int $businessId, array $values): int
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO customers
             (business_id,customer_name,phone_number,email,notes,customer_status)
             VALUES
             (:business_id,:customer_name,:phone_number,:email,:notes,:customer_status)'
        );
        $statement->execute([
            'business_id' => $businessId,
            'customer_name' => $values['customer_name'],
            'phone_number' => $values['phone_number'],
            'email' => $values['email'],
            'notes' => $values['notes'],
            'customer_status' => 'ACTIVE',
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function update(
        int $businessId,
        int $customerId,
        array $values
    ): bool {
        $statement = $this->pdo->prepare(
            'UPDATE customers SET customer_name = :customer_name,
                 phone_number = :phone_number,
                 email = :email,
                 notes = :notes,
                 customer_status = :customer_status
             WHERE business_id = :business_id
               AND customer_id = :customer_id'
        );
        $statement->execute([
            'business_id' => $businessId,
            'customer_id' => $customerId,
            'customer_name' => $values['customer_name'],
            'phone_number' => $values['phone_number'],
            'email' => $values['email'],
            'notes' => $values['notes'],
            'customer_status' => $values['customer_status'],
        ]);

        return $statement->rowCount() >= 0;
    }
}
