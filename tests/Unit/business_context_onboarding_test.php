<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/config/bootstrap.php';
ob_start();

use App\Repositories\BusinessOwnershipRepository;
use App\Repositories\BusinessRepository;
use App\Repositories\MembershipRepository;
use App\Services\ApplicationContextService;
use App\Services\BusinessOnboardingService;
use App\Services\TenantAuthorizationService;
use App\Support\Http\HttpException;
use App\Support\Security\SessionManager;
use App\Support\View;
use App\Validators\BusinessOnboardingValidator;

final class OnboardingTestPdo extends PDO
{
    public bool $transaction = false;
    public array $events = [];

    public function __construct()
    {
    }

    public function beginTransaction(): bool
    {
        $this->transaction = true;
        $this->events[] = 'begin';
        return true;
    }

    public function inTransaction(): bool
    {
        return $this->transaction;
    }

    public function commit(): bool
    {
        $this->events[] = 'commit';
        $this->transaction = false;
        return true;
    }

    public function rollBack(): bool
    {
        $this->events[] = 'rollback';
        $this->transaction = false;
        return true;
    }
}

final class OnboardingTestBusinessRepository extends BusinessRepository
{
    public bool $schemaReady = true;

    public function __construct(private readonly OnboardingTestPdo $testPdo)
    {
        parent::__construct($testPdo);
    }

    public function supportsBusinessOnboarding(): bool
    {
        return $this->schemaReady;
    }

    public function create(array $values): int
    {
        $this->testPdo->events[] = 'business';
        return 101;
    }
}

final class OnboardingTestMembershipRepository extends MembershipRepository
{
    public array $contexts = [];
    public array $ownerPermissions = ['BUSINESS_UPDATE'];
    public bool $isOwner = true;
    public bool $activeUser = true;

    public function __construct(private readonly OnboardingTestPdo $testPdo)
    {
        parent::__construct($testPdo);
    }

    public function activeUserExists(int $userId): bool
    {
        return $this->activeUser && $userId === 7;
    }

    public function findActiveForUserAndBusiness(
        int $userId,
        int $businessId
    ): ?array {
        return $this->contexts[$userId . ':' . $businessId] ?? null;
    }

    public function effectivePermissions(
        int $membershipId,
        int $roleId
    ): array {
        foreach ($this->contexts as $context) {
            if ((int) $context['membership_id'] === $membershipId
                && (int) $context['role_id'] === $roleId) {
                return $context['effective_permissions'];
            }
        }

        return [];
    }

    public function activeBusinesses(int $userId): array
    {
        return array_values(array_filter(
            $this->contexts,
            static fn(array $context): bool =>
                (int) $context['user_id'] === $userId
        ));
    }

    public function findActiveBusinessesForUser(int $userId): array
    {
        return $this->activeBusinesses($userId);
    }

    public function lockActiveUser(int $userId): bool
    {
        $this->testPdo->events[] = 'lock-user';
        return $userId === 7;
    }

    public function roleIdByCode(string $roleCode): ?int
    {
        $this->testPdo->events[] = 'role-' . $roleCode;
        return $roleCode === 'OWNER' ? 3 : null;
    }

    public function createActiveMembership(
        int $userId,
        int $businessId,
        int $roleId
    ): int {
        $this->testPdo->events[] = 'membership';
        if ($userId !== 7 || $businessId !== 101 || $roleId !== 3) {
            return 0;
        }

        $this->contexts['7:101'] = [
            'user_id' => 7,
            'business_id' => 101,
            'business_name' => 'Created Business',
            'membership_id' => 202,
            'role_id' => 3,
            'role_code' => 'OWNER',
            'effective_permissions' => $this->ownerPermissions,
        ];
        return 202;
    }

    public function ownershipTableExists(): bool
    {
        return true;
    }

    public function currentOwnerMembershipId(int $businessId): ?int
    {
        if (in_array($businessId, [41, 44], true)) {
            return 10;
        }

        return $this->isOwner && $businessId === 101 ? 202 : null;
    }
}

final class OnboardingTestOwnershipRepository extends BusinessOwnershipRepository
{
    public bool $schemaReady = true;

    public function __construct(private readonly OnboardingTestPdo $testPdo)
    {
        parent::__construct($testPdo);
    }

    public function supportsOnboarding(): bool
    {
        return $this->schemaReady;
    }

    public function createInitialOwner(
        int $businessId,
        int $membershipId
    ): void {
        $this->testPdo->events[] = 'owner';
    }

    public function recordInitialOwner(
        int $businessId,
        int $membershipId
    ): void {
        $this->testPdo->events[] = 'history';
    }
}

$passed = 0;
$failed = 0;
$assert = static function (bool $condition, string $name) use (&$passed, &$failed): void {
    if ($condition) {
        echo "PASS: {$name}\n";
        $passed++;
    } else {
        echo "FAIL: {$name}\n";
        $failed++;
    }
};

$validator = new BusinessOnboardingValidator();
[$validErrors, $validBusiness] = $validator->validate([
    'business_name' => '  Example Shop  ',
    'business_type' => 'MIXED',
    'business_description' => 'Local goods and services',
    'timezone' => 'Africa/Dar_es_Salaam',
    'contact_information' => '',
]);
$assert(
    $validErrors === []
        && $validBusiness['business_name'] === 'Example Shop'
        && $validBusiness['contact_information'] === null,
    'Valid business details normalize successfully'
);
[$invalidErrors] = $validator->validate([
    'business_name' => '',
    'business_type' => 'INVENTORY',
    'timezone' => 'not/a-timezone',
]);
$assert(
    isset($invalidErrors['business_name'])
        && isset($invalidErrors['business_type'])
        && isset($invalidErrors['timezone']),
    'Invalid name, type, and timezone are rejected'
);
[$malformedOptionalErrors] = $validator->validate([
    'business_name' => 'Valid Name',
    'business_type' => 'MIXED',
    'timezone' => 'Africa/Dar_es_Salaam',
    'business_description' => ['not', 'text'],
    'contact_information' => ['not', 'text'],
]);
$assert(
    isset($malformedOptionalErrors['business_description'])
        && isset($malformedOptionalErrors['contact_information']),
    'Non-text optional business fields are rejected'
);
$onboardingHtml = (new View(dirname(__DIR__, 2) . '/resources/views'))
    ->render('businesses/onboarding', [
        'csrfToken' => 'test-token',
        'errors' => [],
        'old' => ['business_name' => '<script>alert(1)</script>'],
    ]);
$assert(
    str_contains($onboardingHtml, 'name="business_name"')
        && str_contains(
            $onboardingHtml,
            '&lt;script&gt;alert(1)&lt;/script&gt;'
        )
        && !str_contains($onboardingHtml, '<script>alert(1)</script>'),
    'Business onboarding page renders fields and escapes old input'
);

$session = new SessionManager('/');
$session->start();
$_SESSION = [];
$contextMemberships = new OnboardingTestMembershipRepository(
    new OnboardingTestPdo()
);
$contextMemberships->contexts['7:41'] = [
    'user_id' => 7,
    'business_id' => 41,
    'business_name' => 'Valid Tenant',
    'membership_id' => 11,
    'role_id' => 1,
    'role_code' => 'MANAGER',
    'effective_permissions' => ['CUSTOMERS_VIEW'],
];
$authorization = new TenantAuthorizationService($contextMemberships);
$contextService = new ApplicationContextService($session, $authorization);
$session->setAuthenticatedUser([
    'user_id' => 7,
    'full_name' => 'Test User',
    'email' => 'test@example.test',
]);
$session->selectBusiness(41);
$resolvedContext = $contextService->requireCurrentBusiness('CUSTOMERS_VIEW');
$assert(
    $resolvedContext['business_id'] === 41
        && $resolvedContext['role_code'] === 'MANAGER'
        && $resolvedContext['effective_permissions'] === ['CUSTOMERS_VIEW'],
    'Application context carries membership role and effective permissions'
);
$deniedPermission = false;
try {
    $contextService->requireCurrentBusiness('CUSTOMERS_MANAGE');
} catch (HttpException $exception) {
    $deniedPermission = $exception->status() === 403;
}
$assert($deniedPermission, 'Application context does not grant missing permissions');

$session->selectBusiness(999);
$crossTenantDenied = false;
try {
    $contextService->currentBusiness();
} catch (HttpException $exception) {
    $crossTenantDenied = $exception->status() === 403;
}
$assert($crossTenantDenied, 'Unauthorized selected business is rejected');

$contextMemberships->contexts['7:42'] = [
    'user_id' => 7,
    'business_id' => 42,
    'business_name' => 'Stale Owner Tenant',
    'membership_id' => 12,
    'role_id' => 2,
    'role_code' => 'OWNER',
    'effective_permissions' => ['CUSTOMERS_VIEW'],
];
$contextMemberships->isOwner = false;
$session->selectBusiness(42);
$staleOwnerDenied = false;
try {
    $contextService->currentBusiness();
} catch (HttpException $exception) {
    $staleOwnerDenied = $exception->status() === 403;
}
$assert($staleOwnerDenied, 'OWNER role without current ownership is rejected');
$activeContexts = $contextService->activeBusinesses();
$assert(
    count($activeContexts) === 1
        && (int) $activeContexts[0]['business_id'] === 41,
    'Business choices omit OWNER memberships without current ownership'
);
$contextMemberships->contexts['7:43'] = [
    'user_id' => 7,
    'business_id' => 43,
    'business_name' => 'Unowned Tenant',
    'membership_id' => 13,
    'role_id' => 1,
    'role_code' => 'MANAGER',
    'effective_permissions' => ['CUSTOMERS_VIEW'],
];
$session->selectBusiness(43);
$missingOwnerDenied = false;
try {
    $contextService->currentBusiness();
} catch (HttpException $exception) {
    $missingOwnerDenied = $exception->status() === 403;
}
$assert($missingOwnerDenied, 'Business context without a current owner is rejected');

$contextMemberships->contexts['7:44'] = [
    'user_id' => 7,
    'business_id' => 44,
    'business_name' => 'Sales Staff Tenant',
    'membership_id' => 14,
    'role_id' => 5,
    'role_code' => 'SALES_STAFF',
    'effective_permissions' => ['CUSTOMERS_VIEW'],
];
$contextMemberships->isOwner = true;
$session->selectBusiness(44);
$salesStaffContext = $contextService->requireCurrentBusiness('CUSTOMERS_VIEW');
$assert(
    $salesStaffContext['role_code'] === 'SALES_STAFF',
    'Application context resolves a sales-staff membership role'
);

$contextMemberships->activeUser = false;
$session->selectBusiness(41);
$inactiveUserDenied = false;
try {
    $contextService->currentBusiness();
} catch (HttpException $exception) {
    $inactiveUserDenied = $exception->status() === 403;
}
$assert($inactiveUserDenied, 'Inactive users cannot resolve application context');

$_SESSION = [];
$missingContextDenied = false;
try {
    $contextService->requireCurrentBusiness('CUSTOMERS_VIEW');
} catch (HttpException $exception) {
    $missingContextDenied = $exception->status() === 403;
}
$assert($missingContextDenied, 'Missing authenticated business context is rejected');

$permissionPdo = new PDO('sqlite::memory:');
$permissionPdo->exec(
    'CREATE TABLE permissions (permission_id INTEGER, permission_code TEXT);
     CREATE TABLE role_permissions (role_id INTEGER, permission_id INTEGER);
     CREATE TABLE membership_permissions
        (membership_id INTEGER, permission_id INTEGER, permission_effect TEXT);
     INSERT INTO permissions VALUES (1, "CUSTOMERS_VIEW");
     INSERT INTO permissions VALUES (2, "CUSTOMERS_MANAGE");
     INSERT INTO permissions VALUES (3, "REPORTS_VIEW");
     INSERT INTO role_permissions VALUES (4, 1);
     INSERT INTO role_permissions VALUES (4, 2);
     INSERT INTO membership_permissions VALUES (15, 2, "DENY");
     INSERT INTO membership_permissions VALUES (15, 3, "ALLOW")'
);
$effectivePermissions = (new MembershipRepository($permissionPdo))
    ->effectivePermissions(15, 4);
$assert(
    $effectivePermissions === ['CUSTOMERS_VIEW', 'REPORTS_VIEW'],
    'Effective permissions apply membership DENY and ALLOW overrides'
);

$makeOnboardingService = static function (
    OnboardingTestPdo $pdo,
    ?OnboardingTestMembershipRepository &$memberships = null,
    ?OnboardingTestBusinessRepository &$businesses = null,
    ?OnboardingTestOwnershipRepository &$ownerships = null
): BusinessOnboardingService {
    $businesses = new OnboardingTestBusinessRepository($pdo);
    $memberships = new OnboardingTestMembershipRepository($pdo);
    $ownerships = new OnboardingTestOwnershipRepository($pdo);
    $authorization = new TenantAuthorizationService($memberships);

    return new BusinessOnboardingService(
        $pdo,
        $businesses,
        $memberships,
        $ownerships,
        $authorization
    );
};

$onboardingPdo = new OnboardingTestPdo();
$onboardingMemberships = null;
$businessRepo = null;
$ownershipRepo = null;
$onboarding = $makeOnboardingService(
    $onboardingPdo,
    $onboardingMemberships,
    $businessRepo,
    $ownershipRepo
);
$createdBusinessId = $onboarding->createBusinessForOwner(7, $validBusiness);
$assert(
    $createdBusinessId === 101
        && $onboardingPdo->events === [
            'begin',
            'lock-user',
            'role-OWNER',
            'business',
            'membership',
            'owner',
            'history',
            'commit',
        ],
    'Business, OWNER membership, ownership, and history commit atomically'
);

$rollbackPdo = new OnboardingTestPdo();
$rollbackMemberships = null;
$rollbackOnboarding = $makeOnboardingService(
    $rollbackPdo,
    $rollbackMemberships
);
$rollbackMemberships->ownerPermissions = [];
$rolledBack = false;
try {
    $rollbackOnboarding->createBusinessForOwner(7, $validBusiness);
} catch (RuntimeException) {
    $rolledBack = true;
}
$assert(
    $rolledBack
        && end($rollbackPdo->events) === 'rollback'
        && !in_array('commit', $rollbackPdo->events, true),
    'Failed owner authorization rolls back all onboarding writes'
);

$unavailablePdo = new OnboardingTestPdo();
$unavailableMemberships = null;
$unavailableBusinessRepo = null;
$unavailableOwnershipRepo = null;
$unavailableOnboarding = $makeOnboardingService(
    $unavailablePdo,
    $unavailableMemberships,
    $unavailableBusinessRepo,
    $unavailableOwnershipRepo
);
$unavailableBusinessRepo->schemaReady = false;
$schemaBlocked = false;
try {
    $unavailableOnboarding->createBusinessForOwner(7, $validBusiness);
} catch (\App\Services\BusinessOnboardingUnavailableException) {
    $schemaBlocked = true;
}
$assert(
    $schemaBlocked && $unavailablePdo->events === [],
    'Missing approved schema blocks onboarding before a transaction begins'
);

if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}
echo "\nRESULT: {$passed} passed, {$failed} failed\n";
ob_end_flush();
exit($failed === 0 ? 0 : 1);
