<?php

/**
 * Snippet: validate/enum
 * Ebene: feld-validation
 * Zweck: Prueft eine einzelne Variable gegen eine feste Liste erlaubter Werte.
 * Args: values, status, message.
 * Status: aktiv.
 */

global $datian;

if ($datian['request']['method'] === 'GET') {
    return;
}

$allowed = is_array($datian['snippet']['args']['values'] ?? null) ? $datian['snippet']['args']['values'] : [];
if (empty($allowed)) {
    return;
}

if (!in_array($datian['snippet']['value'], $allowed, true)) {
    $datian['response']['status'] = intval($datian['snippet']['args']['status'] ?? 400);
    warning($datian['snippet']['args']['message'] ?? ($datian['snippet']['key'] . ' ungültig'));
    $datian['snippet']['data']['_serve_stop'] = true;
}

?>
