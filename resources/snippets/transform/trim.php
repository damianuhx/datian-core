<?php

global $datian;

if ($datian['request']['method'] === 'GET') {
    return;
}

$datian['snippet']['value'] = trim((string) $datian['snippet']['value']);

?>
