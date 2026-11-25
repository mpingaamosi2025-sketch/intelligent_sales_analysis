<?php

declare(strict_types=1);

namespace App\Support\Routing;

use App\Support\Http\HttpException;
use App\Support\Http\Request;
use App\Support\Http\Response;

final class Router
{
    private array $routes = [];
    private array $names = [];

    public function add(string $method, string $path, mixed $handler, ?string $name = null): void
    {
        $method = strtoupper(trim($method));
        if (!in_array($method, ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'HEAD'], true)) {
            throw new \InvalidArgumentException('Unsupported route method.');
        }
        if (!is_callable($handler) && !(is_array($handler)
            && count($handler) === 2
            && is_string($handler[0])
            && is_string($handler[1]))) {
            throw new \InvalidArgumentException('Route handler must be callable or a controller definition.');
        }

        $normalizedPath = self::normalizePath($path);
        $this->routes[] = [
            'method' => $method,
            'path' => $normalizedPath,
            'handler' => $handler,
        ];

        if ($name !== null) {
            $this->names[$name] = $normalizedPath;
        }
    }

    public function get(string $path, mixed $handler, ?string $name = null): void
    {
        $this->add('GET', $path, $handler, $name);
    }

    public function post(string $path, mixed $handler, ?string $name = null): void
    {
        $this->add('POST', $path, $handler, $name);
    }

    public function put(string $path, mixed $handler, ?string $name = null): void
    {
        $this->add('PUT', $path, $handler, $name);
    }

    public function patch(string $path, mixed $handler, ?string $name = null): void
    {
        $this->add('PATCH', $path, $handler, $name);
    }

    public function delete(string $path, mixed $handler, ?string $name = null): void
    {
        $this->add('DELETE', $path, $handler, $name);
    }

    public function head(string $path, mixed $handler, ?string $name = null): void
    {
        $this->add('HEAD', $path, $handler, $name);
    }

    public function name(string $name): ?string
    {
        return $this->names[$name] ?? null;
    }

    public static function normalizePath(string $path): string
    {
        $path = parse_url($path, PHP_URL_PATH);
        if (!is_string($path) || $path === '') {
            return '/';
        }
        if (preg_match("/[\r\n\0\\\\]/", $path) === 1
            || str_contains($path, '//')
            || preg_match('/(?:^|\/)\.{1,2}(?:\/|$)/', $path) === 1
            || preg_match('/%(?![0-9A-Fa-f]{2})/', $path) === 1) {
            throw new \InvalidArgumentException('Malformed route path.');
        }
        $path = rawurldecode($path);
        if (preg_match("/[\r\n\0\\\\]/", $path) === 1) {
            throw new \InvalidArgumentException('Malformed route path.');
        }
        if ($path === '/') {
            return '/';
        }

        return '/' . trim($path, '/');
    }

    public function match(Request $request): RouteMatch
    {
        $path = self::normalizePath($request->path());
        $matchingPath = false;
        $allowedMethods = [];

        foreach ($this->routes as $route) {
            $parameters = $this->matchPath($route['path'], $path);
            if ($parameters === null) {
                continue;
            }

            $matchingPath = true;
            $allowedMethods[] = $route['method'];
            if ($route['method'] === 'GET'
                && !in_array('HEAD', $allowedMethods, true)) {
                $allowedMethods[] = 'HEAD';
            }
            if ($route['method'] === $request->method()) {
                return new RouteMatch($route['handler'], $parameters);
            }
        }

        if ($request->method() === 'HEAD') {
            foreach ($this->routes as $route) {
                if ($route['method'] !== 'GET') {
                    continue;
                }
                $parameters = $this->matchPath($route['path'], $path);
                if ($parameters !== null) {
                    return new RouteMatch($route['handler'], $parameters);
                }
            }
        }

        if ($matchingPath) {
            throw new HttpException(
                405,
                'Method not allowed.',
                ['Allow' => implode(', ', array_unique($allowedMethods))]
            );
        }

        throw new HttpException(404, 'Not found.');
    }

    private function matchPath(string $routePath, string $requestPath): ?array
    {
        $routeSegments = explode('/', trim($routePath, '/'));
        $requestSegments = explode('/', trim($requestPath, '/'));

        if ($routePath === '/') {
            return $requestPath === '/' ? [] : null;
        }
        if (count($routeSegments) !== count($requestSegments)) {
            return null;
        }

        $parameters = [];
        foreach ($routeSegments as $index => $segment) {
            if ($requestSegments[$index] === '') {
                return null;
            }
            if (preg_match('/^\{([A-Za-z_][A-Za-z0-9_]*)\}$/', $segment, $matches) === 1) {
                $parameters[$matches[1]] = $requestSegments[$index];
                continue;
            }
            if ($segment !== $requestSegments[$index]) {
                return null;
            }
        }

        return $parameters;
    }

    public function dispatch(Request $request): Response
    {
        $match = $this->match($request);
        $handler = $match->handler();

        if (is_array($handler)) {
            $controllerClass = $handler[0];
            $methodName = $handler[1];
            if (!class_exists($controllerClass)) {
                throw new HttpException(500, 'Controller unavailable.');
            }
            $controller = new $controllerClass();
            if (!is_callable([$controller, $methodName])) {
                throw new HttpException(500, 'Controller action unavailable.');
            }
            $handler = [$controller, $methodName];
        }

        $result = $handler($request, $match->parameters());
        if (!$result instanceof Response) {
            throw new HttpException(500, 'Invalid route response.');
        }

        return $result;
    }
}
