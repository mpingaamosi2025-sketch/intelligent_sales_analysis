<?php

declare(strict_types=1);

namespace App\Support\Http;

final class Response
{
    private int $status;
    private array $headers;
    private string $body;
    private bool $sent = false;

    public function __construct(int $status = 200, array $headers = [], string $body = '')
    {
        if ($status < 100 || $status > 599) {
            throw new \InvalidArgumentException('Invalid HTTP status code.');
        }

        foreach ($headers as $name => $value) {
            if (!preg_match('/^[!#$%&\'*+.^_`|~0-9A-Za-z-]+$/', (string) $name)) {
                throw new \InvalidArgumentException('Invalid HTTP header name.');
            }
            if (preg_match("/[\r\n]/", (string) $value) === 1) {
                throw new \InvalidArgumentException('Invalid HTTP header value.');
            }
        }

        $this->status = $status;
        $this->headers = $headers;
        $this->body = $body;
    }

    public static function html(string $body, int $status = 200, array $headers = []): self
    {
        $headers['Content-Type'] = $headers['Content-Type'] ?? 'text/html; charset=UTF-8';
        return new self($status, $headers, $body);
    }

    public static function json(array $data, int $status = 200, array $headers = []): self
    {
        $headers['Content-Type'] = $headers['Content-Type'] ?? 'application/json; charset=UTF-8';
        $body = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (!is_string($body)) {
            $body = '{"error":"Unable to encode JSON response."}';
            $status = 500;
        }

        return new self($status, $headers, $body);
    }

    public static function redirect(string $location, int $status = 302): self
    {
        self::validateRedirect($location);
        return new self($status, [
            'Location' => $location,
            'Content-Type' => 'text/plain; charset=UTF-8',
        ], '');
    }

    private static function validateRedirect(string $location): void
    {
        if ($location === ''
            || preg_match("/[\r\n\0\\\\]/", $location) === 1) {
            throw new \InvalidArgumentException('Invalid redirect destination.');
        }

        if (str_starts_with($location, '//')) {
            throw new \InvalidArgumentException('Protocol-relative redirects are not allowed.');
        }

        $scheme = parse_url($location, PHP_URL_SCHEME);
        if (is_string($scheme)) {
            $scheme = strtolower($scheme);
            if (!in_array($scheme, ['http', 'https'], true)) {
                throw new \InvalidArgumentException('Unsafe redirect scheme.');
            }

            $host = parse_url($location, PHP_URL_HOST);
            $approvedHost = null;
            if (isset($_ENV['APP_URL']) && is_string($_ENV['APP_URL'])) {
                $approvedHost = parse_url($_ENV['APP_URL'], PHP_URL_HOST);
            }
            if (!is_string($host) || ($approvedHost !== null && strcasecmp($host, (string) $approvedHost) !== 0)) {
                throw new \InvalidArgumentException('Redirect host is not approved.');
            }
            $user = parse_url($location, PHP_URL_USER);
            if ($user !== null) {
                throw new \InvalidArgumentException('Redirect credentials are not allowed.');
            }
        }
    }

    public static function empty(int $status = 204, array $headers = []): self
    {
        return new self($status, $headers, '');
    }

    public function status(): int
    {
        return $this->status;
    }

    public function headers(): array
    {
        return $this->headers;
    }

    public function body(): string
    {
        return $this->body;
    }

    public function send(bool $head = false): void
    {
        if ($this->sent) {
            return;
        }

        $this->sent = true;

        if (!headers_sent()) {
            http_response_code($this->status);
            foreach ($this->headers as $name => $value) {
                header($name . ': ' . $value, true);
            }
        }

        if (!$head && !in_array($this->status, [204, 304], true)) {
            echo $this->body;
        }
    }
}
