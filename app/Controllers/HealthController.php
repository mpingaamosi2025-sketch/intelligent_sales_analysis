<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Support\Http\Request;
use App\Support\Http\Response;

final class HealthController
{
    public function index(Request $request, array $parameters = []): Response
    {
        return Response::json([
            'status' => 'ok',
        ]);
    }
}
