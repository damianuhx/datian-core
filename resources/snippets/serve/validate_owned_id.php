<?php

/**
 * Snippet: serve/validate_owned_id
 * Ebene: serve-hook
 * Zweck: Prueft eine Request- oder URL-ID gegen den aktuellen User und speichert die ID im serve.context.
 * Args: methods, table, id_key, owner, serve_key, missing_status/message, not_found_status/message.
 * Status: aktiv.
 */

global $datian;

$serveHelper = datian_resolve_file('snippets', 'helpers/serve.php');
if ($serveHelper !== null) {
    include_once $serveHelper;
}

if (!empty($datian['serve']['context']['stop'])) {
    return;
}

$requestMethod = $datian['serve']['context']['method'] ?? '';
$methods = $datian['serve']['arguments']['methods'] ?? ['PUT', 'PATCH', 'DELETE'];
if (is_string($methods)) {
    $methods = [$methods];
}
if (!in_array($requestMethod, $methods, true)) {
    return;
}

$table = trim((string) ($datian['serve']['arguments']['table'] ?? ''));
if ($table === '') {
    reset($datian['serve']['array']);
    $table = (string) key($datian['serve']['array']);
}
if ($table === '') {
    return;
}

$requestPayload = serve_request_data($datian['serve']['data']);
$idKey = trim((string) ($datian['serve']['arguments']['id_key'] ?? 'id'));
$id = serve_request_id($requestPayload, $datian['serve']['paras'], $idKey);
if (!$id) {
    serve_fail(
        $datian['serve']['context'],
        $datian['serve']['response'],
        intval($datian['serve']['arguments']['missing_status'] ?? 400),
        $datian['serve']['arguments']['missing_message'] ?? 'id fehlt'
    );
    return;
}

$ownerColumn = $datian['serve']['arguments']['owner'] ?? 'user';
$existing = serve_find_owned_id($table, $id, 'id', $ownerColumn);
if (!$existing) {
    serve_fail(
        $datian['serve']['context'],
        $datian['serve']['response'],
        intval($datian['serve']['arguments']['not_found_status'] ?? 404),
        $datian['serve']['arguments']['not_found_message'] ?? ($table . ' nicht gefunden')
    );
    return;
}

$serveKey = trim((string) ($datian['serve']['arguments']['serve_key'] ?? ($table . '_id')));
if ($serveKey !== '') {
    $datian['serve']['context'][$serveKey] = intval($id);
}

?>
