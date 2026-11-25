<?php

declare(strict_types=1);

namespace App\Validators;

final class RegistrationValidator
{
    public function validate(array $input): array
    {
        $errors = [];
        $fullName = is_string($input['full_name'] ?? null) ? trim((string) $input['full_name']) : '';
        $email = is_string($input['email'] ?? null) ? mb_strtolower(trim((string) $input['email']), 'UTF-8') : '';
        $password = is_string($input['password'] ?? null) ? (string) $input['password'] : '';
        $confirmation = is_string($input['password_confirmation'] ?? null)
            ? (string) $input['password_confirmation']
            : '';

        if ($fullName === '' || mb_strlen($fullName) > 150) {
            $errors['full_name'] = 'Enter a name of 150 characters or fewer.';
        }
        if ($email === '' || mb_strlen($email) > 190 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Enter a valid email address.';
        }
        if (strlen($password) < 12 || strlen($password) > 1024) {
            $errors['password'] = 'Use a password between 12 and 1024 characters.';
        }
        if (!preg_match('/[A-Z]/', $password)
            || !preg_match('/[a-z]/', $password)
            || !preg_match('/[0-9]/', $password)) {
            $errors['password'] = 'Password must include uppercase, lowercase, and numeric characters.';
        }
        if (!hash_equals($password, $confirmation)) {
            $errors['password_confirmation'] = 'Password confirmation does not match.';
        }

        return [$errors, [
            'full_name' => $fullName,
            'email' => $email,
        ], $password];
    }
}
