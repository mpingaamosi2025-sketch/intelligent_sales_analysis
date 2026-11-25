<?php

declare(strict_types=1);

use App\Controllers\HealthController;
use App\Controllers\HomeController;
use App\Controllers\AuthController;
use App\Support\Routing\Router;

/** @var Router $router */
$router->get('/', [HomeController::class, 'index'], 'home');
$router->get('/health', [HealthController::class, 'index'], 'health');
$router->get('/register', [AuthController::class, 'showRegister'], 'register');
$router->post('/register', [AuthController::class, 'register'], 'register.submit');
$router->get('/login', [AuthController::class, 'showLogin'], 'login');
$router->post('/login', [AuthController::class, 'login'], 'login.submit');
$router->post('/logout', [AuthController::class, 'logout'], 'logout');
$router->get('/dashboard', [AuthController::class, 'dashboard'], 'dashboard');
