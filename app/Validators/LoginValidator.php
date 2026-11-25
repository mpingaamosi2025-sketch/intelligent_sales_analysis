<?php

declare(strict_types=1);

namespace App\Validators;

final class LoginValidator
{
    public function validate(array $input): array
    {
        $errors = [];
        $email = is_string($input['email'] ?? null)
            ? mb_strtolower(trim((string) $input['email']), 'UTF-8')
            : '';
        $password = is_string($input['password'] ?? null)
            ? (string) $input['password']
            : '';

        if ($email === '' || mb_strlen($email) > 190 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Enter a valid email address.';
        }
        if ($password === '' || strlen($password) > 1024) {
            $errors['password'] = 'Enter your password.';
        }

        return [$errors, $email, $password];
    }
}
