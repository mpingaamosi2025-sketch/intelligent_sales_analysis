<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\MembershipRepository;

final class TenantAuthorizationService
{
    public function __construct(
        private readonly MembershipRepository $memberships
    ) {
    }

    public function authorize(
        int $userId,
        int $businessId,
        string $permissionCode,
        ?string $requiredRole = null
    ): ?array {
        if (trim($permissionCode) === '') {
            return null;
        }

        $context = $this->resolveContext($userId, $businessId);
        if ($context === null
            || ($requiredRole !== null
                && ($context['role_code'] ?? '') !== $requiredRole)
            || !in_array(
                $permissionCode,
                $context['effective_permissions'],
                true
            )) {
            return null;
        }

        return $context;
    }

    public function resolveContext(int $userId, int $businessId): ?array
    {
        if ($userId <= 0
            || $businessId <= 0
            || !$this->memberships->activeUserExists($userId)) {
            return null;
        }

        $membership = $this->memberships->findActiveForUserAndBusiness(
            $userId,
            $businessId
        );
        if ($membership === null) {
            return null;
        }

        $ownerMembershipId = $this->memberships->currentOwnerMembershipId(
            $businessId
        );
        if ($ownerMembershipId === null
            || (($membership['role_code'] ?? '') === 'OWNER'
                && $ownerMembershipId !== (int) $membership['membership_id'])) {
            return null;
        }

        $membership['effective_permissions'] =
            $this->memberships->effectivePermissions(
                (int) $membership['membership_id'],
                (int) $membership['role_id']
            );

        return $membership;
    }

    public function authorizeCurrentOwner(
        int $userId,
        int $businessId
    ): ?array {
        $membership = $this->authorize(
            $userId,
            $businessId,
            'BUSINESS_UPDATE',
            'OWNER'
        );
        return $membership;
    }

    public function activeBusinesses(int $userId): array
    {
        if (!$this->memberships->activeUserExists($userId)) {
            return [];
        }

        $businesses = $this->memberships->findActiveBusinessesForUser($userId);
        return array_values(array_filter(
            $businesses,
            function (array $business): bool {
                $ownerMembershipId =
                    $this->memberships->currentOwnerMembershipId(
                        (int) $business['business_id']
                    );

                return $ownerMembershipId !== null
                    && (($business['role_code'] ?? '') !== 'OWNER'
                        || $ownerMembershipId
                            === (int) $business['membership_id']);
            }
        ));
    }
}
