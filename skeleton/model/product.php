<?php

$datian['registry']['models']['product'] = [
    'id' => ['id'],
    'name' => ['word'],
    'price' => ['float'],
    'category' => ['fkey', 'table' => 'category', 'key' => 'id'],
];

?>
