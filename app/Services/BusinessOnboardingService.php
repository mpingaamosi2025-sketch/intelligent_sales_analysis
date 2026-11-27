<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\BusinessOwnershipRepository;
use App\Repositories\BusinessRepository;
use App\Repositories\MembershipRepository;
use App\Validators\BusinessOnboardingValidator;
use PDO;
use RuntimeException;
use Throwable;

final class BusinessOnboardingService
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly BusinessRepository $businesses,
        private readonly MembershipRepository $memberships,
        private readonly BusinessOwnershipRepository $ownerships,
        private readonly TenantAuthorizationService $authorization
    ) {
    }

    public function createBusinessForOwner(
        int $userId,
        array $business
    ): int {
        if ($userId <= 0) {
            throw new \InvalidArgumentException('A valid user is required.');
        }

        [$errors, $business] = (new BusinessOnboardingValidator())
            ->validate($business);
        if ($errors !== []) {
            throw new \InvalidArgumentException(
                'Business details did not pass validation.'
            );
        }

        if (!$this->businesses->supportsBusinessOnboarding()
            || !$this->ownerships->supportsOnboarding()) {
            throw new BusinessOnboardingUnavailableException(
                'Business onboarding requires the approved business status, '
                . 'description, ownership, and ownership history schema.'
            );
        }

        if ($this->pdo->inTransaction()) {
            throw new RuntimeException(
                'Business onboarding must own its database transaction.'
            );
        }

        $this->pdo->beginTransaction();
        try {
            if (!$this->memberships->lockActiveUser($userId)) {
                throw new \DomainException(
                    'An active authenticated user is required.'
                );
            }

            $ownerRoleId = $this->memberships->roleIdByCode('OWNER');
            if ($ownerRoleId === null) {
                throw new BusinessOnboardingUnavailableException(
                    'The OWNER role is not configured.'
                );
            }

            $businessId = $this->businesses->create($business);
            $membershipId = $this->memberships->createActiveMembership(
                $userId,
                $businessId,
                $ownerRoleId
            );
            $this->ownerships->createInitialOwner(
                $businessId,
                $membershipId
            );
            $this->ownerships->recordInitialOwner(
                $businessId,
                $membershipId
            );

            if ($this->authorization->authorizeCurrentOwner(
                $userId,
                $businessId
            ) === null) {
                throw new BusinessOnboardingUnavailableException(
                    'The OWNER role is missing its required business permissions.'
                );
            }

            $this->pdo->commit();

            return $businessId;
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }
}
