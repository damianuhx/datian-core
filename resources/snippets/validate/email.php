<?php
global $datian;

if (!isset($datian['snippet']['value']) || trim((string) $datian['snippet']['value']) === '') {
    return;
}

if (!filter_var($datian['snippet']['value'], FILTER_VALIDATE_EMAIL)){
    warning(is_array($datian['snippet']['args']) && isset($datian['snippet']['args']['message']) ? $datian['snippet']['args']['message'] : 'email ist ungültig');
}

?>
