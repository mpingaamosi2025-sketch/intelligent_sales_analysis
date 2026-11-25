<?php

declare(strict_types=1);

namespace App\Support;

final class Logger
{
    private const LEVELS = ['INFO', 'WARNING', 'ERROR'];

    public function __construct(private readonly string $directory)
    {
    }

    public function info(string $message, array $context = []): void
    {
        $this->log('INFO', $message, $context);
    }

    public function warning(string $message, array $context = []): void
    {
        $this->log('WARNING', $message, $context);
    }

    public function error(string $message, array $context = []): void
    {
        $this->log('ERROR', $message, $context);
    }

    private function log(string $level, string $message, array $context): void
    {
        if (!in_array($level, self::LEVELS, true)) {
            return;
        }

        $record = [
            'timestamp' => (new \DateTimeImmutable('now'))->format(DATE_ATOM),
            'level' => $level,
            'message' => $this->redact($message),
            'context' => $this->redact($context),
        ];
        $record['message'] = str_replace(["\r", "\n"], [' ', ' '], (string) $record['message']);

        $line = json_encode($record, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (!is_string($line)) {
            $line = '{"level":"' . $level . '","message":"Log record encoding failed."}';
        }

        try {
            if (!is_dir($this->directory)) {
                @mkdir($this->directory, 0750, true);
            }
            @file_put_contents(
                $this->directory . DIRECTORY_SEPARATOR . 'application.log',
                $line . PHP_EOL,
                FILE_APPEND | LOCK_EX
            );
        } catch (\Throwable) {
            // Logging must not prevent the application from returning a response.
        }
    }

    private function redact(mixed $value): mixed
    {
        if (is_array($value)) {
            $redacted = [];
            foreach ($value as $key => $item) {
                $keyString = strtolower((string) $key);
                if (str_contains($keyString, 'password')
                    || str_contains($keyString, 'secret')
                    || str_contains($keyString, 'token')
                    || str_contains($keyString, 'authorization')
                    || str_contains($keyString, 'cookie')
                    || str_contains($keyString, 'session')
                    || str_contains($keyString, 'api_key')
                    || str_contains($keyString, 'apikey')
                    || str_contains($keyString, 'private_key')
                    || str_contains($keyString, 'dsn')) {
                    $redacted[$key] = '[REDACTED]';
                } else {
                    $redacted[$key] = $this->redact($item);
                }
            }
            return $redacted;
        }

        if (is_string($value)) {
            $value = preg_replace(
                '/(?i)(password|passwd|secret|api[_-]?key|authorization|cookie|session(?:[_-]?id)?|private[_-]?key|dsn)\s*([=:]\s*)[^\s,;]+/',
                '$1$2[REDACTED]',
                $value
            );
            $value = preg_replace(
                '~(?i)\b(https?|mysql|postgres(?:ql)?):\/\/[^:@\/\s]+:[^@\s\/]+@~',
                '$1://[REDACTED]@',
                (string) $value
            );
            $value = preg_replace(
                '/(?i)\bbearer\s+[A-Za-z0-9._~+\/=-]+/',
                'Bearer [REDACTED]',
                (string) $value
            );
            $value = preg_replace(
                '/(?i)\bbearer\s*[=:]\s*(?:bearer\s+)?[A-Za-z0-9._~+\/=-]+/',
                'bearer=[REDACTED]',
                (string) $value
            );
            $value = preg_replace(
                '/-----BEGIN (?:RSA |EC |OPENSSH |DSA )?PRIVATE KEY-----.*?-----END (?:RSA |EC |OPENSSH |DSA )?PRIVATE KEY-----/s',
                '[PRIVATE KEY REDACTED]',
                (string) $value
            );
            $value = preg_replace(
                '/(?i)\bsession\s+id\s*[=:]\s*[^\s,;]+/',
                'session id=[REDACTED]',
                (string) $value
            );
            $value = str_replace(["\r", "\n"], [' ', ' '], (string) $value);
            return is_string($value) ? $value : '[REDACTED]';
        }

        return $value;
    }
}
