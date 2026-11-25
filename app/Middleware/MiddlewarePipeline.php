<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Support\Http\Request;
use App\Support\Http\Response;

final class MiddlewarePipeline
{
    public function __construct(private readonly array $middleware = [])
    {
    }

    public function handle(Request $request, callable $destination): Response
    {
        $pipeline = $destination;

        for ($index = count($this->middleware) - 1; $index >= 0; $index--) {
            $middleware = $this->middleware[$index];
            if (!is_object($middleware) || !$middleware instanceof MiddlewareInterface) {
                throw new \InvalidArgumentException(
                    'Middleware must implement MiddlewareInterface.'
                );
            }

            $next = $pipeline;
            $pipeline = static function (Request $currentRequest) use ($middleware, $next): Response {
                return $middleware->handle($currentRequest, $next);
            };
        }

        $result = $pipeline($request);
        if (!$result instanceof Response) {
            throw new \RuntimeException('Middleware pipeline did not return a response.');
        }

        return $result;
    }
}
