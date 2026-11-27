<?php

declare(strict_types=1);

namespace App\Support\Http;

final class Request
{
    private const SUPPORTED_METHODS = [
        'GET',
        'POST',
        'PUT',
        'PATCH',
        'DELETE',
        'HEAD',
    ];

    private string $method;
    private string $requestUri;
    private string $path;
    private array $query;
    private array $body;
    private array $headers;
    private array $server;
    private ?string $malformedJsonError;

    public function __construct(
        string $method,
        string $requestUri,
        array $query = [],
        array $body = [],
        array $headers = [],
        array $server = [],
        ?string $malformedJsonError = null
    ) {
        $normalizedMethod = strtoupper(trim($method));
        $this->method = $normalizedMethod;
        $this->requestUri = $requestUri;
        $this->query = $query;
        $this->body = $body;
        $this->headers = $headers;
        $this->server = $server;
        $this->malformedJsonError = $malformedJsonError;

        $path = parse_url($requestUri, PHP_URL_PATH);
        $this->path = is_string($path) ? $path : '/';
    }

    public static function fromGlobals(): self
    {
        $server = $_SERVER;
        $method = strtoupper(trim((string) ($server['REQUEST_METHOD'] ?? 'GET')));
        $requestUri = (string) ($server['REQUEST_URI'] ?? '/');
        $headers = self::extractHeaders($server);
        $body = [];
        $malformedJsonError = null;

        $contentType = strtolower(trim((string) ($headers['content-type'] ?? '')));
        $mediaType = trim((string) explode(';', $contentType, 2)[0]);
        $jsonType = $mediaType === 'application/json'
            || (
                preg_match('/^[a-z0-9][a-z0-9!#$&^_.+-]*\/[a-z0-9][a-z0-9!#$&^_.+-]*\+json$/', $mediaType) === 1
            );

        if ($jsonType) {
            $rawBody = file_get_contents('php://input');
            if (is_string($rawBody)) {
                if (trim($rawBody) === '') {
                    $malformedJsonError = 'Malformed JSON request body.';
                } else {
                    try {
                        $decoded = json_decode($rawBody, true, 512, JSON_THROW_ON_ERROR);
                        if (!is_array($decoded)) {
                            $malformedJsonError = 'JSON request body must contain an object or array.';
                            $body = [];
                        } else {
                            $body = $decoded;
                        }
                    } catch (\JsonException $exception) {
                        $malformedJsonError = 'Malformed JSON request body.';
                        $body = [];
                    }
                }
            }
        } elseif (in_array($method, ['POST'], true)) {
            $body = is_array($_POST) ? $_POST : [];
        } elseif (in_array($method, ['PUT', 'PATCH', 'DELETE'], true)) {
            $rawBody = file_get_contents('php://input');
            if (is_string($rawBody) && $rawBody !== '') {
                parse_str($rawBody, $body);
            }
        }

        return new self(
            $method,
            $requestUri,
            is_array($_GET) ? $_GET : [],
            $body,
            $headers,
            $server,
            $malformedJsonError
        );
    }

    private static function extractHeaders(array $server): array
    {
        $headers = [];

        foreach ($server as $key => $value) {
            if (str_starts_with($key, 'HTTP_')) {
                $name = str_replace('_', '-', strtolower(substr($key, 5)));
                $headers[$name] = (string) $value;
            }
        }

        if (isset($server['CONTENT_TYPE'])) {
            $headers['content-type'] = (string) $server['CONTENT_TYPE'];
        }
        if (isset($server['CONTENT_LENGTH'])) {
            $headers['content-length'] = (string) $server['CONTENT_LENGTH'];
        }

        return $headers;
    }

    public static function isJsonMediaType(string $contentType): bool
    {
        $mediaType = strtolower(trim((string) explode(';', $contentType, 2)[0]));
        return $mediaType === 'application/json'
            || preg_match('/^[a-z0-9][a-z0-9!#$&^_.+-]*\/[a-z0-9][a-z0-9!#$&^_.+-]*\+json$/', $mediaType) === 1;
    }

    public static function decodeJsonBody(string $rawBody): array
    {
        if (trim($rawBody) === '') {
            throw new \InvalidArgumentException('Malformed JSON request body.');
        }

        try {
            $decoded = json_decode($rawBody, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new \InvalidArgumentException(
                'Malformed JSON request body.',
                0,
                $exception
            );
        }

        if (!is_array($decoded)) {
            throw new \InvalidArgumentException(
                'JSON request body must contain an object or array.'
            );
        }

        return $decoded;
    }

    public function method(): string
    {
        return $this->method;
    }

    public function uri(): string
    {
        return $this->requestUri;
    }

    public function path(): string
    {
        if (
            preg_match('/%(?![0-9A-Fa-f]{2})/', $this->path) === 1
            || str_contains($this->path, '//')
            || preg_match('/(?:^|\/)\.{1,2}(?:\/|$)/', $this->path) === 1
            || preg_match("/[\r\n\0\\\\]/", $this->path) === 1
        ) {
            return '/__invalid_path__';
        }
        $path = rawurldecode($this->path);
        if (preg_match("/[\r\n\0\\\\]/", $path) === 1) {
            return '/__invalid_path__';
        }
        if ($path === '' || $path === '/') {
            return '/';
        }

        return '/' . trim($path, '/');
    }

    public function query(?string $key = null, mixed $default = null): mixed
    {
        if ($key === null) {
            return $this->query;
        }
        return $this->query[$key] ?? $default;
    }

    public function body(): array
    {
        return $this->body;
    }

    public function input(string $key, mixed $default = null): mixed
    {
        return $this->body[$key] ?? $this->query[$key] ?? $default;
    }

    public function headers(): array
    {
        return $this->headers;
    }

    public function header(string $name, ?string $default = null): ?string
    {
        return $this->headers[strtolower($name)] ?? $default;
    }

    public function server(): array
    {
        return $this->server;
    }

    public function clientIp(): ?string
    {
        $ip = trim((string) ($this->server['REMOTE_ADDR'] ?? ''));

        return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : null;
    }

    public function malformedJsonError(): ?string
    {
        return $this->malformedJsonError;
    }
}
