<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/config/bootstrap.php';

use App\Middleware\MiddlewareInterface;
use App\Middleware\MiddlewarePipeline;
use App\Support\ErrorHandler;
use App\Support\Http\HttpException;
use App\Support\Http\Request;
use App\Support\Http\Response;
use App\Support\Logger;
use App\Support\Routing\Router;
use App\Support\View;

$passed = 0;
$failed = 0;

$assert = static function (bool $condition, string $name) use (&$passed, &$failed): void {
    if ($condition) {
        echo "PASS: {$name}\n";
        $passed++;
        return;
    }

    echo "FAIL: {$name}\n";
    $failed++;
};

$root = dirname(__DIR__, 2);

// Request tests.
$request = new Request(
    ' get ',
    '/businesses/42?status=active',
    ['status' => 'active'],
    ['name' => 'Example']
);
$assert($request->method() === 'GET', 'GET method normalization');
$assert($request->path() === '/businesses/42', 'Request path extraction');
$assert($request->query() === ['status' => 'active'], 'Query extraction');
$assert($request->body() === ['name' => 'Example'], 'POST-style body parsing');
$assert($request->input('name') === 'Example', 'Input lookup');
$assert($request->malformedJsonError() === null, 'Valid request JSON state');

$malformed = new Request('POST', '/health', [], [], [], [], 'Malformed JSON request body.');
$assert($malformed->malformedJsonError() === 'Malformed JSON request body.', 'Malformed JSON handling');

// Response tests.
$html = Response::html('<h1>Test</h1>');
$assert($html->status() === 200, 'HTML response status');
$assert(($html->headers()['Content-Type'] ?? '') === 'text/html; charset=UTF-8', 'HTML content type');
$json = Response::json(['status' => 'ok']);
$assert(str_contains($json->body(), '"status":"ok"'), 'JSON response body');
$assert(str_starts_with($json->headers()['Content-Type'] ?? '', 'application/json'), 'JSON content type');
$redirect = Response::redirect('/health', 302);
$assert(($redirect->headers()['Location'] ?? '') === '/health', 'Redirect location');
$assert($redirect->status() === 302, 'Redirect status');
$assert(Response::empty()->status() === 204, 'Empty response status');

$invalidStatusRejected = false;
try {
    new Response(999, [], 'invalid');
} catch (InvalidArgumentException) {
    $invalidStatusRejected = true;
}
$assert($invalidStatusRejected, 'Invalid HTTP status codes are rejected');

$belowStatusRejected = false;
try {
    new Response(99, [], 'invalid');
} catch (InvalidArgumentException) {
    $belowStatusRejected = true;
}
$assert($belowStatusRejected, 'HTTP status codes below 100 are rejected');

$invalidHeaderNameRejected = false;
try {
    new Response(200, ['Bad Header' => 'value']);
} catch (InvalidArgumentException) {
    $invalidHeaderNameRejected = true;
}
$assert($invalidHeaderNameRejected, 'Invalid response header names are rejected');

$headerInjectionRejected = false;
try {
    new Response(200, ['X-Test' => "safe\r\nX-Injected: yes"]);
} catch (InvalidArgumentException) {
    $headerInjectionRejected = true;
}
$assert($headerInjectionRejected, 'Response header values reject CR/LF');

$redirectInjectionRejected = false;
try {
    Response::redirect("/health\r\nX-Injected: yes");
} catch (InvalidArgumentException) {
    $redirectInjectionRejected = true;
}
$assert($redirectInjectionRejected, 'Redirect locations reject header injection');

$unsafeRedirectRejected = false;
try {
    Response::redirect('javascript:alert(1)');
} catch (InvalidArgumentException) {
    $unsafeRedirectRejected = true;
}
$assert($unsafeRedirectRejected, 'Unsafe redirect schemes are rejected');
$assert(
    (static function (): bool {
        try {
            Response::redirect('\\javascript:alert(1)');
            return false;
        } catch (InvalidArgumentException) {
            return true;
        }
    })(),
    'Backslash redirect obfuscation is rejected'
);
$assert(
    (Response::redirect('/health')->headers()['Location'] ?? '') === '/health',
    'Valid relative redirects are accepted'
);

// JSON media and shape tests.
$assert(Request::isJsonMediaType('application/json'), 'application/json is recognized');
$assert(Request::isJsonMediaType('application/vnd.api+json; charset=utf-8'), 'Structured +json media types are recognized');
$assert(!Request::isJsonMediaType('application/jsonx'), 'application/jsonx is rejected');
$assert(!Request::isJsonMediaType('text/plain'), 'Text content types are not parsed as JSON');

$jsonShapeCases = [
    ['{"name":"Example"}', true, 'object'],
    ['["a","b"]', true, 'array'],
    ['"text"', false, 'string'],
    ['42', false, 'number'],
    ['true', false, 'boolean'],
    ['null', false, 'null'],
    ['{bad', false, 'malformed'],
];
foreach ($jsonShapeCases as [$raw, $accepted, $label]) {
    $shapeAccepted = false;
    try {
        Request::decodeJsonBody($raw);
        $shapeAccepted = true;
    } catch (InvalidArgumentException) {
        $shapeAccepted = false;
    }
    $assert($shapeAccepted === $accepted, "JSON {$label} shape handling");
}

// Router tests.
$router = new Router();
$router->get('/', static fn(Request $request): Response => Response::html('home'));
$router->get('/health/', static fn(Request $request): Response => Response::json(['status' => 'ok']));
$router->get('/businesses/{id}', static fn(Request $request, array $params): Response =>
    Response::json(['id' => $params['id']]));

$homeMatch = $router->match(new Request('GET', '/'));
$assert($homeMatch->parameters() === [], 'Root route resolution');
$assert($router->match(new Request('GET', '/health'))->handler() !== null, 'Trailing slash normalization');
$parameterMatch = $router->match(new Request('GET', '/businesses/123'));
$assert(($parameterMatch->parameters()['id'] ?? '') === '123', 'Route parameter extraction');

$unknownThrown = false;
try {
    $router->match(new Request('GET', '/missing'));
} catch (HttpException $exception) {
    $unknownThrown = $exception->status() === 404;
}
$assert($unknownThrown, 'Unknown route returns 404');

$unsupportedThrown = false;
try {
    $router->match(new Request('POST', '/health'));
} catch (HttpException $exception) {
    $unsupportedThrown = $exception->status() === 405
        && str_contains($exception->headers()['Allow'] ?? '', 'GET')
        && str_contains($exception->headers()['Allow'] ?? '', 'HEAD');
}
$assert($unsupportedThrown, 'Unsupported method returns 405');

$headMatch = $router->match(new Request('HEAD', '/health'));
$assert($headMatch->handler() !== null, 'HEAD is matched as GET-equivalent');

$explicitHeadRouter = new Router();
$explicitHeadRouter->get('/health', static fn(Request $request): Response => Response::html('get'));
$explicitHeadRouter->head('/health', static fn(Request $request): Response => Response::html('head'));
$explicitHeadMatch = $explicitHeadRouter->match(new Request('HEAD', '/health'));
$explicitHeadResponse = $explicitHeadMatch->handler()(new Request('HEAD', '/health'), []);
$assert($explicitHeadResponse->body() === 'head', 'Explicit HEAD route takes precedence');

$malformedPathRejected = false;
try {
    $router->normalizePath('/businesses//123');
} catch (InvalidArgumentException) {
    $malformedPathRejected = true;
}
$assert($malformedPathRejected, 'Double-slash paths are rejected');

$dotPathRejected = false;
try {
    $router->normalizePath('/businesses/../123');
} catch (InvalidArgumentException) {
    $dotPathRejected = true;
}
$assert($dotPathRejected, 'Dot-segment paths are rejected');

// Middleware tests.
$trace = new stdClass();
$trace->order = [];
$first = new class($trace) implements MiddlewareInterface {
    public function __construct(private stdClass $trace)
    {
    }

    public function handle(Request $request, callable $next): Response
    {
        $this->trace->order[] = 'first-before';
        $response = $next($request);
        $this->trace->order[] = 'first-after';
        return $response;
    }
};
$second = new class($trace) implements MiddlewareInterface {
    public function __construct(private stdClass $trace)
    {
    }

    public function handle(Request $request, callable $next): Response
    {
        $this->trace->order[] = 'second';
        return $next($request);
    }
};
$pipeline = new MiddlewarePipeline([$first, $second]);
$pipelineResponse = $pipeline->handle(
    new Request('GET', '/'),
    static fn(Request $request): Response => Response::html('pipeline')
);
$assert(
    $trace->order === ['first-before', 'second', 'first-after']
        && $pipelineResponse->body() === 'pipeline',
    'Middleware executes in predictable order'
);

$stop = new class implements MiddlewareInterface {
    public function handle(Request $request, callable $next): Response
    {
        return Response::empty(401);
    }
};
$stopped = (new MiddlewarePipeline([$stop]))->handle(
    new Request('GET', '/'),
    static fn(Request $request): Response => Response::html('should-not-run')
);
$assert($stopped->status() === 401, 'Middleware can stop execution');

$exceptionFromPipeline = false;
try {
    (new MiddlewarePipeline())->handle(
        new Request('GET', '/'),
        static function (Request $request): Response {
            throw new RuntimeException('Middleware failure');
        }
    );
} catch (Throwable $exception) {
    $exceptionFromPipeline = $exception instanceof RuntimeException;
}
$assert($exceptionFromPipeline, 'Middleware exceptions reach centralized handling');

// View tests.
$view = new View($root . '/resources/views');
$home = $view->render('home', ['appName' => '<script>alert(1)</script>']);
$assert(str_contains($home, '&lt;script&gt;'), 'Dynamic HTML is escaped');
$assert($view->render('error', ['title' => 'Test', 'status' => 404]) !== '', 'Existing view renders');

$traversalRejected = false;
try {
    $view->render('../.env');
} catch (InvalidArgumentException) {
    $traversalRejected = true;
}
$assert($traversalRejected, 'Invalid view paths are rejected');

// Error handling tests.
$logDirectory = sys_get_temp_dir() . '/sis-phase1-error-test';
$logger = new Logger($logDirectory);
$errorHandler = new ErrorHandler($logger, $view, false);
$httpError = $errorHandler->handle(new HttpException(404, 'Not found.'));
$assert($httpError->status() === 404, 'Expected HTTP errors use correct status');
$unexpected = $errorHandler->handle(new RuntimeException(
    'Database password=supersecret'
));
$assert(
    $unexpected->status() === 500
        && !str_contains($unexpected->body(), 'supersecret')
        && !str_contains($unexpected->body(), 'DB_PASSWORD'),
    'Unexpected exceptions do not expose sensitive details'
);

$debugErrorHandler = new ErrorHandler($logger, $view, true);
$debugHttpError = $debugErrorHandler->handle(
    new HttpException(500, 'Database password=supersecret')
);
$assert(
    !str_contains($debugHttpError->body(), 'supersecret'),
    'Development HTTP exception details redact secret values'
);
$logFile = $logDirectory . DIRECTORY_SEPARATOR . 'application.log';
@unlink($logFile);
$logger->error('Test failure', [
    'password' => 'supersecret',
    'action' => 'test',
]);
$logFile = $logDirectory . DIRECTORY_SEPARATOR . 'application.log';
$assert(
    is_file($logFile)
        && str_contains((string) file_get_contents($logFile), '[REDACTED]')
        && !str_contains((string) file_get_contents($logFile), 'supersecret'),
    'Errors log safely without secrets'
);

@unlink($logFile);
$logger->error('Connection failed', [
    'dsn' => 'mysql://sis_app:supersecret@127.0.0.1/database',
]);
$assert(
    is_file($logFile)
        && !str_contains((string) file_get_contents($logFile), 'supersecret'),
    'Logger redacts credentials embedded in connection strings'
);

@unlink($logFile);
$logger->error("Session id=abc123\nInjected log line");
$logContents = is_file($logFile) ? (string) file_get_contents($logFile) : '';
$assert(
    str_contains($logContents, '[REDACTED]')
        && str_contains($logContents, 'Injected log line')
        && !str_contains($logContents, 'abc123'),
    'Logger redacts session identifiers and neutralizes log injection'
);

@unlink($logFile);
$privateKey = "-----BEGIN PRIVATE KEY-----\nMIISECRETKEYDATA\n-----END PRIVATE KEY-----";
$logger->error($privateKey);
$logContents = is_file($logFile) ? (string) file_get_contents($logFile) : '';
$assert(
    str_contains($logContents, '[PRIVATE KEY REDACTED]')
        && !str_contains($logContents, 'MIISECRETKEYDATA'),
    'Logger redacts private-key material'
);

$debugSecretError = $debugErrorHandler->handle(new RuntimeException(
    'api_key=key123 bearer=Bearer ABC123 private_key=key456 session_id=sess789 mysql://u:p@host/db'
));
$assert(
    !str_contains($debugSecretError->body(), 'key123')
        && !str_contains($debugSecretError->body(), 'ABC123')
        && !str_contains($debugSecretError->body(), 'sess789')
        && !str_contains($debugSecretError->body(), 'mysql://u:p@'),
    'Development exception rendering redacts API, bearer, private-key, session and DSN secrets'
);

$assert($failed === 0, 'Phase 1 standalone test suite');

echo "\nRESULT: {$passed} passed, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);
