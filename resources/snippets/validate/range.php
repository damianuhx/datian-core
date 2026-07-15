<?php
global $datian;
if ($datian['snippet']['value'] > $datian['snippet']['args']['max']){
    $datian['snippet']['value'] = $datian['snippet']['args']['max'];
    inf('Value '.$datian['snippet']['key'].' was too high and set to '.$datian['snippet']['value'].'.');
}
if ($datian['snippet']['value'] < $datian['snippet']['args']['min']){
    $datian['snippet']['value'] = $datian['snippet']['args']['min'];
    inf('Value '.$datian['snippet']['key'].' was too high and set to '.$datian['snippet']['value'].'.');
}
?>
