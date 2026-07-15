<?php

$projectRoot = getcwd();
foreach (array_slice($argv, 1) as $argument) {
    if (str_starts_with($argument, '--project=')) {
        $projectRoot = trim(substr($argument, strlen('--project=')));
    }
}
$projectRoot = realpath($projectRoot) ?: $projectRoot;
if (!is_dir($projectRoot)) {
    fwrite(STDERR, 'Projektordner nicht gefunden: ' . $projectRoot . "\n");
    exit(2);
}
chdir($projectRoot);

include_once dirname(__DIR__) . '/context.php';
$datian =& datian_bootstrap();
datian_configure_paths($projectRoot);
foreach (datian_path_roots('settings') as $settingsRoot) {
    foreach (glob($settingsRoot . '/*.php') ?: [] as $settingsFile) {
        include_once $settingsFile;
    }
}
datian_configure_paths($projectRoot);
include_once dirname(__DIR__) . '/export2svelte.php';

$export2svelteArtifacts = [];

function serve($array, $methods = ['GET', 'POST', 'PATCH', 'PUT', 'DELETE'], $beforeOrHooks = [], $after = [])
{
    global $datian, $export2svelteArtifacts;
    $artifact = export2svelte($array, $methods, $beforeOrHooks, $after);
    $route = $datian['export2svelte']['route'] ?? $artifact['route'];
    $export2svelteArtifacts[$route] = $artifact;
}

function export2svelte_cli_usage()
{
    return implode("\n", [
        'Usage: php scripts/export2svelte.php [options]',
        '',
        'Options:',
        '  --project=PATH         Datian-Projektordner (Standard: aktueller Ordner)',
        '  --output=PATH          Runtime-Zielordner (Standard: export2svelte/generated)',
        '  --artifacts-output=PATH Ziel für vollständige Verträge und Manifest',
        '  --route=ROUTE[,ROUTE]  Nur bestimmte Routes exportieren',
        '  --stdout               Vollstaendige Artefakte als JSON ausgeben',
        '  --help                 Diese Hilfe anzeigen',
    ]) . "\n";
}

$outputDirectory = 'export2svelte/generated';
$artifactsDirectory = 'export2svelte/generated-contracts';
$requestedRoutes = [];
$stdout = false;

foreach (array_slice($argv, 1) as $argument) {
    if ($argument === '--help' || $argument === '-h') {
        fwrite(STDOUT, export2svelte_cli_usage());
        exit(0);
    }
    if ($argument === '--stdout') {
        $stdout = true;
        continue;
    }
    if (str_starts_with($argument, '--project=')) {
        continue;
    }
    if (str_starts_with($argument, '--output=')) {
        $outputDirectory = trim(substr($argument, strlen('--output=')));
        continue;
    }
    if (str_starts_with($argument, '--artifacts-output=')) {
        $artifactsDirectory = trim(substr($argument, strlen('--artifacts-output=')));
        continue;
    }
    if (str_starts_with($argument, '--route=')) {
        $routes = explode(',', substr($argument, strlen('--route=')));
        foreach ($routes as $route) {
            $route = trim($route, " /\t\n\r\0\x0B");
            if ($route !== '') {
                $requestedRoutes[$route] = true;
            }
        }
        continue;
    }
    fwrite(STDERR, 'Unbekannte Option: ' . $argument . "\n\n" . export2svelte_cli_usage());
    exit(2);
}

$routeFiles = [];
foreach (datian_path_roots('routes') as $routeRoot) {
    if (!is_dir($routeRoot)) {
        continue;
    }
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($routeRoot));
    foreach ($iterator as $file) {
        if (!$file->isFile() || strtolower($file->getExtension()) !== 'php') {
            continue;
        }
        $path = str_replace('\\', '/', $file->getPathname());
        $root = rtrim(str_replace('\\', '/', $routeRoot), '/') . '/';
        $route = preg_replace('/\.php$/', '', substr($path, strlen($root)));
        if ($requestedRoutes && !isset($requestedRoutes[$route])) {
            continue;
        }
        $routeFiles[$route] ??= $path;
    }
}
ksort($routeFiles);

if ($requestedRoutes) {
    $missing = array_diff(array_keys($requestedRoutes), array_keys($routeFiles));
    if ($missing) {
        fwrite(STDERR, 'Route nicht gefunden: ' . implode(', ', $missing) . "\n");
        exit(2);
    }
}

foreach ($routeFiles as $route => $routeFile) {
    $datian['route'] = [];
    $datian['request']['path'] = $route;
    $datian['request']['method'] = 'GET';
    $datian['request']['data'] = [];
    $datian['request']['paras'] = [];
    $datian['response'] = datian_default_response();
    $datian['export2svelte']['route'] = $route;
    include $routeFile;
}

if ($stdout) {
    fwrite(STDOUT, json_encode(
        $export2svelteArtifacts,
        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
    ) . "\n");
    exit(0);
}

if ($outputDirectory === '' || $artifactsDirectory === '') {
    fwrite(STDERR, "Die Zielordner dürfen nicht leer sein.\n");
    exit(2);
}
if (!is_dir($outputDirectory) && !mkdir($outputDirectory, 0775, true) && !is_dir($outputDirectory)) {
    fwrite(STDERR, 'Zielordner konnte nicht erstellt werden: ' . $outputDirectory . "\n");
    exit(1);
}
if (!is_dir($artifactsDirectory) && !mkdir($artifactsDirectory, 0775, true) && !is_dir($artifactsDirectory)) {
    fwrite(STDERR, 'Artefakt-Zielordner konnte nicht erstellt werden: ' . $artifactsDirectory . "\n");
    exit(1);
}

foreach (['*.generated.ts', '*Resource.svelte', '*.schema.json', 'catalog.generated.ts', 'routes.generated.ts', 'agent-catalog.generated.ts', 'runtime.ts', 'index.ts', 'manifest.json'] as $pattern) {
    foreach (glob(rtrim($outputDirectory, '/') . '/' . $pattern) ?: [] as $staleFile) {
        if (is_file($staleFile)) {
            unlink($staleFile);
        }
    }
}
foreach (['*.schema.json', 'catalog.json', 'manifest.json'] as $pattern) {
    foreach (glob(rtrim($artifactsDirectory, '/') . '/' . $pattern) ?: [] as $staleFile) {
        if (is_file($staleFile)) {
            unlink($staleFile);
        }
    }
}

$written = [];
$indexLines = [
    "export * from './runtime';",
    "export * from './routes.generated';",
    "export * from './agent-catalog.generated';",
];
$manifest = ['version' => 1, 'routes' => []];
foreach ($export2svelteArtifacts as $route => $artifact) {
    foreach ($artifact['files'] as $fileName => $source) {
        $target = rtrim($outputDirectory, '/') . '/' . $fileName;
        if (isset($written[$fileName]) && $written[$fileName] !== $source) {
            fwrite(STDERR, 'Dateikollision mit unterschiedlichem Inhalt: ' . $fileName . "\n");
            exit(1);
        }
        if (!isset($written[$fileName])) {
            file_put_contents($target, $source);
            $written[$fileName] = $source;
        }
    }
    $routeName = $artifact['name'];
    $slug = export2svelte_slug($route !== '' ? $route : 'index');
    $indexLines[] = "export * as {$routeName}Route from './{$slug}.generated';";
    $indexLines[] = "export { default as {$routeName}Resource } from './{$routeName}Resource.svelte';";
    $manifest['routes'][$route] = [
        'name' => $routeName,
        'sourceHash' => $artifact['sourceHash'],
        'module' => $slug . '.generated.ts',
        'component' => $routeName . 'Resource.svelte',
        'schema' => $slug . '.schema.json',
        'path' => $artifact['schema']['route']['path'],
        'methods' => $artifact['schema']['route']['methods'],
        'primaryResource' => $artifact['schema']['primaryResource'],
        'warnings' => $artifact['schema']['warnings'],
    ];
    file_put_contents(
        rtrim($artifactsDirectory, '/') . '/' . $slug . '.schema.json',
        json_encode(
            $artifact['schema'],
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
        ) . "\n"
    );
}

file_put_contents(
    rtrim($outputDirectory, '/') . '/routes.generated.ts',
    export2svelte_generate_routes_typescript($export2svelteArtifacts)
);
file_put_contents(
    rtrim($outputDirectory, '/') . '/agent-catalog.generated.ts',
    export2svelte_generate_agent_catalog_typescript($export2svelteArtifacts)
);

file_put_contents(rtrim($outputDirectory, '/') . '/index.ts', implode("\n", $indexLines) . "\n");
file_put_contents(
    rtrim($artifactsDirectory, '/') . '/manifest.json',
    json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n"
);
file_put_contents(
    rtrim($artifactsDirectory, '/') . '/catalog.json',
    export2svelte_generate_catalog_json($export2svelteArtifacts)
);

$warningCount = array_sum(array_map(
    static fn($artifact) => count($artifact['schema']['warnings']),
    $export2svelteArtifacts
));
fwrite(
    STDOUT,
    count($export2svelteArtifacts) . ' Routes nach ' . $outputDirectory .
    ' und Verträge nach ' . $artifactsDirectory .
    ' exportiert; ' . $warningCount . " Warnungen.\n"
);
