<?php

include_once dirname(__DIR__) . '/context.php';

$datian = [
    'config' => [
        'paths' => ['project' => dirname(__DIR__) . '/skeleton'],
    ],
];
datian_bootstrap();
datian_configure_paths(dirname(__DIR__) . '/skeleton');

function assert_path_test($condition, $message)
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

assert_path_test(datian_path('project') === dirname(__DIR__) . '/skeleton', 'Projektpfad ist falsch.');
assert_path_test(datian_resolve_file('models', 'product.php') !== null, 'App-Modell wurde nicht gefunden.');
assert_path_test(
    str_contains((string) datian_resolve_file('snippets', 'validate/required.php'), '/resources/snippets/'),
    'Core-Snippet-Fallback wurde nicht gefunden.'
);
assert_path_test(datian_resolve_file('routes', '../context.php') === null, 'Path Traversal wurde nicht blockiert.');

fwrite(STDOUT, "path_resolution_test: ok\n");
