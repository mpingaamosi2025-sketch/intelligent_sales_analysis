<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Support\Http\Request;
use App\Support\Http\Response;

interface MiddlewareInterface
{
    public function handle(Request $request, callable $next): Response;
}
