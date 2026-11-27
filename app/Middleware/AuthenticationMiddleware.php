<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Support\Http\HttpException;
use App\Support\Http\Request;
use App\Support\Http\Response;
use App\Support\Security\SessionManager;

final class AuthenticationMiddleware implements MiddlewareInterface
{
    public function __construct(private readonly SessionManager $sessions)
    {
    }

    public function handle(Request $request, callable $next): Response
    {
        $protectedPaths = [
            '/dashboard',
            '/catalog',
            '/customers',
            '/business/select',
            '/businesses/new',
            '/businesses',
        ];
        if (!in_array($request->path(), $protectedPaths, true)) {
            return $next($request);
        }

        if (!$this->sessions->isAuthenticated()) {
            $destination = $request->path();
            if ($this->safeDestination($destination)) {
                $this->sessions->put('login_return_to', $destination);
            }
            throw new HttpException(302, 'Authentication required.', [
                'Location' => '/login',
            ]);
        }

        return $next($request);
    }

    private function safeDestination(string $destination): bool
    {
        return str_starts_with($destination, '/')
            && !str_starts_with($destination, '//')
            && !preg_match('/[\r\n]/', $destination);
    }
}
