<?php

declare(strict_types=1);

namespace App\Support\Routing;

final class RouteMatch
{
    public function __construct(
        private readonly mixed $handler,
        private readonly array $parameters
    ) {
    }

    public function handler(): mixed
    {
        return $this->handler;
    }

    public function parameters(): array
    {
        return $this->parameters;
    }
}
