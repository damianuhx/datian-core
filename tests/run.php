<?php

$tests = [
    __DIR__ . '/path_resolution_test.php',
    __DIR__ . '/export2svelte_test.php',
    __DIR__ . '/serve_write_helpers_test.php',
    __DIR__ . '/owned_validation_test.php',
    __DIR__ . '/model_loading_test.php',
];

foreach ($tests as $test) {
    $command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($test);
    passthru($command, $status);
    if ($status !== 0) {
        exit($status);
    }
}

fwrite(STDOUT, "datian-core tests: ok\n");
