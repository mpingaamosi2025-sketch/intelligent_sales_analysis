<?php

declare(strict_types=1);

use App\Middleware\MiddlewarePipeline;
use App\Middleware\CsrfMiddleware;
use App\Middleware\AuthenticationMiddleware;
use App\Support\ErrorHandler;
use App\Support\Http\HttpException;
use App\Support\Http\Request;
use App\Support\Logger;
use App\Support\Routing\Router;
use App\Support\View;
use App\Support\Security\SessionManager;

$rootPath = dirname(__DIR__);

try {
    if (PHP_SAPI === 'cli-server') {
        $requestPath = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
        if (is_string($requestPath)) {
            $normalizedPath = rawurldecode($requestPath);
            $publicRoot = realpath($rootPath . '/public');
            $candidate = realpath($rootPath . '/public'
                . DIRECTORY_SEPARATOR
                . ltrim(str_replace('/', DIRECTORY_SEPARATOR, $normalizedPath), DIRECTORY_SEPARATOR));
            if ($publicRoot !== false
                && $candidate !== false
                && is_file($candidate)
                && str_starts_with($candidate, rtrim($publicRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR)) {
                return false;
            }
        }
    }

    require $rootPath . '/config/bootstrap.php';

    $debug = ($_ENV['APP_ENV'] ?? '') === 'development'
        && filter_var(
            $_ENV['APP_DEBUG'] ?? false,
            FILTER_VALIDATE_BOOLEAN
        ) === true;

    $logger = new Logger($rootPath . '/storage/logs');
    $view = new View($rootPath . '/resources/views');
    $errorHandler = new ErrorHandler($logger, $view, $debug);
    $cookiePath = '/';
    if (isset($_ENV['APP_URL'])) {
        $configuredPath = parse_url((string) $_ENV['APP_URL'], PHP_URL_PATH);
        if (is_string($configuredPath) && $configuredPath !== '') {
            $cookiePath = rtrim($configuredPath, '/') . '/';
        }
    }
    $sessions = new SessionManager($cookiePath);
    $sessions->start();

    set_exception_handler(
        static function (Throwable $exception) use ($errorHandler): void {
            $errorHandler->handle($exception)->send();
        }
    );

    register_shutdown_function(
        static function () use ($errorHandler): void {
            $error = error_get_last();
            if ($error !== null
                && in_array($error['type'], [E_ERROR, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true)) {
                $errorHandler->handle(
                    new RuntimeException('Application shutdown error.')
                )->send();
            }
        }
    );

    $request = Request::fromGlobals();
    if ($request->malformedJsonError() !== null) {
        throw new HttpException(400, $request->malformedJsonError());
    }

    $router = new Router();
    require $rootPath . '/routes/web.php';

    $pipeline = new MiddlewarePipeline([
        new CsrfMiddleware($sessions),
        new AuthenticationMiddleware($sessions),
    ]);
    $response = $pipeline->handle(
        $request,
        static fn(Request $currentRequest): \App\Support\Http\Response =>
            $router->dispatch($currentRequest)
    );

    $response->send($request->method() === 'HEAD');
} catch (Throwable $exception) {
    if (isset($errorHandler) && $errorHandler instanceof ErrorHandler) {
        $errorHandler->handle($exception)->send();
    } else {
        http_response_code(500);
        header('Content-Type: text/plain; charset=UTF-8');
        echo 'Server error.';
    }
}
