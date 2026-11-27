<?php

declare(strict_types=1);

namespace App\Support\Money;

use InvalidArgumentException;

final class DiscountAllocator
{
    /**
     * @param array<int, array{sale_item_id:int, line_subtotal_minor:string}> $items
     * @return array<int, string>
     */
    public function allocate(string $discountMinor, array $items): array
    {
        if (!preg_match('/^(?:0|[1-9][0-9]*)$/', $discountMinor)) {
            throw new InvalidArgumentException('Invalid discount minor-unit value.');
        }

        if ($items === []) {
            throw new InvalidArgumentException('At least one sale item is required.');
        }

        $discount = gmp_init($discountMinor);
        $sum = gmp_init(0);
        $normalized = [];

        foreach ($items as $item) {
            $saleItemId = $item['sale_item_id'] ?? null;
            $lineSubtotal = $item['line_subtotal_minor'] ?? null;

            if (!is_int($saleItemId) || $saleItemId <= 0) {
                throw new InvalidArgumentException('Invalid sale item ID.');
            }
            if (isset($normalized[$saleItemId])) {
                throw new InvalidArgumentException('Duplicate sale item ID.');
            }
            if (!is_string($lineSubtotal)
                || !preg_match('/^[1-9][0-9]*$/', $lineSubtotal)) {
                throw new InvalidArgumentException(
                    'Sale line subtotal must be positive.'
                );
            }

            $normalized[$saleItemId] = gmp_init($lineSubtotal);
            $sum = gmp_add($sum, $normalized[$saleItemId]);
        }

        if (gmp_cmp($discount, $sum) > 0) {
            throw new InvalidArgumentException(
                'Discount cannot exceed the sale subtotal.'
            );
        }

        $quotients = [];
        $remainders = [];
        $allocated = gmp_init(0);

        foreach ($normalized as $saleItemId => $lineSubtotal) {
            $numerator = gmp_mul($discount, $lineSubtotal);
            [$quotient, $remainder] = gmp_div_qr($numerator, $sum);
            $quotients[$saleItemId] = $quotient;
            $remainders[$saleItemId] = $remainder;
            $allocated = gmp_add($allocated, $quotient);
        }

        $remaining = gmp_sub($discount, $allocated);
        $candidates = array_keys($normalized);
        usort(
            $candidates,
            static function (int $leftId, int $rightId) use ($remainders): int {
                $remainderComparison = gmp_cmp(
                    $remainders[$leftId],
                    $remainders[$rightId]
                );
                if ($remainderComparison !== 0) {
                    return $remainderComparison > 0 ? -1 : 1;
                }
                return $leftId <=> $rightId;
            }
        );

        $remainingCount = gmp_cmp($remaining, 0) === 0
            ? 0
            : (int) gmp_strval($remaining);

        $result = [];
        foreach ($normalized as $saleItemId => $lineSubtotal) {
            $result[$saleItemId] = gmp_strval($quotients[$saleItemId]);
        }

        for ($index = 0; $index < $remainingCount; $index++) {
            $saleItemId = $candidates[$index];
            $result[$saleItemId] = gmp_strval(
                gmp_add($quotients[$saleItemId], 1)
            );
        }

        $totalAllocated = gmp_init(0);
        foreach ($normalized as $saleItemId => $lineSubtotal) {
            $allocation = gmp_init($result[$saleItemId]);
            if (gmp_cmp($allocation, 0) < 0
                || gmp_cmp($allocation, $lineSubtotal) > 0) {
                throw new InvalidArgumentException(
                    'Discount allocation exceeds sale-item bounds.'
                );
            }
            $totalAllocated = gmp_add($totalAllocated, $allocation);
        }

        if (gmp_cmp($totalAllocated, $discount) !== 0) {
            throw new InvalidArgumentException(
                'Discount allocation does not reconcile to the header.'
            );
        }

        return $result;
    }
}
