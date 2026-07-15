<?php
global $datian;
$datian['snippet']['value'] = password_hash($datian['snippet']['value'], PASSWORD_DEFAULT);
?>
