<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Support\Http\HttpException;
use App\Support\Http\Request;
use App\Support\Http\Response;
use App\Support\Security\SessionManager;

final class CsrfMiddleware implements MiddlewareInterface
{
    private const SAFE_METHODS = ['GET', 'HEAD', 'OPTIONS'];

    public function __construct(private readonly SessionManager $sessions)
    {
    }

    public function token(): string
    {
        $token = $this->sessions->get('csrf_token');
        if (!is_string($token) || strlen($token) !== 64) {
            $token = bin2hex(random_bytes(32));
            $this->sessions->put('csrf_token', $token);
        }
        return $token;
    }

    public function handle(Request $request, callable $next): Response
    {
        if (in_array($request->method(), self::SAFE_METHODS, true)) {
            $this->token();
            return $next($request);
        }

        $submitted = $request->input('csrf_token');
        $current = $this->sessions->get('csrf_token');
        if (!is_string($submitted)
            || !is_string($current)
            || !hash_equals($current, $submitted)) {
            throw new HttpException(403, 'Invalid or missing CSRF token.');
        }

        return $next($request);
    }
}
