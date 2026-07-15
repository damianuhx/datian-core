<?php

/**
 * Snippet: validate/required
 * Ebene: feld-validation
 * Zweck: Prueft eine einzelne Variable auf vorhanden/nicht leer.
 * Args: status, message.
 * Status: aktiv.
 */

global $datian;

if ($datian['request']['method'] === 'GET') {
    return;
}

$isMissing = !isset($datian['snippet']['value']);
if (!$isMissing && is_string($datian['snippet']['value'])) {
    $isMissing = trim($datian['snippet']['value']) === '';
}

if ($isMissing) {
    $datian['response']['status'] = intval($datian['snippet']['args']['status'] ?? 400);
    warning($datian['snippet']['args']['message'] ?? ($datian['snippet']['key'] . ' fehlt'));
    $datian['snippet']['data']['_serve_stop'] = true;
}

?>
