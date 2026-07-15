<?php

/**
 * Snippet: default/unique_token
 * Ebene: feld-default
 * Zweck: Generiert einen eindeutigen Token und prueft optional gegen eine Tabellen-Spalte.
 * Args: methods, preserve_existing, lowercase, table, column, length, tries, chars, status, message, runtime_key/global.
 * Status: aktiv.
 */

global $datian;

if ($datian['request']['method'] === 'GET') {
    return;
}

$methods = $datian['snippet']['args']['methods'] ?? null;
if (is_string($methods)) {
    $methods = [$methods];
}
if (is_array($methods) && !in_array($datian['request']['method'], $methods, true)) {
    return;
}

$preserveExisting = !empty($datian['snippet']['args']['preserve_existing']);
$lowercase = !empty($datian['snippet']['args']['lowercase']);
$existingValue = trim((string) ($datian['snippet']['value'] ?? ''));
if ($lowercase) {
    $existingValue = strtolower($existingValue);
}
if ($preserveExisting && $existingValue !== '') {
    $datian['snippet']['value'] = $existingValue;
    return;
}

$table = trim((string) ($datian['snippet']['args']['table'] ?? ''));
$column = trim((string) ($datian['snippet']['args']['column'] ?? $datian['snippet']['key']));
$length = max(1, intval($datian['snippet']['args']['length'] ?? 12));
$maxTries = max(1, intval($datian['snippet']['args']['tries'] ?? 20));
$chars = (string) ($datian['snippet']['args']['chars'] ?? '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ');
if ($chars === '') {
    $chars = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
}

$charLen = strlen($chars) - 1;
$token = null;
for ($i = 0; $i < $maxTries; $i++) {
    $candidate = '';
    try {
        for ($j = 0; $j < $length; $j++) {
            $candidate .= $chars[random_int(0, $charLen)];
        }
    } catch (Exception $e) {
        for ($j = 0; $j < $length; $j++) {
            $candidate .= $chars[rand(0, $charLen)];
        }
    }

    if ($lowercase) {
        $candidate = strtolower($candidate);
    }

    $existing = [];
    if ($table !== '' && $column !== '') {
        $existing = sql_get(
            'SELECT id FROM `' .
                sql_escape($table) .
                '` WHERE `' .
                sql_escape($column) .
                '` = "' .
                sql_escape($candidate) .
                '" LIMIT 1;'
        );
    }
    if (!count($existing)) {
        $token = $candidate;
        break;
    }
}

if (!$token) {
    $datian['response']['status'] = intval($datian['snippet']['args']['status'] ?? 500);
    warning($datian['snippet']['args']['message'] ?? ($datian['snippet']['key'] . ' konnte nicht erstellt werden'));
    $datian['snippet']['data']['_serve_stop'] = true;
    return;
}

$datian['snippet']['value'] = $token;

$runtimeKey = trim((string) ($datian['snippet']['args']['runtime_key'] ?? ($datian['snippet']['args']['global'] ?? '')));
if ($runtimeKey !== '') {
    if (!isset($datian['runtime']['generated']) || !is_array($datian['runtime']['generated'])) {
        $datian['runtime']['generated'] = [];
    }
    $datian['runtime']['generated'][$runtimeKey] = $token;
}

?>
