<?php

require_once dirname(__DIR__) . '/context.php';

function owned_validation_assert($condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

function sql_escape($value): string
{
    return addslashes((string) $value);
}

function sql_get($sql): array
{
    global $ownedQueries, $ownedRows, $ownedReadError;
    $ownedQueries[] = $sql;
    if ($ownedReadError !== null) throw $ownedReadError;
    return $ownedRows;
}

function warning($text): void
{
    global $datian;
    $datian['response']['warning'] .= $text . ' ';
}

function owned_validation_run(
    string $snippet,
    mixed $value,
    array $args = [],
    array $options = []
): array {
    global $datian, $ownedQueries, $ownedRows, $ownedReadError;
    $ownedQueries = [];
    $ownedRows = $options['rows'] ?? [['id' => 23]];
    $ownedReadError = $options['read_error'] ?? null;
    $field = $options['field'] ?? 'target';
    $data = ($options['data'] ?? []) + [$field => $value];
    $datian = [
        'request' => ['method' => $options['method'] ?? 'POST', 'user' => $options['user'] ?? ['id' => 7]],
        'snippet' => ['key' => $field, 'args' => $args],
        'response' => ['status' => 200, 'warning' => 'earlier warning ', 'debug' => ['keep'], 'log' => ['keep']],
    ];
    $datian['snippet']['data'] =& $data;
    $datian['snippet']['value'] =& $data[$field];
    datian_configure_paths(dirname(__DIR__) . '/skeleton');

    $error = null;
    try {
        include dirname(__DIR__) . '/resources/snippets/validate/' . $snippet . '.php';
    } catch (Throwable $caught) {
        $error = $caught;
    }
    owned_validation_assert($datian['response']['debug'] === ['keep'], 'Lookup changed debug output.');
    owned_validation_assert($datian['response']['log'] === ['keep'], 'Lookup changed request logs.');
    return ['data' => $data, 'response' => $datian['response'], 'queries' => $ownedQueries, 'error' => $error];
}

foreach (['owned_fkey', 'owned_key'] as $snippet) {
    $result = owned_validation_run($snippet, ' 23 ', ['table' => 'records', 'required' => true], ['method' => 'GET']);
    owned_validation_assert($result['data'] === ['target' => ' 23 '] && $result['queries'] === [], $snippet . ' must skip GET.');
    owned_validation_assert($result['response']['status'] === 200 && $result['response']['warning'] === 'earlier warning ', $snippet . ' changed GET response.');
}

foreach ([null, '', 0, -1, 'invalid', [], ['id' => null]] as $empty) {
    $result = owned_validation_run('owned_fkey', $empty);
    owned_validation_assert($result['data'] === [] && $result['queries'] === [], 'Optional empty foreign key must be removed without a lookup.');
}

$result = owned_validation_run('owned_fkey', null, ['required' => true, 'required_status' => 422, 'required_message' => 'Choose a target.']);
owned_validation_assert($result['queries'] === [] && $result['data']['_serve_stop'] === true, 'Required foreign key must stop before lookup.');
owned_validation_assert($result['response']['status'] === 422 && $result['response']['warning'] === 'earlier warning Choose a target. ', 'Required foreign key lost configured response.');

foreach ([null, '', '   '] as $deferValue) {
    $result = owned_validation_run('owned_fkey', null, ['required' => true, 'defer_required_if_empty' => 'name'], ['data' => ['name' => $deferValue]]);
    owned_validation_assert($result['data'] === ['name' => $deferValue] && $result['queries'] === [], 'Deferred required foreign key must remove the field.');
    owned_validation_assert($result['response']['status'] === 200, 'Deferred foreign key must not fail.');
}
foreach (['present', 0, false] as $deferValue) {
    $result = owned_validation_run('owned_fkey', null, ['required' => true, 'defer_required_if_empty' => 'name'], ['data' => ['name' => $deferValue]]);
    owned_validation_assert($result['response']['status'] === 400 && $result['data']['_serve_stop'] === true, 'Only null/blank strings may defer required validation.');
}

foreach ([23, '23', ['id' => '23'], '23suffix'] as $value) {
    $result = owned_validation_run('owned_fkey', $value, ['table' => 'records']);
    owned_validation_assert($result['queries'] === ['SELECT id FROM `records` WHERE id = 23 AND `user` = 7 LIMIT 1;'], 'Foreign-key lookup changed SQL or read count.');
    owned_validation_assert($result['data'] === ['target' => ['id' => 23]] && $result['error'] === null, 'Foreign-key normalization changed.');
}

$result = owned_validation_run('owned_fkey', 23, [], ['field' => 'records', 'method' => 'PATCH']);
owned_validation_assert($result['queries'] === ['SELECT id FROM `records` WHERE id = 23 AND `user` = 7 LIMIT 1;'], 'Foreign-key table must still default to the field name.');

$result = owned_validation_run('owned_fkey', 23, ['table' => ' records ', 'owner' => ' teacher-id ']);
owned_validation_assert($result['queries'] === ['SELECT id FROM `records` WHERE id = 23 AND `teacher-id` = 7 LIMIT 1;'], 'Legacy foreign-key identifier handling changed.');

foreach (['', false] as $owner) {
    $result = owned_validation_run('owned_fkey', 23, ['table' => 'records', 'owner' => $owner], ['rows' => []]);
    owned_validation_assert($result['queries'] === ['SELECT id FROM `records` WHERE id = 23 AND `` = 7 LIMIT 1;'], 'Empty/false foreign-key owner must never disable ownership.');
    owned_validation_assert($result['response']['status'] === 404 && $result['data']['_serve_stop'] === true, 'Failed foreign-key ownership must stop writes.');
}

$result = owned_validation_run('owned_fkey', 23, ['table' => ''], ['rows' => []]);
owned_validation_assert($result['queries'] === ['SELECT id FROM `` WHERE id = 23 AND `user` = 7 LIMIT 1;'], 'Explicit empty foreign-key table changed the legacy SQL error path.');

$result = owned_validation_run('owned_fkey', 23, ['table' => 'records'], ['user' => [], 'rows' => []]);
owned_validation_assert($result['queries'] === ['SELECT id FROM `records` WHERE id = 23 AND `user` = 0 LIMIT 1;'], 'Missing user must not remove ownership filtering.');
owned_validation_assert($result['data']['target'] === 23 && $result['response']['warning'] === 'earlier warning target nicht gefunden ', 'Missing foreign key changed response/value behavior.');

foreach ([null, '', '   '] as $empty) {
    $result = owned_validation_run('owned_key', $empty, ['table' => 'records']);
    owned_validation_assert($result['data'] === ['target' => $empty] && $result['queries'] === [], 'Optional empty string key must remain unchanged without a lookup.');
}
$result = owned_validation_run('owned_key', '', ['required' => true, 'required_status' => 422, 'required_message' => 'Key required.']);
owned_validation_assert($result['data']['_serve_stop'] === true && $result['queries'] === [], 'Required key must stop before lookup.');
owned_validation_assert($result['response']['status'] === 422 && $result['response']['warning'] === 'earlier warning Key required. ', 'Required key lost configured response.');

$result = owned_validation_run('owned_key', ' abc ', ['table' => 'records']);
owned_validation_assert($result['queries'] === ['SELECT id FROM `records` WHERE `user` = 7 AND `target` = "abc" LIMIT 1;'], 'String-key lookup changed SQL/read count.');
owned_validation_assert($result['data'] === ['target' => ' abc '] && $result['error'] === null, 'String-key lookup must preserve the original stored value.');

$result = owned_validation_run('owned_key', 'a"b', ['table' => ' records ', 'column' => ' legacy-key ', 'owner' => ' teacher-id ']);
owned_validation_assert($result['queries'] === ['SELECT id FROM `records` WHERE `teacher-id` = 7 AND `legacy-key` = "a\\"b" LIMIT 1;'], 'String-key escaping or legacy identifiers changed.');

foreach (['', false] as $owner) {
    $result = owned_validation_run('owned_key', 'abc', ['table' => 'records', 'owner' => $owner], ['rows' => []]);
    owned_validation_assert($result['queries'] === ['SELECT id FROM `records` WHERE `` = 7 AND `target` = "abc" LIMIT 1;'], 'Empty/false string-key owner must never disable ownership.');
}
foreach ([[], ['table' => ''], ['table' => 'records', 'column' => '']] as $args) {
    $result = owned_validation_run('owned_key', 'abc', $args);
    owned_validation_assert($result['queries'] === [] && $result['data'] === ['target' => 'abc'], 'Missing string-key table/column must skip lookup.');
}

foreach (['owned_fkey' => 23, 'owned_key' => 'abc'] as $snippet => $value) {
    $result = owned_validation_run($snippet, $value, ['table' => 'records', 'status' => 403, 'message' => 'Own target required.'], ['rows' => []]);
    owned_validation_assert(count($result['queries']) === 1 && $result['data']['_serve_stop'] === true, $snippet . ' failure changed read/stop behavior.');
    owned_validation_assert($result['response']['status'] === 403 && $result['response']['warning'] === 'earlier warning Own target required. ', $snippet . ' failure lost configured status or appended warning.');
    $error = new RuntimeException('Synthetic read failure.');
    $result = owned_validation_run($snippet, $value, ['table' => 'records'], ['read_error' => $error]);
    owned_validation_assert($result['error'] === $error && count($result['queries']) === 1, $snippet . ' changed read exception propagation.');
    owned_validation_assert($result['data'] === ['target' => $value] && $result['response']['status'] === 200, $snippet . ' changed state on read exception.');
}

fwrite(STDOUT, "owned_validation_test: ok\n");
