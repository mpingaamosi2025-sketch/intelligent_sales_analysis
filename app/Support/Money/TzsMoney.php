<?php

declare(strict_types=1);

namespace App\Support\Money;

use InvalidArgumentException;

final class TzsMoney
{
    public const SCALE = 2;

    public static function toMinorUnits(string $value): string
    {
        $value = trim($value);

        if (!preg_match('/^(?:0|[1-9][0-9]*)(?:\.[0-9]{1,2})?$/', $value)) {
            throw new InvalidArgumentException(
                'TZS monetary values must contain at most two decimal places.'
            );
        }

        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        $fraction = str_pad($fraction, self::SCALE, '0');

        $minor = ltrim($whole . $fraction, '0');
        $minor = $minor === '' ? '0' : $minor;

        if (strlen($minor) > 15) {
            throw new InvalidArgumentException(
                'TZS monetary value exceeds DECIMAL(15,2).'
            );
        }

        return $minor;
    }

    public static function formatMinorUnits(string $minorUnits): string
    {
        if (!preg_match('/^(?:0|[1-9][0-9]*)$/', $minorUnits)) {
            throw new InvalidArgumentException('Invalid TZS minor-unit value.');
        }

        $minorUnits = str_pad($minorUnits, 3, '0', STR_PAD_LEFT);
        $whole = substr($minorUnits, 0, -self::SCALE);
        $fraction = substr($minorUnits, -self::SCALE);

        return $whole . '.' . $fraction;
    }
}
