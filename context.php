<?php

function datian_default_response(): array
{
    return ['message' => '', 'warning' => '', 'debug' => [], 'data' => [], 'log' => []];
}

function datian_normalize_path(string $path): string
{
    $path = str_replace('\\', '/', $path);
    if ($path === '/') {
        return $path;
    }
    return rtrim($path, '/');
}

function datian_configure_paths(?string $projectRoot = null): array
{
    global $datian;

    $configured = is_array($datian['config']['paths'] ?? null) ? $datian['config']['paths'] : [];
    $existing = is_array($datian['paths'] ?? null) ? $datian['paths'] : [];
    $root = $projectRoot
        ?? ($configured['project'] ?? null)
        ?? ($existing['project'] ?? null)
        ?? getcwd();
    $root = datian_normalize_path((string) $root);
    $core = datian_normalize_path(__DIR__);

    $defaults = [
        'project' => $root,
        'core' => $core,
        'env' => $root . '/env.php',
        'settings' => [$root . '/settings'],
        'models' => [$root . '/model'],
        'routes' => [$root . '/routes'],
        'snippets' => [$root . '/snippets', $core . '/resources/snippets'],
        'export' => [$root . '/export2svelte', $core . '/resources/export2svelte'],
        'bootstrap' => $root . '/bootstrap.php',
    ];

    $paths = array_replace($defaults, $existing, $configured);
    foreach (['settings', 'models', 'routes', 'snippets', 'export'] as $key) {
        $values = is_array($paths[$key]) ? $paths[$key] : [$paths[$key]];
        $paths[$key] = [];
        foreach ($values as $value) {
            $value = datian_normalize_path((string) $value);
            if ($value !== '' && !in_array($value, $paths[$key], true)) {
                $paths[$key][] = $value;
            }
        }
    }
    foreach (['project', 'core', 'env', 'bootstrap'] as $key) {
        $paths[$key] = datian_normalize_path((string) $paths[$key]);
    }

    $datian['paths'] = $paths;
    return $paths;
}

function datian_paths(): array
{
    global $datian;
    if (!isset($datian['paths']) || !is_array($datian['paths'])) {
        return datian_configure_paths();
    }
    return $datian['paths'];
}

function datian_path(string $key): string
{
    $value = datian_paths()[$key] ?? '';
    return is_string($value) ? $value : '';
}

function datian_path_roots(string $key): array
{
    $value = datian_paths()[$key] ?? [];
    return is_array($value) ? $value : (is_string($value) && $value !== '' ? [$value] : []);
}

function datian_resolve_file(string $pathKey, string $relative): ?string
{
    $relative = ltrim(str_replace('\\', '/', $relative), '/');
    if ($relative === '' || preg_match('#(?:^|/)\.\.(?:/|$)#', $relative)) {
        return null;
    }
    foreach (datian_path_roots($pathKey) as $root) {
        $candidate = $root . '/' . $relative;
        if (is_readable($candidate) && is_file($candidate)) {
            return $candidate;
        }
    }
    return null;
}

function datian_callback(string $name)
{
    global $datian;
    $callback = $datian['config']['callbacks'][$name] ?? null;
    return is_callable($callback) ? $callback : null;
}

function &datian_bootstrap(): array
{
    global $datian;

    if (!isset($datian) || !is_array($datian)) {
        $datian = [];
    }

    if (!isset($datian['runtime']) || !is_array($datian['runtime'])) {
        $datian['runtime'] = [];
    }
    if (!array_key_exists('microtime', $datian['runtime'])) {
        $datian['runtime']['microtime'] = microtime(true);
    }

    if (!isset($datian['request']) || !is_array($datian['request'])) {
        $datian['request'] = [];
    }
    foreach (['path' => '', 'method' => '', 'data' => [], 'paras' => [], 'user' => []] as $key => $default) {
        if (!array_key_exists($key, $datian['request'])) {
            $datian['request'][$key] = $default;
        }
    }

    if (!isset($datian['response']) || !is_array($datian['response'])) {
        $datian['response'] = datian_default_response();
    }
    foreach (datian_default_response() as $key => $default) {
        if (!array_key_exists($key, $datian['response'])) {
            $datian['response'][$key] = $default;
        }
    }

    if (!isset($datian['registry']) || !is_array($datian['registry'])) {
        $datian['registry'] = [];
    }
    foreach (
        [
            'models' => [],
            'model_to_sql' => [],
            'sql_types' => [],
            'indexes' => [],
            'input' => [],
            'output' => [],
        ] as $key => $default
    ) {
        if (!array_key_exists($key, $datian['registry']) || !is_array($datian['registry'][$key])) {
            $datian['registry'][$key] = $default;
        }
    }

    if (!array_key_exists('config', $datian) || !is_array($datian['config'])) {
        $datian['config'] = [];
    }
    if (!array_key_exists('db', $datian)) {
        $datian['db'] = null;
    }

    if (!isset($datian['snippet']) || !is_array($datian['snippet'])) {
        $datian['snippet'] = [];
    }
    if (!isset($datian['serve']) || !is_array($datian['serve'])) {
        $datian['serve'] = [];
    }

    datian_configure_paths();

    return $datian;
}

?>
