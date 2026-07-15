<?php
    global $datian;
    if (isset($datian['snippet']['value']) && gettype($datian['snippet']['value']) !== $datian['snippet']['args']){
        if (!settype($datian['snippet']['value'], $datian['snippet']['args'])){
            warning('Variable '.$datian['snippet']['key'].' could not be set.');
        }
        else{
            warning('Variable '.$datian['snippet']['key'].' was transformed to value '.$datian['snippet']['value'].'.');
        }
    }
?>
