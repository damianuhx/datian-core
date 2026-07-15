<?php
    global $datian;

    $sum=0;
    foreach ($datian['snippet']['data'][$datian['snippet']['args']['subtable']] ?? [] as $value2){
        if ($value2[$datian['snippet']['args']['input']]>0)
        {
            $sum+=$value2[$datian['snippet']['args']['input']];
        }
    }    
    $datian['snippet']['data'][$datian['snippet']['args']['output']]=$sum;
?>
