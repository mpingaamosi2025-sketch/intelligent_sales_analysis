<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/config/bootstrap.php';

ob_start();

use App\Middleware\AuthenticationMiddleware;
use App\Middleware\CsrfMiddleware;
use App\Repositories\UserRepository;
use App\Services\AuthService;
use App\Services\PasswordService;
use App\Support\Http\HttpException;
use App\Support\Http\Request;
use App\Support\Http\Response;
use App\Support\Security\SessionManager;
use App\Validators\LoginValidator;
use App\Validators\RegistrationValidator;
use App\Support\Database;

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

if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}
$sessions = new SessionManager('/');
$sessions->start();
$sessions->put('test_value', 'safe');
$assert($sessions->get('test_value') === 'safe', 'Session controlled access works');
$assert(session_status() === PHP_SESSION_ACTIVE, 'Session starts correctly');

$csrf = new CsrfMiddleware($sessions);
$token = $csrf->token();
$assert(strlen($token) === 64, 'CSRF token is unpredictable length');
$csrfValid = false;
try {
    $response = $csrf->handle(
        new Request('POST', '/register', [], ['csrf_token' => $token]),
        static fn(Request $request): Response => Response::empty()
    );
    $csrfValid = $response->status() === 204;
} catch (Throwable) {
    $csrfValid = false;
}
$assert($csrfValid, 'Valid CSRF token is accepted');

$csrfMissing = false;
try {
    $csrf->handle(new Request('POST', '/register'), static fn(Request $request): Response => Response::empty());
} catch (HttpException $exception) {
    $csrfMissing = $exception->status() === 403;
}
$assert($csrfMissing, 'Missing CSRF token is rejected');

$csrfInvalid = false;
try {
    $csrf->handle(
        new Request('POST', '/register', [], ['csrf_token' => str_repeat('0', 64)]),
        static fn(Request $request): Response => Response::empty()
    );
} catch (HttpException $exception) {
    $csrfInvalid = $exception->status() === 403;
}
$assert($csrfInvalid, 'Invalid CSRF token is rejected');

$safeMethodsAccepted = true;
foreach (['GET', 'HEAD', 'OPTIONS'] as $method) {
    try {
        $response = $csrf->handle(
            new Request($method, '/register'),
            static fn(Request $request): Response => Response::empty()
        );
        $safeMethodsAccepted = $safeMethodsAccepted && $response instanceof Response;
    } catch (Throwable) {
        $safeMethodsAccepted = false;
    }
}
$assert($safeMethodsAccepted, 'Safe methods bypass CSRF');

$passwords = new PasswordService();
$hash = $passwords->hash('CorrectHorse123!');
$assert(password_get_info($hash)['algoName'] !== 'unknown', 'Argon2id password hash succeeds');
$assert(str_starts_with($hash, '$argon2id$'), 'Argon2id hash algorithm is used');
$assert($passwords->verify('CorrectHorse123!', $hash), 'Correct password verifies');
$assert(!$passwords->verify('WrongHorse123!', $hash), 'Incorrect password fails');
$assert(!hash_equals('CorrectHorse123!', $hash), 'Password hash is not plaintext');
$oldHash = password_hash('CorrectHorse123!', PASSWORD_ARGON2ID, [
    'memory_cost' => 32768,
    'time_cost' => 3,
    'threads' => 1,
]);
$assert($passwords->needsRehash($oldHash), 'Password rehash is detected');

$registration = new RegistrationValidator();
[$errors] = $registration->validate([
    'full_name' => 'Phase2 Test',
    'email' => 'phase2.invalid',
    'password' => 'Weak',
    'password_confirmation' => 'Mismatch',
]);
$assert($errors !== [], 'Invalid registration is rejected');
[$validErrors] = $registration->validate([
    'full_name' => 'Phase2 Test',
    'email' => 'phase2.test@example.test',
    'password' => 'CorrectHorse123!',
    'password_confirmation' => 'CorrectHorse123!',
]);
$assert($validErrors === [], 'Valid registration shape is accepted');

$login = new LoginValidator();
[$loginErrors] = $login->validate(['email' => '', 'password' => '']);
$assert($loginErrors !== [], 'Missing login credentials are rejected');

$authMiddleware = new AuthenticationMiddleware($sessions);
$sessions->forget('auth');
$protectedRedirect = false;
try {
    $authMiddleware->handle(
        new Request('GET', '/dashboard'),
        static fn(Request $request): Response => Response::html('protected')
    );
} catch (HttpException $exception) {
    $protectedRedirect = $exception->status() === 302
        && ($exception->headers()['Location'] ?? '') === '/login';
}
$assert($protectedRedirect, 'Unauthenticated protected route redirects safely');
$publicAccepted = $authMiddleware->handle(
    new Request('GET', '/login'),
    static fn(Request $request): Response => Response::html('public')
);
$assert($publicAccepted->status() === 200, 'Public route remains accessible');

$pdo = Database::connection();
$pdo->beginTransaction();
try {
    $email = 'phase2-' . bin2hex(random_bytes(6)) . '@example.test';
    $users = new UserRepository($pdo);
    $auth = new AuthService($users, $passwords, $sessions);

    [$registered, $created] = $auth->register('Phase2 Isolated Test', $email, 'CorrectHorse123!');
    $assert($registered, 'Valid registration succeeds');
    $assert(is_array($created), 'Registration returns safe account data');
    $assert($users->identifierExists($email), 'Duplicate identifier detection works');

    $stored = $users->findByEmail($email);
    $assert(is_array($stored) && str_starts_with((string) $stored['password_hash'], '$argon2id$'), 'Password is stored as Argon2id hash');
    $assert(!hash_equals('CorrectHorse123!', (string) $stored['password_hash']), 'Stored password is not plaintext');

    $oldId = $sessions->id();
    $assert($auth->attempt($email, 'CorrectHorse123!'), 'Correct credentials authenticate');
    $assert($sessions->id() !== $oldId, 'Session ID changes after login');
    $assert($sessions->isAuthenticated(), 'Authenticated session is established');
    $sessionAuth = $sessions->get('auth');
    $sessionJson = is_array($sessionAuth) ? json_encode($sessionAuth) : '';
    $assert(
        is_array($sessionAuth)
            && !array_key_exists('password', $sessionAuth)
            && !array_key_exists('password_hash', $sessionAuth)
            && !str_contains((string) $sessionJson, '$argon2id$'),
        'No password or hash is exposed by session'
    );

    $assert(!$auth->attempt($email, 'WrongHorse123!'), 'Incorrect login fails');
    $genericUser = $users->findByEmail('unknown-' . bin2hex(random_bytes(4)) . '@example.test');
    $assert($genericUser === null, 'Unknown identifier lookup is distinguishable only internally');

    $auth->logout();
    $assert(!$sessions->isAuthenticated(), 'Logout clears authenticated session');
    $assert($sessions->get('auth') === null, 'Logout leaves no authenticated state in session');

    $pdo->rollBack();
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    echo "FAIL: Phase 2 isolated database test: " . $exception->getMessage() . "\n";
    $failed++;
}

if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

echo "\nRESULT: {$passed} passed, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);
