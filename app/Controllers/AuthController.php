<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Middleware\CsrfMiddleware;
use App\Repositories\UserRepository;
use App\Services\AuthService;
use App\Services\PasswordService;
use App\Support\Http\Request;
use App\Support\Http\Response;
use App\Support\Security\SessionManager;
use App\Support\View;
use App\Validators\LoginValidator;
use App\Validators\RegistrationValidator;

final class AuthController
{
    private SessionManager $sessions;
    private CsrfMiddleware $csrf;
    private AuthService $auth;
    private View $view;

    public function __construct()
    {
        $this->sessions = new SessionManager('/');
        $this->sessions->start();
        $this->csrf = new CsrfMiddleware($this->sessions);
        $this->auth = new AuthService(
            new UserRepository(),
            new PasswordService(),
            $this->sessions
        );
        $this->view = new View(dirname(__DIR__, 2) . '/resources/views');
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
        return Response::html($this->view->render('dashboard/index', [
            'csrfToken' => $this->csrf->token(),
            'user' => $user,
        ]));
    }
}
