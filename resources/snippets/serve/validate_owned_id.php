<?php

/**
 * Snippet: serve/validate_owned_id
 * Ebene: serve-hook
 * Zweck: Prueft eine Request- oder URL-ID gegen den aktuellen User und speichert die ID im serve.context.
 * Args: methods, table, id_key, owner, serve_key, select, context_row, missing_status/message, not_found_status/message.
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
$existing = serve_require_owned_id(
    $datian['serve']['context'],
    $datian['serve']['response'],
    $requestPayload,
    $datian['serve']['paras'],
    $table,
    (string) ($datian['serve']['arguments']['select'] ?? 'id'),
    $datian['serve']['arguments']
);
if (!$existing) {
    return;
}

$serveKey = trim((string) ($datian['serve']['arguments']['serve_key'] ?? ($table . '_id')));
if ($serveKey !== '') {
    $datian['serve']['context'][$serveKey] = intval($id);
}

$rowKey = trim((string) ($datian['serve']['arguments']['context_row'] ?? ''));
if ($rowKey !== '') {
    $datian['serve']['context'][$rowKey] = $existing;
}

?>
