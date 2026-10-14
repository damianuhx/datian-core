<?php

/**
 * Snippet: validate/owned_key
 * Ebene: feld-validation
 * Zweck: Prueft einen String-Key in einer Tabelle gegen den aktuellen User.
 * Args: table, column, owner, required, required_status/message, status, message.
 * Status: aktiv.
 */

global $datian;

if ($datian['request']['method'] === 'GET') {
    return;
}

$raw = trim((string) $datian['snippet']['value']);
if ($raw === '') {
    if (!empty($datian['snippet']['args']['required'])) {
        $datian['response']['status'] = intval($datian['snippet']['args']['required_status'] ?? 400);
        warning($datian['snippet']['args']['required_message'] ?? ($datian['snippet']['key'] . ' fehlt'));
        $datian['snippet']['data']['_serve_stop'] = true;
    }
    return;
}

$table = trim((string) ($datian['snippet']['args']['table'] ?? ''));
$column = trim((string) ($datian['snippet']['args']['column'] ?? $datian['snippet']['key']));
$ownerColumn = trim((string) ($datian['snippet']['args']['owner'] ?? 'user'));
if ($table === '' || $column === '') {
    return;
}

include_once datian_resolve_file('snippets', 'helpers/serve.php');

// Preserve the original owner/key predicate order and legacy identifier handling.
$ownedRow = serve_find_owned_row($table, [
    '`' . sql_escape($ownerColumn) . '` = ' . intval($datian['request']['user']['id'] ?? 0),
    '`' . sql_escape($column) . '` = "' . sql_escape($raw) . '"',
], 'id', false);
if ($ownedRow === null) {
    $datian['response']['status'] = intval($datian['snippet']['args']['status'] ?? 404);
    warning($datian['snippet']['args']['message'] ?? ($datian['snippet']['key'] . ' nicht gefunden'));
    $datian['snippet']['data']['_serve_stop'] = true;
}

?>
