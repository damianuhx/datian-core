<?php

/**
 * Snippet: validate/owned_fkey
 * Ebene: feld-validation
 * Zweck: Prueft eine Fremdschluessel-ID gegen den aktuellen User und schreibt sie als Datian-ID-Referenz.
 * Args: table, owner, required, required_status/message, status, message, defer_required_if_empty.
 * Status: aktiv.
 */

global $datian;

if ($datian['request']['method'] === 'GET') {
    return;
}

$raw = is_array($datian['snippet']['value']) ? ($datian['snippet']['value']['id'] ?? null) : $datian['snippet']['value'];
$isEmpty = $raw === null || $raw === '' || intval($raw) <= 0;
$required = !empty($datian['snippet']['args']['required']);

if ($isEmpty) {
    if ($required) {
        $deferField = trim((string) ($datian['snippet']['args']['defer_required_if_empty'] ?? ''));
        if ($deferField !== '') {
            $deferValue = $datian['snippet']['data'][$deferField] ?? null;
            if ($deferValue === null || (is_string($deferValue) && trim($deferValue) === '')) {
                unset($datian['snippet']['data'][$datian['snippet']['key']]);
                return;
            }
        }
        $datian['response']['status'] = intval($datian['snippet']['args']['required_status'] ?? 400);
        warning($datian['snippet']['args']['required_message'] ?? ($datian['snippet']['key'] . ' fehlt'));
        $datian['snippet']['data']['_serve_stop'] = true;
    } else {
        unset($datian['snippet']['data'][$datian['snippet']['key']]);
    }
    return;
}

$table = trim((string) ($datian['snippet']['args']['table'] ?? $datian['snippet']['key']));
$ownerColumn = trim((string) ($datian['snippet']['args']['owner'] ?? 'user'));
$id = intval($raw);
$ownerId = intval($datian['request']['user']['id'] ?? 0);

include_once datian_resolve_file('snippets', 'helpers/serve.php');

// Keep ownership mandatory; an empty table retains its legacy SQL error path.
$conditions = ['id = ' . $id, '`' . sql_escape($ownerColumn) . '` = ' . $ownerId];
$ownedRow = $table === ''
    ? (sql_get('SELECT id FROM `` WHERE ' . implode(' AND ', $conditions) . ' LIMIT 1;')[0] ?? null)
    : serve_find_owned_row($table, $conditions, 'id', false);
if ($ownedRow === null) {
    $datian['response']['status'] = intval($datian['snippet']['args']['status'] ?? 404);
    warning($datian['snippet']['args']['message'] ?? ($datian['snippet']['key'] . ' nicht gefunden'));
    $datian['snippet']['data']['_serve_stop'] = true;
    return;
}

$datian['snippet']['value'] = ['id' => $id];

?>
