<?php

chdir(__DIR__);
$datian = [
    'config' => [
        'paths' => ['project' => __DIR__],
    ],
];

$composerCore = __DIR__ . '/vendor/damianuhx/datian-core/start.php';
$checkoutCore = __DIR__ . '/datian-core/start.php';
$coreStart = is_readable($composerCore) ? $composerCore : $checkoutCore;
if (!is_readable($coreStart)) {
    http_response_code(500);
    exit('Datian Core wurde nicht gefunden.');
}

require $coreStart;

?>
