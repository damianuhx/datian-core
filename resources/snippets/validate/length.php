<?php
global $datian;
if ($datian['snippet']['value'] && strlen($datian['snippet']['value']) > $datian['snippet']['args']){
    warning('String '.$datian['snippet']['value'].' is longer than '.$datian['snippet']['args'].'. ');
}
?>
