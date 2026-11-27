<?php

declare(strict_types=1);

namespace App\Support\Security;

final class SessionManager
{
    public function __construct(private readonly string $cookiePath = '/')
    {
    }

    public function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.use_trans_sid', '0');
        ini_set('session.cookie_httponly', '1');
        ini_set('session.cookie_samesite', 'Lax');

        $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443);
        ini_set('session.cookie_secure', $secure ? '1' : '0');

        if (session_name() === '') {
            session_name('SISSESSION');
        }

        session_set_cookie_params([
            'lifetime' => 0,
            'path' => $this->cookiePath,
            'domain' => '',
            'secure' => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);

        if (!session_start(['cookie_httponly' => true])) {
            throw new \RuntimeException('Unable to start secure session.');
        }
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $_SESSION[$key] ?? $default;
    }

    public function put(string $key, mixed $value): void
    {
        $_SESSION[$key] = $value;
    }

    public function forget(string $key): void
    {
        unset($_SESSION[$key]);
    }

    public function regenerate(bool $deleteOldSession = true): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            $this->start();
        }
        session_regenerate_id($deleteOldSession);
    }

    public function id(): string
    {
        return session_status() === PHP_SESSION_ACTIVE ? session_id() : '';
    }

    public function setAuthenticatedUser(array $user): void
    {
        $this->put('auth', [
            'user_id' => (int) $user['user_id'],
            'full_name' => (string) $user['full_name'],
            'email' => (string) $user['email'],
        ]);
    }

    public function authenticatedUser(): ?array
    {
        $auth = $this->get('auth');
        if (!is_array($auth)
            || !isset($auth['user_id'])
            || (int) $auth['user_id'] <= 0) {
            return null;
        }

        return $auth;
    }

    public function selectedBusinessId(): ?int
    {
        $businessId = $this->get('active_business_id');
        return is_int($businessId) && $businessId > 0 ? $businessId : null;
    }

    public function selectBusiness(int $businessId): void
    {
        if ($businessId <= 0) {
            throw new \InvalidArgumentException(
                'Business ID must be a positive integer.'
            );
        }
        $this->put('active_business_id', $businessId);
    }

    public function clearSelectedBusiness(): void
    {
        $this->forget('active_business_id');
    }

    public function isAuthenticated(): bool
    {
        return $this->authenticatedUser() !== null;
    }

    public function clear(): void
    {
        $_SESSION = [];

        if (ini_get('session.use_cookies') === '1' && !headers_sent()) {
            $parameters = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                [
                    'expires' => time() - 42000,
                    'path' => $parameters['path'],
                    'domain' => $parameters['domain'],
                    'secure' => (bool) $parameters['secure'],
                    'httponly' => (bool) $parameters['httponly'],
                    'samesite' => $parameters['samesite'] ?? 'Lax',
                ]
            );
        }

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
    }
}
