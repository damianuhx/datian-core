<?php
global $datian;

if (!is_numeric($datian['snippet']['value'])){
    warning('Variable '.$datian['snippet']['key'].' has value '.$datian['snippet']['value'].' which is not a number.');
}
