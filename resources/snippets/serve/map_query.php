<?php

/**
 * Snippet: serve/map_query
 * Ebene: serve-hook
 * Zweck: Uebersetzt GET-Queryparameter, ID und User-Scope in Datian-_where- und _append-Konfiguration.
 * Args: table, where, scope, owner, id, id_column, query, default_where, append.
 * Query-Regeln koennen mit where=false reine Steuerparameter abbilden, ohne eine SQL-Bedingung zu erzeugen.
 * Status: aktiv.
 */

global $datian;

$serveHelper = datian_resolve_file('snippets', 'helpers/serve.php');
if ($serveHelper !== null) {
    include_once $serveHelper;
}

if (($datian['serve']['context']['method'] ?? null) !== 'GET' || !empty($datian['serve']['context']['stop'])) {
    return;
}

$table = trim((string) ($datian['serve']['arguments']['table'] ?? ''));
if ($table === '') {
    reset($datian['serve']['array']);
    $table = (string) key($datian['serve']['array']);
}
if ($table === '' || !isset($datian['serve']['array'][$table]) || !is_array($datian['serve']['array'][$table])) {
    return;
}

$where = [];
foreach ($datian['serve']['arguments']['where'] ?? [] as $condition) {
    if (is_string($condition) && trim($condition) !== '') {
        $where[] = $condition;
    }
}

$scope = $datian['serve']['arguments']['scope'] ?? 'user';
$ownerColumn = $datian['serve']['arguments']['owner'] ?? 'user';
$hasId = isset($datian['serve']['paras'][0]) && trim((string) $datian['serve']['paras'][0]) !== '';
$queryConditions = [];
$matchedQueryParams = [];
$queryAppend = null;

foreach ($datian['serve']['arguments']['query'] ?? [] as $param => $config) {
    if (is_int($param)) {
        $param = $config;
        $config = [];
    }
    if (!is_string($param) || $param === '') {
        continue;
    }
    if (is_string($config)) {
        $config = ['type' => $config];
    }
    if (!is_array($config)) {
        $config = [];
    }

    $raw = $_GET[$param] ?? null;
    if ($raw === null || $raw === '' || (is_string($raw) && trim($raw) === '')) {
        continue;
    }

    $matchedQueryParams[] = $param;

    if (array_key_exists('append', $config)) {
        $queryAppend = $config['append'];
    }

    $removeRules = $config['remove_fields_if'] ?? [];
    if (isset($removeRules['fields'])) {
        $removeRules = [$removeRules];
    }
    foreach ($removeRules as $rule) {
        if (!is_array($rule)) {
            continue;
        }
        $ruleParam = (string) ($rule['param'] ?? '');
        if ($ruleParam === '') {
            continue;
        }
        $ruleRaw = $_GET[$ruleParam] ?? null;
        if ($ruleRaw === null) {
            continue;
        }
        if (array_key_exists('equals', $rule) && (string) $ruleRaw !== (string) $rule['equals']) {
            continue;
        }
        foreach ($rule['fields'] ?? [] as $fieldToRemove) {
            if (is_string($fieldToRemove) && $fieldToRemove !== '') {
                unset($datian['serve']['array'][$table][$fieldToRemove]);
            }
        }
    }

    if (array_key_exists('where', $config) && $config['where'] === false) {
        continue;
    }

    $field = trim((string) ($config['field'] ?? $param));
    if ($field === '') {
        continue;
    }

    $type = $config['type'] ?? 'string';
    $condition = serve_condition_eq($field, $raw, $type);
    if ($condition === '') {
        continue;
    }
    $queryConditions[] = $condition;
}

if ($scope !== 'none' && $ownerColumn !== false && $ownerColumn !== '') {
    $scopeToCurrentUser = true;
    if ($scope === 'admin_all') {
        $scopeToCurrentUser =
            !user_is_admin() ||
            (!empty($datian['serve']['arguments']['scope_id_to_user'] ?? true) && $hasId) ||
            (!empty($datian['serve']['arguments']['scope_query_to_user']) && count($matchedQueryParams));
    } elseif ($scope === 'admin_all_even_id') {
        $scopeToCurrentUser = !user_is_admin();
    }

    if ($scopeToCurrentUser) {
        $where[] = serve_value_condition($ownerColumn, $datian['request']['user']['id'] ?? 0, 'int');
    }
}

if (!empty($datian['serve']['arguments']['id'] ?? true) && $hasId) {
    $idColumn = trim((string) ($datian['serve']['arguments']['id_column'] ?? 'id'));
    if ($idColumn !== '') {
        $where[] = serve_value_condition($idColumn, $datian['serve']['paras'][0], 'int');
    }
}

$queryWithId = !empty($datian['serve']['arguments']['query_with_id'] ?? true);
if ((!$hasId || $queryWithId) && count($queryConditions)) {
    foreach ($queryConditions as $condition) {
        $where[] = $condition;
    }
} elseif (!$hasId) {
    foreach ($datian['serve']['arguments']['default_where'] ?? [] as $condition) {
        if (is_string($condition) && trim($condition) !== '') {
            $where[] = $condition;
        }
    }
}

$datian['serve']['array'][$table]['_where'] = $where;

if ($queryAppend !== null && (!$hasId || $queryWithId)) {
    $datian['serve']['array'][$table]['_append'] = is_array($queryAppend) ? $queryAppend : [$queryAppend];
} elseif (array_key_exists('append', $datian['serve']['arguments'])) {
    $append = $datian['serve']['arguments']['append'];
    $datian['serve']['array'][$table]['_append'] = is_array($append) ? $append : [$append];
}

?>
