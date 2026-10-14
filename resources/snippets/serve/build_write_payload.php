<?php

/**
 * Snippet: serve/build_write_payload
 * Ebene: serve-hook
 * Zweck: Baut fuer PUT/PATCH/DELETE die Datian-Write-Konfiguration und Payload aus Requestdaten.
 * Args: table, serve_key (key or method map), fields[*].request_key/context_key, empty_as_null, empty_trim, default, config.
 * Status: aktiv.
 */

global $datian;

if (!empty($datian['serve']['context']['stop']) || !empty($datian['serve']['context']['handled'])) {
    return;
}

$requestMethod = $datian['serve']['context']['method'] ?? '';
if ($requestMethod === 'POST') {
    return;
}
if ($requestMethod !== 'PUT' && $requestMethod !== 'PATCH' && $requestMethod !== 'DELETE') {
    return;
}

$table = trim((string) ($datian['serve']['arguments']['table'] ?? ''));
if ($table === '') {
    reset($datian['serve']['array']);
    $table = (string) key($datian['serve']['array']);
}
if ($table === '') {
    return;
}

$serveKey = $datian['serve']['arguments']['serve_key'] ?? ($table . '_id');
if (is_array($serveKey)) {
    $serveKey = $serveKey[$requestMethod] ?? ($table . '_id');
}
$serveKey = trim((string) $serveKey);
$id = intval($datian['serve']['context'][$serveKey] ?? 0);
if ($id <= 0) {
    return;
}

if ($requestMethod === 'DELETE') {
    $datian['serve']['array'][$table] = ['id' => []];
    $datian['serve']['data'] = ['id' => $id];
    return;
}

$requestPayload = is_array($datian['serve']['data']) ? $datian['serve']['data'] : [];
$writeConfig = ['id' => [], 'updated_at' => []];
$payload = ['id' => $id];

foreach ($datian['serve']['arguments']['fields'] ?? [] as $field => $options) {
    if (is_int($field)) {
        $field = $options;
        $options = [];
    }
    if (!is_string($field) || $field === '') {
        continue;
    }
    if (!is_array($options)) {
        $options = [];
    }

    if (array_key_exists('context_key', $options)) {
        $contextKey = (string) $options['context_key'];
        if (!array_key_exists($contextKey, $datian['serve']['context']) || $datian['serve']['context'][$contextKey] === null) {
            continue;
        }
        $rawValue = $datian['serve']['context'][$contextKey];
    } else {
        $requestKey = $options['request_key'] ?? $field;
        if (!array_key_exists($requestKey, $requestPayload)) {
            continue;
        }
        $rawValue = $requestPayload[$requestKey];
    }
    if (!empty($options['empty_as_null'])) {
        $trimEmpty = !empty($options['empty_trim']);
        $isEmpty = $rawValue === null || $rawValue === '';
        if (!$isEmpty && $trimEmpty && is_string($rawValue)) {
            $isEmpty = trim($rawValue) === '';
        }
        if ($isEmpty) {
            $writeConfig[$field] = '';
            continue;
        }
    }

    $writeConfig[$field] = $options['config'] ?? [];
    if (array_key_exists('default', $options) && $rawValue === null) {
        $rawValue = $options['default'];
    }
    $payload[$field] = $rawValue;
}

$datian['serve']['array'][$table] = $writeConfig;
$datian['serve']['data'] = $payload;

?>
