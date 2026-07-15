<?php

/**
 * Snippet: serve/delete_cascade
 * Ebene: serve-hook
 * Zweck: Fuehrt bei DELETE definierte Folgeaktionen auf abhaengigen Tabellen aus.
 * Args: serve_key/source_table, steps[*].table, field, owner, action(delete|set_null).
 * Status: aktiv.
 */

global $datian;

if (!empty($datian['serve']['context']['stop']) || ($datian['serve']['context']['method'] ?? null) !== 'DELETE') {
    return;
}

$serveKey = trim((string) ($datian['serve']['arguments']['serve_key'] ?? ''));
if ($serveKey === '') {
    $table = trim((string) ($datian['serve']['arguments']['source_table'] ?? ''));
    $serveKey = $table !== '' ? ($table . '_id') : '';
}
if ($serveKey === '') {
    return;
}

$sourceId = intval($datian['serve']['context'][$serveKey] ?? 0);
if ($sourceId <= 0) {
    return;
}

foreach ($datian['serve']['arguments']['steps'] ?? [] as $step) {
    if (!is_array($step)) {
        continue;
    }

    $table = trim((string) ($step['table'] ?? ''));
    $field = trim((string) ($step['field'] ?? ''));
    if ($table === '' || $field === '') {
        continue;
    }

    $ownerColumn = $step['owner'] ?? 'user';
    $where =
        '`' .
        sql_escape($field) .
        '` = ' .
        $sourceId;
    if ($ownerColumn !== false && $ownerColumn !== '') {
        $where .=
            ' AND `' .
            sql_escape((string) $ownerColumn) .
            '` = ' .
            intval($datian['request']['user']['id'] ?? 0);
    }

    $action = $step['action'] ?? 'delete';
    if ($action === 'set_null') {
        sql_set(
            'UPDATE `' .
                sql_escape($table) .
                '` SET `' .
                sql_escape($field) .
                '` = null WHERE ' .
                $where .
                ';'
        );
    } else {
        sql_set(
            'DELETE FROM `' .
                sql_escape($table) .
                '` WHERE ' .
                $where .
                ';'
        );
    }
}

?>
