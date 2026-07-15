<?php

$root = dirname(__DIR__);
$output = sys_get_temp_dir() . '/datian-core-export-' . getmypid();
$runtime = $output . '/runtime';
$contracts = $output . '/contracts';
$command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($root . '/scripts/export2svelte.php') .
    ' --project=' . escapeshellarg($root . '/skeleton') .
    ' --output=' . escapeshellarg($runtime) .
    ' --artifacts-output=' . escapeshellarg($contracts);

exec($command . ' 2>&1', $lines, $status);
if ($status !== 0) {
    throw new RuntimeException("Exporter fehlgeschlagen:\n" . implode("\n", $lines));
}

$manifest = json_decode((string) file_get_contents($contracts . '/manifest.json'), true);
if (!is_array($manifest) || count($manifest['routes'] ?? []) !== 2) {
    throw new RuntimeException('Skeleton-Routes wurden nicht vollständig exportiert.');
}
if (!is_readable($runtime . '/product.generated.ts') || !is_readable($runtime . '/ProductResource.svelte')) {
    throw new RuntimeException('Generierte Produktdateien fehlen.');
}
foreach ($manifest['routes'] as $route) {
    if (!empty($route['warnings'])) {
        throw new RuntimeException('Export enthält Warnungen.');
    }
}

$iterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($output, FilesystemIterator::SKIP_DOTS),
    RecursiveIteratorIterator::CHILD_FIRST
);
foreach ($iterator as $entry) {
    $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
}
rmdir($output);

fwrite(STDOUT, "export2svelte_test: ok\n");
