<?php

global $datian;

if ($datian['request']['method'] === 'GET') {
    return;
}

if (!isset($datian['snippet']['value']) || $datian['snippet']['value'] === '') {
    $datian['snippet']['value'] = $datian['snippet']['args'];
}

?>
