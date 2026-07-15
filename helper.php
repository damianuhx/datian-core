<?php
include_once __DIR__ . '/context.php';
$datian =& datian_bootstrap();

function datian_connect_database()
{
    global $datian;
    if ($datian['db'] instanceof mysqli) {
        return $datian['db'];
    }

    $connector = datian_callback('connect_database');
    $datian['db'] = $connector
        ? $connector($datian)
        : mysqli_connect(DB_HOST, DB_USER, DB_PASSWORD, DB_NAME);
    if ($datian['db'] instanceof mysqli) {
        mysqli_set_charset($datian['db'], 'utf8mb4');
        mysqli_query($datian['db'], "SET time_zone = '+00:00'");
    }
    return $datian['db'];
}

datian_connect_database();

function sql_escape($string) { global $datian; return mysqli_real_escape_string($datian['db'], $string); }

function sql_error()
{
    global $datian;
    if (($datian['response']['status'] ?? 0) < 400) $datian['response']['status'] = 500;
    warning('SQL error: ' . mysqli_error($datian['db']));
}

function sql_set($sql, $return_id = false)
{
    global $datian;
    inf($sql, 'SQL set');
    $result = mysqli_query($datian['db'], $sql);
    if ($result === false) {
        sql_error();
    }
    if ($return_id) {
        return mysqli_insert_id($datian['db']);
    }
    inf($sql, $result);
    return $result;
}

function sql_get($sql)
{
    global $datian;
    inf($sql, 'SQL get');
    $result = mysqli_query($datian['db'], $sql);
    if ($result === false) {
        sql_error();
        return [];
    }
    return mysqli_fetch_all($result, MYSQLI_ASSOC);
}

function get_model($table, $key)
{
    global $datian;
    if (isset($datian['registry']['models'][$table][$key])) return $datian['registry']['models'][$table][$key];
    inf('Model of table ' . $table . ' and key ' . $key . ' not found.');
    return [''];
}

function where2string($where) { return is_array($where) && $where ? ' WHERE ' . implode(' AND ', $where) : ''; }

function append2string($append) { return is_array($append) && $append ? ' ' . implode(' ', array_map('sql_escape', $append)) : ''; }

function normalize_api_timestamps($value, $key = null)
{
    if (is_array($value)) {
        foreach ($value as $childKey => $childValue) {
            $value[$childKey] = normalize_api_timestamps($childValue, is_string($childKey) ? $childKey : null);
        }
        return $value;
    }

    if (!is_string($key) || !is_string($value) ||
        (!str_ends_with($key, '_at') && !str_ends_with($key, 'valid_until'))) {
        return $value;
    }

    $trimmed = trim($value);
    if (!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $trimmed)) {
        return $value;
    }

    return str_replace(' ', 'T', $trimmed) . 'Z';
}

function json($array) 
{
    $array = normalize_api_timestamps($array);
    $options = JSON_UNESCAPED_UNICODE | (defined('JSON_INVALID_UTF8_SUBSTITUTE') ? JSON_INVALID_UTF8_SUBSTITUTE : 0);
    $json = json_encode($array, $options);
    if ($json === false) {
        $json = json_encode(
            ['error' => 'json_encode failed', 'message' => json_last_error_msg()],
            JSON_UNESCAPED_UNICODE
        );
    }
    header('Content-Type: application/json; charset=utf-8');
    echo $json;
}

function request_headers()
{
    foreach (['getallheaders', 'apache_request_headers'] as $function) {
        if (function_exists($function) && is_array($headers = $function())) {
            return $headers;
        }
    }

    $headers = [];
    foreach ($_SERVER as $key => $value) {
        if (!is_string($key)) {
            continue;
        }
        if (str_starts_with($key, 'HTTP_')) {
            $key = substr($key, 5);
        } elseif (!in_array($key, ['CONTENT_TYPE', 'CONTENT_LENGTH', 'CONTENT_MD5'], true)) {
            continue;
        }
        $name = str_replace(' ', '-', ucwords(strtolower(str_replace('_', ' ', $key))));
        $headers[$name] = $value;
    }
    return $headers;
}

function inf($value, $key = '')
{
    if (!DEBUG) {
        return;
    }
    global $datian;
    if (!strlen($key)) {
        $datian['response']['debug'][] = $value;
        return;
    }
    for ($count = 0; array_key_exists($key . '_' . $count, $datian['response']['debug']); $count++);
    $datian['response']['debug'][$key . '_' . $count] = $value;
}

function warning($text, $warning = true) { global $datian; $datian['response'][$warning ? 'warning' : 'message'] .= $text . ' '; }

function get_user()
{
    global $datian;
    $resolver = datian_callback('resolve_user');
    $user = $resolver ? $resolver(request_headers(), $datian) : [];
    return is_array($user) ? $user : [];
}

function user_role_value($userRow) {
    $resolver = datian_callback('user_role');
    if ($resolver) return intval($resolver($userRow));
    if (!is_array($userRow)) return 0;
    $role = $userRow['role'] ?? null;
    return $role === null || $role === '' ? 1 : (int) $role;
}

function user_is_admin() {
    global $datian;
    $resolver = datian_callback('is_admin');
    return $resolver ? (bool) $resolver($datian['request']['user'], $datian) : user_role_value($datian['request']['user']) >= 3;
}

function snippet($snippet, $key, &$data, $args, $lib)
{
    global $datian;
    if (is_numeric($snippet) && is_string($args)) {
        foreach ($lib[$args] ?? [] as $libsnippet => $libargs) {
            snippet($libsnippet, $key, $data, $libargs, $lib);
        }
        return;
    }

    $previousSnippet = $datian['snippet'];
    $datian['snippet'] = ['name' => $snippet, 'key' => $key, 'args' => $args, 'lib' => $lib];
    $datian['snippet']['data'] =& $data;
    $datian['snippet']['value'] =& $data[$key];
    $snippetPath = datian_resolve_file('snippets', $snippet . '.php');
    if ($snippetPath === null) {
        warning('Snippet nicht gefunden: ' . $snippet);
        $datian['snippet'] = $previousSnippet;
        return;
    }
    include $snippetPath;
    $datian['snippet'] = $previousSnippet;
}

function terminate()
{
    global $datian;
    if (DEBUG) {
        $datian['response']['log']['time'] = number_format((microtime(true) - $datian['runtime']['microtime']) * 1000, 0) . 'ms';
        inf(ob_get_contents(), 'output');
    }
    http_response_code($datian['response']['status'] ?? 200);
    ob_end_clean();
    json($datian['response']);
    exit;
}

function random($n)
{
    $characters = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
    $randomString = '';

    for ($i = 0, $max = strlen($characters) - 1; $i < $n; $i++) {
        $randomString .= $characters[rand(0, $max)];
    }
    return $randomString;
}

function serve_normalize_hooks($beforeOrHooks = [], $after = [])
{
    if (is_array($beforeOrHooks) && isset($beforeOrHooks['snippetorder']) && is_array($beforeOrHooks['snippetorder'])) {
        $hooks = $beforeOrHooks['snippetorder'];
    } elseif (is_array($beforeOrHooks) && (isset($beforeOrHooks['before']) || isset($beforeOrHooks['after']))) {
        $hooks = $beforeOrHooks;
    } else {
        $hooks = ['before' => $beforeOrHooks, 'after' => $after];
    }

    foreach (['before', 'after'] as $stage) {
        $hooks[$stage] = $hooks[$stage] ?? [];
        if (!is_array($hooks[$stage])) {
            $hooks[$stage] = [$hooks[$stage]];
        }
    }
    return ['before' => $hooks['before'], 'after' => $hooks['after']];
}

function serve_run_hook($hook, $arguments, &$context)
{
    global $datian;

    if (is_array($hook) && isset($hook['callback'])) {
        $hook = $hook['callback'];
    }
    if (is_callable($hook)) {
        $hook($context, $arguments);
        return;
    }
    if (!is_string($hook) || $hook === '') {
        return;
    }

    $previousServe = $datian['serve'];
    $datian['serve'] = ['arguments' => $arguments];
    $datian['serve']['context'] =& $context;
    foreach (['array', 'data', 'paras', 'response', 'table_array', 'entries'] as $key) {
        if (array_key_exists($key, $context)) {
            $datian['serve'][$key] =& $context[$key];
        }
    }
    $hookPath = datian_resolve_file('snippets', $hook . '.php');
    if ($hookPath === null) {
        warning('Serve-Hook nicht gefunden: ' . $hook);
        $datian['serve'] = $previousServe;
        return;
    }
    include $hookPath;
    $datian['serve'] = $previousServe;
}

function serve_run_hooks($stage, $hooks, &$context)
{
    foreach ($hooks[$stage] ?? [] as $hook => $arguments) {
        if (is_int($hook)) {
            $hook = $arguments;
            $arguments = [];
        }
        serve_run_hook($hook, $arguments, $context);
        if (!empty($context['stop']) || !empty($context['handled'])) {
            break;
        }
    }
}

function serve($array, $methods = ['GET', 'POST', 'PATCH', 'PUT', 'DELETE'], $beforeOrHooks = [], $after = [])
{
    global $datian;

    $serveMode = ($datian['config']['mode'] ?? '') ?: (defined('DATIAN_MODE') ? DATIAN_MODE : getenv('DATIAN_MODE'));
    if (strtolower(trim((string) $serveMode)) === 'export2svelte') {
        require_once __DIR__ . '/export2svelte.php';
        return export2svelte($array, $methods, $beforeOrHooks, $after);
    }

    $request =& $datian['request'];
    $response =& $datian['response'];
    $method =& $request['method'];

    inf($request['data'], 'sent json data');
    $hooks = serve_normalize_hooks($beforeOrHooks, $after);
    $context = [
        'array' => &$array,
        'methods' => $methods,
        'method' => $method,
        'data' => &$request['data'],
        'paras' => &$request['paras'],
        'response' => &$response,
        'handled' => false,
        'stop' => false,
    ];

    serve_run_hooks('before', $hooks, $context);

    if (!$context['handled'] && !$context['stop'] && in_array($method, $methods)) {
        if ($method === 'GET') {
            if (!$request['paras']) {
                $response['data'] = array_merge($response['data'], get($array));
            } else {
                $key = array_key_first($array);
                $idParam = trim((string) ($request['paras'][0] ?? ''));
                if (!preg_match('/^[1-9][0-9]*$/', $idParam)) {
                    $response['status'] = 400;
                    warning('id ungültig');
                    return;
                }
                $array[$key] = array_merge(['_where' => ['id = ' . (int) $idParam]], $array[$key]);
                $response['data'] = array_merge($response['data'], get($array));
                $first = reset($response['data']);
                $response['data'] = $first[0] ?? [];
            }
        } else {
            foreach ($array as $table => $config) {
                set($table, $config, [$request['data']], $method);
            }
        }
    }

    serve_run_hooks('after', $hooks, $context);
}

function all($table, &$array)
{
    global $datian;
    foreach ($datian['registry']['models'][$table] as $key => $value) {
        if (!in_array($value[0], ['id', 'rkey', 'password', 'token']) && !isset($array[$key])) {
            $array[$key] = [];
        }
    }
    unset($array[array_search('all', $array)]);
}

function flag($flag, $array)
{
    foreach ($array as $key => $value) {
        if (is_int($key) && $value == $flag) {
            return true;
        }
    }
    return false;
}
