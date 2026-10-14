<?php

// Synthetic queries only: this suite must not connect to an application database.
$serveTestQueries = [];
$serveTestRows = [];

function sql_escape($value) { return addslashes((string) $value); }
function sql_get($query)
{
    global $serveTestQueries, $serveTestRows;
    $serveTestQueries[] = $query;
    return $serveTestRows;
}
function warning($message)
{
    global $datian;
    $datian['response']['warning'] .= $message . ' ';
}
function datian_resolve_file($kind, $path)
{
    return $kind === 'snippets' ? dirname(__DIR__) . '/resources/snippets/' . $path : null;
}

require_once dirname(__DIR__) . '/resources/snippets/helpers/serve.php';

function serve_test_assert($condition, $message)
{
    if (!$condition) throw new RuntimeException($message);
}

function serve_test_reset($method, $arguments = [], $data = [], $context = [], $paras = [])
{
    global $datian, $serveTestQueries, $serveTestRows;
    $serveTestQueries = [];
    $serveTestRows = [];
    $datian = [
        'request' => ['user' => ['id' => 23]],
        'response' => ['status' => 200, 'warning' => ''],
        'serve' => [
            'arguments' => $arguments,
            'data' => $data,
            'paras' => $paras,
            'array' => ['sheet' => ['id' => [], 'name' => []]],
            'context' => array_merge(['method' => $method, 'handled' => false, 'stop' => false], $context),
        ],
    ];
    $datian['serve']['response'] =& $datian['response'];
}

function serve_test_run($snippet)
{
    global $datian;
    include dirname(__DIR__) . '/resources/snippets/serve/' . $snippet . '.php';
}

serve_test_reset('PATCH');
$row = serve_require_owned_id($datian['serve']['context'], $datian['response'], [], [], 'sheet');
serve_test_assert($row === null && !$serveTestQueries, 'A missing ID must fail before any lookup.');
serve_test_assert($datian['response']['status'] === 400 && $datian['response']['warning'] === 'id fehlt ', 'Missing-ID response changed.');
serve_test_assert($datian['serve']['context']['stop'] && $datian['serve']['context']['handled'], 'Failed target checks must stop writes.');

serve_test_reset('PATCH');
$row = serve_require_owned_id($datian['serve']['context'], $datian['response'], ['id' => 17], [18], 'sheet', 'id, `key`');
serve_test_assert($row === null && $datian['response']['status'] === 404, 'An unowned target must remain unavailable.');
serve_test_assert($serveTestQueries === ['SELECT id, `key` FROM `sheet` WHERE `id` = 17 AND `user` = 23 LIMIT 1;'], 'Body-ID precedence or ownership scope changed.');

serve_test_reset('DELETE');
$serveTestRows = [['id' => 18, 'key' => 'original']];
$row = serve_require_owned_id($datian['serve']['context'], $datian['response'], ['target' => null], [18], 'sheet', 'id, `key`', ['id_key' => 'target', 'owner' => 'teacher']);
serve_test_assert($row === $serveTestRows[0] && str_contains($serveTestQueries[0], '`teacher` = 23'), 'URL fallback, selected row or configured owner changed.');
serve_test_assert(!$datian['serve']['context']['handled'] && !$datian['serve']['context']['stop'], 'Successful lookup must leave pipeline flags alone.');

serve_test_reset('PATCH', ['table' => 'sheet', 'missing_status' => 422, 'missing_message' => 'target fehlt']);
serve_test_run('validate_owned_id');
serve_test_assert($datian['response']['status'] === 422 && $datian['response']['warning'] === 'target fehlt ', 'Configured missing-target response changed.');

serve_test_reset('PATCH', ['table' => 'sheet', 'not_found_status' => 403, 'not_found_message' => 'kein Zugriff'], ['id' => 17]);
serve_test_run('validate_owned_id');
serve_test_assert($datian['response']['status'] === 403 && $datian['response']['warning'] === 'kein Zugriff ', 'Configured absent-target response changed.');

serve_test_reset('PUT', [], ['id' => 17]);
$serveTestRows = [['id' => 17]];
serve_test_run('validate_owned_id');
serve_test_assert($datian['serve']['context']['sheet_id'] === 17 && count($serveTestQueries) === 1, 'Default table/context/lookup behavior changed.');

serve_test_reset('PATCH', ['table' => 'sheet', 'select' => 'id, `key`', 'context_row' => 'current', 'serve_key' => 'target_id'], ['id' => 17]);
$serveTestRows = [['id' => 17, 'key' => 'original']];
serve_test_run('validate_owned_id');
serve_test_assert($datian['serve']['context']['current'] === $serveTestRows[0] && $datian['serve']['context']['target_id'] === 17, 'Selected target row was not exposed in the configured context.');

serve_test_reset('GET', [], ['id' => 17]);
serve_test_run('validate_owned_id');
serve_test_assert(!$serveTestQueries && !isset($datian['serve']['context']['sheet_id']), 'Default owned-target hook must not run for GET.');

$defaultFields = [
    'name' => [],
    'description' => ['default' => ''],
    'email' => ['empty_as_null' => true, 'empty_trim' => true],
    'notes' => ['request_key' => 'comment'],
    'missing' => [],
];
serve_test_reset('PATCH', ['fields' => $defaultFields], ['name' => 'Title', 'description' => null, 'email' => '  ', 'comment' => 'Notes'], ['sheet_id' => 17]);
serve_test_run('build_write_payload');
serve_test_assert($datian['serve']['data'] === ['id' => 17, 'name' => 'Title', 'description' => '', 'notes' => 'Notes'], 'Existing request-source/default/null behavior changed.');
serve_test_assert($datian['serve']['array']['sheet']['email'] === '' && !isset($datian['serve']['array']['sheet']['missing']), 'Null clearing or missing-field omission changed.');

$contextFields = [
    'status' => ['context_key' => 'normalized_status'],
    'prompt' => ['context_key' => 'normalized_prompt'],
    'absent' => ['context_key' => 'absent_value'],
    'empty' => ['context_key' => 'empty_value'],
    'zero' => ['context_key' => 'zero_value'],
    'false' => ['context_key' => 'false_value'],
];
serve_test_reset('PATCH', ['fields' => $contextFields], ['status' => 'RAW', 'prompt' => 'RAW', 'absent' => 'RAW'], [
    'sheet_id' => 17, 'normalized_status' => 'published', 'normalized_prompt' => null,
    'empty_value' => '', 'zero_value' => 0, 'false_value' => false,
]);
serve_test_run('build_write_payload');
serve_test_assert($datian['serve']['data'] === ['id' => 17, 'status' => 'published', 'empty' => '', 'zero' => 0, 'false' => false], 'Only non-null present context values may be written; raw request fallback is forbidden.');
serve_test_assert(!array_key_exists('prompt', $datian['serve']['array']['sheet']) && !array_key_exists('absent', $datian['serve']['array']['sheet']), 'Omitted context fields must not enter the write config.');

$methodKeys = ['PUT' => 'update_id', 'DELETE' => 'delete_id'];
serve_test_reset('PUT', ['serve_key' => $methodKeys, 'fields' => ['name']], ['name' => 'Title'], ['sheet_id' => 17, 'update_id' => 18, 'delete_id' => 19]);
serve_test_run('build_write_payload');
serve_test_assert($datian['serve']['data'] === ['id' => 18, 'name' => 'Title'], 'Configured update ID must be used.');
serve_test_reset('DELETE', ['serve_key' => $methodKeys], ['name' => 'ignored'], ['sheet_id' => 17, 'delete_id' => 19]);
serve_test_run('build_write_payload');
serve_test_assert($datian['serve']['data'] === ['id' => 19] && $datian['serve']['array']['sheet'] === ['id' => []], 'DELETE must use its target and remain ID-only.');
serve_test_reset('PATCH', ['serve_key' => $methodKeys, 'fields' => ['name']], ['name' => 'Title'], ['sheet_id' => 17]);
serve_test_run('build_write_payload');
serve_test_assert($datian['serve']['data'] === ['id' => 17, 'name' => 'Title'], 'Unconfigured methods must retain the default context key.');

serve_test_reset('POST', ['serve_key' => $methodKeys, 'fields' => $contextFields], ['name' => 'Original'], ['sheet_id' => 17]);
serve_test_run('build_write_payload');
serve_test_assert($datian['serve']['data'] === ['name' => 'Original'] && $datian['serve']['array']['sheet'] === ['id' => [], 'name' => []], 'POST must keep its existing payload and config.');

fwrite(STDOUT, "serve_write_helpers_test: ok\n");
