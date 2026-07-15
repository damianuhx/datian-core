<?php

/**
 * Snippet: default/now
 * Ebene: feld-default
 * Zweck: Setzt den aktuellen Zeitstempel im Format Y-m-d H:i:s.
 * Args: keine.
 * Status: aktiv.
 */

global $datian;

if ($datian['request']['method'] === 'GET') {
    return;
}

$datian['snippet']['value'] = date('Y-m-d H:i:s');

?>
