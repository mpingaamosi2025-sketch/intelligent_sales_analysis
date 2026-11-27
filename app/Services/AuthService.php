<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\UserRepository;
use App\Support\Security\SessionManager;
use PDOException;

final class AuthService
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly PasswordService $passwords,
        private readonly SessionManager $sessions
    ) {
    }

    public function register(string $fullName, string $email, string $password): array
    {
        $email = mb_strtolower(trim($email), 'UTF-8');

        if ($this->users->identifierExists($email)) {
            return [false, 'An account with this email already exists.'];
        }

        $passwordHash = $this->passwords->hash($password);

        try {
            $userId = $this->users->create(trim($fullName), $email, $passwordHash);
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000') {
                return [false, 'An account with this email already exists.'];
            }
            throw $exception;
        }

        return [true, [
            'user_id' => $userId,
            'full_name' => trim($fullName),
            'email' => $email,
        ]];
    }

    public function attempt(string $email, string $password): bool
    {
        $email = mb_strtolower(trim($email), 'UTF-8');
        $user = $this->users->findByEmail($email);

        if ($user === null
            || ($user['account_status'] ?? '') !== 'ACTIVE'
            || !$this->passwords->verify($password, (string) $user['password_hash'])) {
            return false;
        }

        if ($this->passwords->needsRehash((string) $user['password_hash'])) {
            $this->users->updatePasswordHash(
                (int) $user['user_id'],
                $this->passwords->hash($password)
            );
        }

        $this->sessions->regenerate(true);
        $this->sessions->setAuthenticatedUser([
            'user_id' => (int) $user['user_id'],
            'full_name' => (string) $user['full_name'],
            'email' => (string) $user['email'],
        ]);

        return true;
    }

    public function logout(): void
    {
        $this->sessions->clearSelectedBusiness();
        $this->sessions->clear();
    }

    public function user(): ?array
    {
        $auth = $this->sessions->authenticatedUser();
        if ($auth === null) {
            return null;
        }

        $user = $this->users->findById((int) $auth['user_id']);
        if ($user === null || ($user['account_status'] ?? '') !== 'ACTIVE') {
            $this->sessions->clear();
            return null;
        }

        return $user;
    }

    public function isAuthenticated(): bool
    {
        return $this->user() !== null;
    }
}
