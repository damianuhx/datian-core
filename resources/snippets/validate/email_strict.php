<?php

global $datian;

if ($datian['request']['method'] === 'GET') {
    return;
}

$email = trim((string) $datian['snippet']['value']);
if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $datian['response']['status'] = intval($datian['snippet']['args']['status'] ?? 400);
    warning($datian['snippet']['args']['message'] ?? 'email ist ungültig');
    $datian['snippet']['data']['_serve_stop'] = true;
}

?>
