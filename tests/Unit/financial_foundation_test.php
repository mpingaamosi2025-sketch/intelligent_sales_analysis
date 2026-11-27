<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';
require_once dirname(__DIR__, 2) . '/config/bootstrap.php';

use App\Support\Money\DiscountAllocator;
use App\Support\Money\TzsMoney;

$passed = 0;
$failed = 0;

$assert = static function (bool $condition, string $name) use (&$passed, &$failed): void {
    if ($condition) {
        echo "PASS: {$name}\n";
        $passed++;
    } else {
        echo "FAIL: {$name}\n";
        $failed++;
    }
};

$assert(TzsMoney::toMinorUnits('100') === '10000', 'Whole TZS converts to cents');
$assert(TzsMoney::toMinorUnits('10.5') === '1050', 'One-digit TZS fraction is padded');
$assert(TzsMoney::toMinorUnits('10.50') === '1050', 'Two-digit TZS fraction converts exactly');
$assert(TzsMoney::formatMinorUnits('1050') === '10.50', 'Minor units format as TZS');

$excessScaleRejected = false;
try {
    TzsMoney::toMinorUnits('10.501');
} catch (InvalidArgumentException) {
    $excessScaleRejected = true;
}
$assert($excessScaleRejected, 'More than two decimal places are rejected');

$allocator = new DiscountAllocator();
$allocation = $allocator->allocate('2', [
    ['sale_item_id' => 1, 'line_subtotal_minor' => '1'],
    ['sale_item_id' => 2, 'line_subtotal_minor' => '1'],
    ['sale_item_id' => 3, 'line_subtotal_minor' => '1'],
    ['sale_item_id' => 4, 'line_subtotal_minor' => '1'],
]);
$assert(
    $allocation === [1 => '1', 2 => '1', 3 => '0', 4 => '0'],
    'Largest-remainder equal remainders use sale-item tie-break'
);

$proportional = $allocator->allocate('300000', [
    ['sale_item_id' => 10, 'line_subtotal_minor' => '1000000'],
    ['sale_item_id' => 11, 'line_subtotal_minor' => '2000000'],
]);
$assert(
    $proportional === [10 => '100000', 11 => '200000'],
    'Proportional largest-remainder allocation reconciles'
);

$nearFull = $allocator->allocate('999999999999998', [
    ['sale_item_id' => 20, 'line_subtotal_minor' => '999999999999999'],
]);
$assert(
    $nearFull === [20 => '999999999999998'],
    'DECIMAL(15,2) maximum-scale arithmetic remains exact'
);

$overDiscountRejected = false;
try {
    $allocator->allocate('101', [
        ['sale_item_id' => 30, 'line_subtotal_minor' => '100'],
    ]);
} catch (InvalidArgumentException) {
    $overDiscountRejected = true;
}
$assert($overDiscountRejected, 'Discount greater than subtotal is rejected');

echo "\nRESULT: {$passed} passed, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);
