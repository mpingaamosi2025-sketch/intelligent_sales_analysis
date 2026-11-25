<?php

declare(strict_types=1);

$start = microtime(true);

$options = [
    'memory_cost' => 65536,
    'time_cost' => 3,
    'threads' => 1,
];

$testPassword = 'Temporary-Test-Password-2026';

$hash = password_hash(
    $testPassword,
    PASSWORD_ARGON2ID,
    $options
);

$elapsed = microtime(true) - $start;

echo "Algorithm: Argon2id\n";
echo "Hash generated: " . ($hash !== false ? "YES" : "NO") . "\n";
echo "Verification: "
    . (password_verify($testPassword, $hash) ? "PASS" : "FAIL")
    . "\n";
echo "Execution time: " . round($elapsed, 3) . " seconds\n";
