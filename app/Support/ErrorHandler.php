<?php

declare(strict_types=1);

namespace App\Support;

use App\Support\Http\HttpException;
use App\Support\Http\Response;
use Throwable;

final class ErrorHandler
{
    public function __construct(
        private readonly Logger $logger,
        private readonly View $view,
        private readonly bool $debug
    ) {
    }

    public function handle(Throwable $exception): Response
    {
        if ($exception instanceof HttpException) {
            $status = $exception->status();
            $this->logger->warning('HTTP exception.', [
                'status' => $status,
                'exception' => $exception::class,
            ]);
        } else {
            $status = 500;
            $this->logger->error('Uncaught application exception.', [
                'exception' => $exception::class,
                'message' => $this->safeDetail($exception->getMessage()),
            ]);
        }

        $headers = $exception instanceof HttpException
            ? $exception->headers()
            : [];

        $title = match ($status) {
            404 => 'Page not found',
            405 => 'Method not allowed',
            default => $status >= 500 ? 'Server error' : 'Request error',
        };

        $detail = null;
        if ($this->debug && $status >= 500 && !$exception instanceof HttpException) {
            $detail = $this->safeDetail($exception->getMessage());
        } elseif ($exception instanceof HttpException && $this->debug) {
            $detail = $this->safeDetail($exception->getMessage());
        }

        try {
            $body = $this->view->render('error', [
                'title' => $title,
                'status' => $status,
                'detail' => $detail,
            ]);
            return new Response($status, array_merge([
                'Content-Type' => 'text/html; charset=UTF-8',
            ], $headers), $body);
        } catch (Throwable) {
            $message = $status === 404 ? 'Not found.' : 'An error occurred.';
            return new Response($status, array_merge([
                'Content-Type' => 'text/plain; charset=UTF-8',
            ], $headers), $message);
        }
    }

    private function safeDetail(string $message): string
    {
        $message = preg_replace(
            '/(?i)(password|passwd|secret|api[_-]?key|authorization|cookie|session(?:[_-]?id)?|private[_-]?key|dsn)\s*([=:]\s*)[^\s,;]+/',
            '$1$2[REDACTED]',
            $message
        ) ?? $message;
        $message = preg_replace(
            '~(?i)\b(https?|mysql|postgres(?:ql)?):\/\/[^:@\/\s]+:[^@\s\/]+@~',
            '$1://[REDACTED]@',
            $message
        ) ?? $message;
        $message = preg_replace(
            '/(?i)\bbearer\s+[A-Za-z0-9._~+\/=-]+/',
            'Bearer [REDACTED]',
            $message
        ) ?? $message;
        $message = preg_replace(
            '/(?i)\bbearer\s*[=:]\s*(?:bearer\s+)?[A-Za-z0-9._~+\/=-]+/',
            'bearer=[REDACTED]',
            $message
        ) ?? $message;
        $message = preg_replace(
            '/-----BEGIN (?:RSA |EC |OPENSSH |DSA )?PRIVATE KEY-----.*?-----END (?:RSA |EC |OPENSSH |DSA )?PRIVATE KEY-----/s',
            '[PRIVATE KEY REDACTED]',
            $message
        ) ?? $message;
        $message = preg_replace(
            '/(?i)\bsession\s+id\s*[=:]\s*[^\s,;]+/',
            'session id=[REDACTED]',
            $message
        ) ?? $message;
        $message = str_replace(["\r", "\n"], [' ', ' '], $message);

        return mb_substr($message, 0, 500);
    }
}
