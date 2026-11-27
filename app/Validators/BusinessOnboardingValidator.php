<?php

declare(strict_types=1);

namespace App\Validators;

use DateTimeZone;

final class BusinessOnboardingValidator
{
    private const BUSINESS_TYPES = [
        'PRODUCT_ONLY',
        'SERVICE_ONLY',
        'MIXED',
    ];

    public function validate(array $input): array
    {
        $errors = [];
        $name = $this->stringValue($input, 'business_name');
        $type = $this->stringValue($input, 'business_type');
        $description = $this->stringValue($input, 'business_description');
        $timezone = $this->stringValue($input, 'timezone');
        $contact = $this->stringValue($input, 'contact_information');

        if (array_key_exists('business_description', $input)
            && $input['business_description'] !== null
            && !is_string($input['business_description'])) {
            $errors['business_description'] =
                'Business description must be text.';
        }
        if (array_key_exists('contact_information', $input)
            && $input['contact_information'] !== null
            && !is_string($input['contact_information'])) {
            $errors['contact_information'] =
                'Contact information must be text.';
        }
        if ($name === '' || mb_strlen($name, 'UTF-8') > 180) {
            $errors['business_name'] =
                'Enter a business name of 180 characters or fewer.';
        }
        if (!in_array($type, self::BUSINESS_TYPES, true)) {
            $errors['business_type'] = 'Select a valid business type.';
        }
        if (strlen($description) > 65535) {
            $errors['business_description'] =
                'Business description is too long.';
        }
        if ($timezone === ''
            || strlen($timezone) > 64
            || !$this->isValidTimezone($timezone)) {
            $errors['timezone'] = 'Enter a valid time zone.';
        }
        if (mb_strlen($contact, 'UTF-8') > 255) {
            $errors['contact_information'] =
                'Contact information must be 255 characters or fewer.';
        }

        return [$errors, [
            'business_name' => $name,
            'business_type' => $type,
            'business_description' => $description === ''
                ? null
                : $description,
            'timezone' => $timezone,
            'contact_information' => $contact === '' ? null : $contact,
        ]];
    }

    private function stringValue(array $input, string $key): string
    {
        return is_string($input[$key] ?? null)
            ? trim($input[$key])
            : '';
    }

    private function isValidTimezone(string $timezone): bool
    {
        try {
            new DateTimeZone($timezone);
            return true;
        } catch (\Exception) {
            return false;
        }
    }
}
