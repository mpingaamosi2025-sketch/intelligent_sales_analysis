<?php

declare(strict_types=1);

namespace App\Services;

final class PasswordService
{
    private const OPTIONS = [
        'memory_cost' => 65536,
        'time_cost' => 3,
        'threads' => 1,
    ];

    public function hash(string $password): string
    {
        $hash = password_hash($password, PASSWORD_ARGON2ID, self::OPTIONS);
        if (!is_string($hash) || $hash === '') {
            throw new \RuntimeException('Unable to hash password.');
        }
        return $hash;
    }

    public function verify(string $password, string $hash): bool
    {
        return password_verify($password, $hash);
    }

    public function needsRehash(string $hash): bool
    {
        return password_needs_rehash($hash, PASSWORD_ARGON2ID, self::OPTIONS);
    }
}
