<?php

declare(strict_types=1);

namespace App\Support;

use InvalidArgumentException;

final class View
{
    public function __construct(private readonly string $baseDirectory)
    {
    }

    public function render(string $view, array $data = []): string
    {
        $view = str_replace(['\\', "\0"], '/', $view);
        if (str_contains($view, '..')
            || str_contains($view, "\0")
            || preg_match('/^[A-Za-z]:/', $view) === 1) {
            throw new InvalidArgumentException('Invalid view path.');
        }

        $view = trim($view, '/');
        if ($view === '' || preg_match('/^[A-Za-z0-9._\/-]+$/', $view) !== 1) {
            throw new InvalidArgumentException('Invalid view path.');
        }

        $base = realpath($this->baseDirectory);
        $path = realpath($this->baseDirectory . DIRECTORY_SEPARATOR
            . str_replace('/', DIRECTORY_SEPARATOR, $view) . '.php');

        if ($base === false
            || $path === false
            || !str_starts_with($path, rtrim($base, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR)) {
            throw new InvalidArgumentException('View not found.');
        }

        $escape = static fn(mixed $value): string => htmlspecialchars(
            is_scalar($value) || $value instanceof \Stringable
                ? (string) $value
                : '',
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8'
        );

        extract($data, EXTR_SKIP);
        ob_start();
        include $path;
        return (string) ob_get_clean();
    }

    public static function escape(mixed $value): string
    {
        return htmlspecialchars(
            is_scalar($value) || $value instanceof \Stringable
                ? (string) $value
                : '',
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8'
        );
    }
}
