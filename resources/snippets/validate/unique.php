<?php

global $datian;

if ($datian['request']['method'] === 'GET') {
    return;
}

if (!isset($datian['snippet']['value']) || trim((string) $datian['snippet']['value']) === '') {
    return;
}

$table = $datian['snippet']['args']['table'] ?? '';
$column = $datian['snippet']['args']['column'] ?? $datian['snippet']['key'];

if ($table === '' || $column === '') {
    return;
}

$excludeId = intval($datian['snippet']['args']['exclude_id'] ?? 0);
$sql = 'SELECT id FROM `' . sql_escape($table) . '` WHERE `' . sql_escape($column) . '` = "' . sql_escape((string) $datian['snippet']['value']) . '"';
if ($excludeId > 0) {
    $sql .= ' AND id != ' . $excludeId;
}
$sql .= ' LIMIT 1;';

$rows = sql_get($sql);
if (!empty($rows)) {
    $datian['response']['status'] = intval($datian['snippet']['args']['status'] ?? 409);
    warning($datian['snippet']['args']['message'] ?? ($datian['snippet']['key'] . ' bereits vergeben'));
    $datian['snippet']['data']['_serve_stop'] = true;
}

?>
