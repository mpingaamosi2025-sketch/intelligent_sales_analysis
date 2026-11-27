<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\Http\HttpException;
use App\Support\Security\SessionManager;

final class ApplicationContextService
{
    public function __construct(
        private readonly SessionManager $sessions,
        private readonly TenantAuthorizationService $authorization
    ) {
    }

    public function activeBusinesses(): array
    {
        $auth = $this->sessions->authenticatedUser();
        if ($auth === null) {
            return [];
        }

        return $this->authorization->activeBusinesses(
            (int) $auth['user_id']
        );
    }

    public function currentBusiness(): ?array
    {
        $auth = $this->sessions->authenticatedUser();
        $businessId = $this->sessions->selectedBusinessId();
        if ($auth === null || $businessId === null) {
            return null;
        }

        $context = $this->authorization->resolveContext(
            (int) $auth['user_id'],
            $businessId
        );
        if ($context === null) {
            throw new HttpException(403, 'Permission denied.');
        }

        return $this->formatContext((int) $auth['user_id'], $context);
    }

    public function requireCurrentBusiness(string $permissionCode): array
    {
        $auth = $this->sessions->authenticatedUser();
        $businessId = $this->sessions->selectedBusinessId();
        if ($auth === null || $businessId === null) {
            throw new HttpException(403, 'Select an authorized business first.');
        }

        $context = $this->authorization->authorize(
            (int) $auth['user_id'],
            $businessId,
            $permissionCode
        );
        if ($context === null) {
            throw new HttpException(403, 'Permission denied.');
        }

        return $this->formatContext((int) $auth['user_id'], $context);
    }

    public function selectBusiness(int $businessId): array
    {
        $auth = $this->sessions->authenticatedUser();
        if ($auth === null || $businessId <= 0) {
            throw new HttpException(403, 'Permission denied.');
        }

        $context = $this->authorization->resolveContext(
            (int) $auth['user_id'],
            $businessId
        );
        if ($context === null) {
            throw new HttpException(403, 'Permission denied.');
        }

        $this->sessions->selectBusiness($businessId);

        return $this->formatContext((int) $auth['user_id'], $context);
    }

    private function formatContext(int $userId, array $membership): array
    {
        return [
            'user_id' => $userId,
            'business_id' => (int) $membership['business_id'],
            'business_name' => (string) $membership['business_name'],
            'membership_id' => (int) $membership['membership_id'],
            'role_id' => (int) $membership['role_id'],
            'role_code' => (string) $membership['role_code'],
            'effective_permissions' => $membership['effective_permissions'],
        ];
    }
}
