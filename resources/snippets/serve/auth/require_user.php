<?php

global $datian;

$serveHelper = datian_resolve_file('snippets', 'helpers/serve.php');
if ($serveHelper !== null) {
    include_once $serveHelper;
}

if (!isset($datian['request']['user']['id'])) {
    serve_fail(
        $datian['serve']['context'],
        $datian['serve']['response'],
        intval($datian['serve']['arguments']['status'] ?? 401),
        $datian['serve']['arguments']['message'] ?? 'nicht eingeloggt'
    );
}

?>
