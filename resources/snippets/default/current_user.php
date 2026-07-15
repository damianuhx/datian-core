<?php

/**
 * Snippet: default/current_user
 * Ebene: feld-default
 * Zweck: Setzt den aktuellen User als Datian-ID-Referenz.
 * Args: keine.
 * Status: aktiv.
 */

global $datian;

if ($datian['request']['method'] === 'GET') {
    return;
}

if (isset($datian['request']['user']['id'])) {
    $datian['snippet']['value'] = ['id' => intval($datian['request']['user']['id'])];
}

?>
