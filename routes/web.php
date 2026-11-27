<?php

declare(strict_types=1);

use App\Controllers\HealthController;
use App\Controllers\HomeController;
use App\Controllers\AuthController;
use App\Controllers\CatalogController;
use App\Controllers\CustomerController;
use App\Support\Routing\Router;

/** @var Router $router */
$router->get('/', [HomeController::class, 'index'], 'home');
$router->get('/health', [HealthController::class, 'index'], 'health');
$router->get('/register', [AuthController::class, 'showRegister'], 'register');
$router->post('/register', [AuthController::class, 'register'], 'register.submit');
$router->get('/login', [AuthController::class, 'showLogin'], 'login');
$router->post('/login', [AuthController::class, 'login'], 'login.submit');
$router->post('/logout', [AuthController::class, 'logout'], 'logout');
$router->post('/business/select', [AuthController::class, 'switchBusiness'], 'business.select');
$router->get('/businesses/new', [AuthController::class, 'showBusinessOnboarding'], 'businesses.new');
$router->post('/businesses', [AuthController::class, 'createBusiness'], 'businesses.create');
$router->get('/dashboard', [AuthController::class, 'dashboard'], 'dashboard');
$router->get('/catalog', [CatalogController::class, 'index'], 'catalog');
$router->post('/catalog', [CatalogController::class, 'store'], 'catalog.submit');
$router->get('/customers', [CustomerController::class, 'index'], 'customers');
$router->post('/customers', [CustomerController::class, 'store'], 'customers.submit');
