<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Support\Http\Request;
use App\Support\Http\Response;
use App\Support\View;

final class HomeController
{
    public function index(Request $request, array $parameters = []): Response
    {
        $view = new View(dirname(__DIR__, 2) . '/resources/views');
        $body = $view->render('home', [
            'appName' => $_ENV['APP_NAME'] ?? 'Sales Intelligence System',
        ]);

        return Response::html($body);
    }
}
