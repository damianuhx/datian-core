<?php

global $datian;

if ($datian['request']['method'] === 'GET') {
    return;
}

$datian['snippet']['value'] = (string) $datian['snippet']['value'];

?>
