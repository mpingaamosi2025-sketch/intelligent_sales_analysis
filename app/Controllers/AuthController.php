<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Middleware\CsrfMiddleware;
use App\Repositories\BusinessOwnershipRepository;
use App\Repositories\BusinessRepository;
use App\Repositories\MembershipRepository;
use App\Repositories\UserRepository;
use App\Services\ApplicationContextService;
use App\Services\AuthService;
use App\Services\BusinessOnboardingService;
use App\Services\BusinessOnboardingUnavailableException;
use App\Services\PasswordService;
use App\Services\TenantAuthorizationService;
use App\Support\Database;
use App\Support\Http\Request;
use App\Support\Http\Response;
use App\Support\Http\HttpException;
use App\Support\Security\SessionManager;
use App\Support\View;
use App\Validators\BusinessOnboardingValidator;
use App\Validators\LoginValidator;
use App\Validators\RegistrationValidator;

final class AuthController
{
    private SessionManager $sessions;
    private CsrfMiddleware $csrf;
    private AuthService $auth;
    private View $view;
    private SessionManager $sessionManager;
    private TenantAuthorizationService $authorization;
    private ApplicationContextService $businessContext;
    private BusinessOnboardingService $businessOnboarding;

    public function __construct()
    {
        $this->sessionManager = new SessionManager('/');
        $this->sessions = $this->sessionManager;
        $this->sessions->start();
        $this->csrf = new CsrfMiddleware($this->sessions);
        $this->auth = new AuthService(
            new UserRepository(),
            new PasswordService(),
            $this->sessions
        );
        $this->view = new View(dirname(__DIR__, 2) . '/resources/views');
        $pdo = Database::connection();
        $memberships = new MembershipRepository($pdo);
        $this->authorization = new TenantAuthorizationService(
            $memberships
        );
        $this->businessContext = new ApplicationContextService(
            $this->sessions,
            $this->authorization
        );
        $this->businessOnboarding = new BusinessOnboardingService(
            $pdo,
            new BusinessRepository($pdo),
            $memberships,
            new BusinessOwnershipRepository($pdo),
            $this->authorization
        );
    }

    public function showRegister(Request $request, array $parameters = []): Response
    {
        $errors = $this->sessions->get('form_errors', []);
        $old = $this->sessions->get('form_old', []);
        $success = $this->sessions->get('flash_success');
        $this->sessions->forget('form_errors');
        $this->sessions->forget('form_old');
        $this->sessions->forget('flash_success');
        return Response::html($this->view->render('auth/register', [
            'csrfToken' => $this->csrf->token(),
            'errors' => $errors,
            'old' => $old,
            'success' => $success,
        ]));
    }

    public function register(Request $request, array $parameters = []): Response
    {
        [$errors, $normalized, $password] = (new RegistrationValidator())->validate($request->body());
        if ($errors !== []) {
            $this->sessions->put('form_errors', $errors);
            $this->sessions->put('form_old', $normalized);
            return Response::redirect('/register', 303);
        }

        [$success, $result] = $this->auth->register(
            $normalized['full_name'],
            $normalized['email'],
            $password
        );
        if (!$success) {
            $this->sessions->put('form_errors', ['email' => (string) $result]);
            $this->sessions->put('form_old', $normalized);
            return Response::redirect('/register', 303);
        }

        $this->sessions->forget('form_errors');
        $this->sessions->forget('form_old');
        $this->sessions->put('flash_success', 'Registration successful. Please log in.');
        return Response::redirect('/login', 303);
    }

    public function showLogin(Request $request, array $parameters = []): Response
    {
        $errors = $this->sessions->get('form_errors', []);
        $old = $this->sessions->get('form_old', []);
        $success = $this->sessions->get('flash_success');
        $this->sessions->forget('form_errors');
        $this->sessions->forget('form_old');
        $this->sessions->forget('flash_success');
        return Response::html($this->view->render('auth/login', [
            'csrfToken' => $this->csrf->token(),
            'errors' => $errors,
            'old' => $old,
            'success' => $success,
        ]));
    }

    public function login(Request $request, array $parameters = []): Response
    {
        [$errors, $email, $password] = (new LoginValidator())->validate($request->body());
        if ($errors !== []) {
            $this->sessions->put('form_errors', $errors);
            $this->sessions->put('form_old', ['email' => $email]);
            return Response::redirect('/login', 303);
        }

        if (!$this->auth->attempt($email, $password)) {
            $this->sessions->put('form_errors', [
                'credentials' => 'The email or password is incorrect.',
            ]);
            $this->sessions->put('form_old', ['email' => $email]);
            return Response::redirect('/login', 303);
        }

        $this->sessions->forget('form_errors');
        $this->sessions->forget('form_old');
        $this->sessions->forget('flash_success');

        $this->sessions->clearSelectedBusiness();
        $businesses = $this->businessContext->activeBusinesses();
        if ($businesses !== []) {
            $this->businessContext->selectBusiness(
                (int) $businesses[0]['business_id']
            );
        }

        $destination = $this->sessions->get('login_return_to', '/dashboard');
        $this->sessions->forget('login_return_to');
        if (!is_string($destination)
            || !str_starts_with($destination, '/')
            || str_starts_with($destination, '//')
            || preg_match('/[\r\n]/', $destination)) {
            $destination = '/dashboard';
        }

        return Response::redirect($destination, 303);
    }

    public function logout(Request $request, array $parameters = []): Response
    {
        $this->auth->logout();
        return Response::redirect('/login', 303);
    }

    public function dashboard(Request $request, array $parameters = []): Response
    {
        $user = $this->auth->user();
        $auth = $this->sessions->authenticatedUser();
        $businesses = $this->businessContext->activeBusinesses();
        $selectedBusinessId = $this->sessions->selectedBusinessId();
        if ($businesses !== [] && $selectedBusinessId === null) {
            $selectedBusinessId = (int) $businesses[0]['business_id'];
            $this->businessContext->selectBusiness($selectedBusinessId);
        }
        $context = $this->businessContext->currentBusiness();
        $selectedBusinessName = $context['business_name'] ?? null;
        $success = $this->sessions->get('flash_success');
        $this->sessions->forget('flash_success');

        return Response::html($this->view->render('dashboard/index', [
            'csrfToken' => $this->csrf->token(),
            'user' => $user,
            'businesses' => $businesses,
            'selectedBusinessId' => $selectedBusinessId,
            'selectedBusinessName' => $selectedBusinessName,
            'appContext' => $context,
            'success' => $success,
            'canViewCatalog' => $this->canAuthorized(
                $auth,
                $selectedBusinessId,
                'OFFERINGS_VIEW'
            ),
            'canViewCustomers' => $this->canAuthorized(
                $auth,
                $selectedBusinessId,
                'CUSTOMERS_VIEW'
            ),
        ]));
    }

    public function switchBusiness(Request $request, array $parameters = []): Response
    {
        $auth = $this->sessions->authenticatedUser();
        $body = $request->body();
        $businessId = filter_var(
            $body['business_id'] ?? null,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );
        if (!is_array($auth) || $businessId === false) {
            throw new HttpException(403, 'Permission denied.');
        }

        $this->businessContext->selectBusiness((int) $businessId);
        return Response::redirect('/dashboard', 303);
    }

    public function showBusinessOnboarding(
        Request $request,
        array $parameters = []
    ): Response {
        $errors = $this->sessions->get('business_form_errors', []);
        $old = $this->sessions->get('business_form_old', []);
        $this->sessions->forget('business_form_errors');
        $this->sessions->forget('business_form_old');

        return Response::html($this->view->render('businesses/onboarding', [
            'csrfToken' => $this->csrf->token(),
            'errors' => $errors,
            'old' => $old,
        ]));
    }

    public function createBusiness(
        Request $request,
        array $parameters = []
    ): Response {
        [$errors, $business] = (new BusinessOnboardingValidator())
            ->validate($request->body());
        if ($errors !== []) {
            $this->sessions->put('business_form_errors', $errors);
            $this->sessions->put('business_form_old', $business);
            return Response::redirect('/businesses/new', 303);
        }

        $auth = $this->sessions->authenticatedUser();
        if ($auth === null) {
            throw new HttpException(403, 'Authentication required.');
        }

        try {
            $businessId = $this->businessOnboarding->createBusinessForOwner(
                (int) $auth['user_id'],
                $business
            );
        } catch (BusinessOnboardingUnavailableException $exception) {
            $this->sessions->put('business_form_errors', [
                '_form' => $exception->getMessage(),
            ]);
            $this->sessions->put('business_form_old', $business);
            return Response::redirect('/businesses/new', 303);
        } catch (\DomainException $exception) {
            throw new HttpException(403, $exception->getMessage());
        }

        $this->businessContext->selectBusiness($businessId);
        $this->sessions->forget('business_form_errors');
        $this->sessions->forget('business_form_old');
        $this->sessions->put(
            'flash_success',
            'Your business and owner access were created successfully.'
        );

        return Response::redirect('/dashboard', 303);
    }

    private function canAuthorized(
        ?array $auth,
        ?int $businessId,
        string $permission
    ): bool {
        return is_array($auth)
            && $businessId !== null
            && $this->authorization->authorize(
                (int) $auth['user_id'],
                $businessId,
                $permission
            ) !== null;
    }
}
