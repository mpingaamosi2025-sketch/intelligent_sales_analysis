<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Repositories\CustomerRepository;
use App\Repositories\MembershipRepository;
use App\Services\ApplicationContextService;
use App\Services\TenantAuthorizationService;
use App\Support\Http\HttpException;
use App\Support\Http\Request;
use App\Support\Http\Response;
use App\Support\Security\SessionManager;
use App\Support\View;

final class CustomerController
{
    private SessionManager $sessions;
    private View $view;
    private CustomerRepository $customers;
    private TenantAuthorizationService $authorization;
    private ApplicationContextService $businessContext;

    public function __construct()
    {
        $this->sessions = new SessionManager('/');
        $this->sessions->start();
        $this->view = new View(dirname(__DIR__, 2) . '/resources/views');
        $this->customers = new CustomerRepository();
        $this->authorization = new TenantAuthorizationService(
            new MembershipRepository()
        );
        $this->businessContext = new ApplicationContextService(
            $this->sessions,
            $this->authorization
        );
    }

    public function index(Request $request, array $parameters = []): Response
    {
        $context = $this->businessContext->requireCurrentBusiness(
            'CUSTOMERS_VIEW'
        );
        $customers = $this->customers->list(
            $context['business_id'],
            (string) $request->query('search')
        );

        return Response::html($this->view->render('customers/index', [
            'title' => 'Customers',
            'csrfToken' => (new \App\Middleware\CsrfMiddleware($this->sessions))->token(),
            'customers' => $customers,
            'search' => (string) $request->query('search'),
            'appContext' => $context,
        ]));
    }

    public function store(Request $request, array $parameters = []): Response
    {
        $context = $this->businessContext->requireCurrentBusiness(
            'CUSTOMERS_MANAGE'
        );
        $body = $request->body();
        $name = trim((string) ($body['customer_name'] ?? ''));
        $email = trim((string) ($body['email'] ?? ''));
        if ($name === ''
            || ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false)) {
            throw new HttpException(422, 'Customer name is required and email must be valid.');
        }

        $this->customers->create($context['business_id'], [
            'customer_name' => $name,
            'phone_number' => trim((string) ($body['phone_number'] ?? '')) ?: null,
            'email' => $email ?: null,
            'notes' => trim((string) ($body['notes'] ?? '')) ?: null,
        ]);

        return Response::redirect('/customers', 303);
    }
}
