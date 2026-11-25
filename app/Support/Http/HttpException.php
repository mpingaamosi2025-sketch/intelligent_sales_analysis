<?php

declare(strict_types=1);

namespace App\Support\Http;

use RuntimeException;

final class HttpException extends RuntimeException
{
    public function __construct(
        private readonly int $httpStatus,
        string $message = '',
        private readonly array $headers = []
    ) {
        parent::__construct($message !== '' ? $message : 'HTTP error');
    }

    public function status(): int
    {
        return $this->httpStatus;
    }

    public function headers(): array
    {
        return $this->headers;
    }
}
