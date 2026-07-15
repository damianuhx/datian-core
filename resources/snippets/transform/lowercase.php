<?php

global $datian;

if ($datian['request']['method'] === 'GET') {
    return;
}

$datian['snippet']['value'] = strtolower((string) $datian['snippet']['value']);

?>
