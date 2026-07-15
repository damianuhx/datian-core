<?php

/**
 * Snippet: serve/alias_request_fields
 * Ebene: serve-hook
 * Zweck: Kopiert alternative Request-Feldnamen auf interne Zielfelder, wenn das Zielfeld noch fehlt.
 * Args: methods, fields[target] = source oder source-Liste.
 * Status: aktiv.
 */

global $datian;

if (!empty($datian['serve']['context']['stop']) || !is_array($datian['serve']['data'])) {
    return;
}

$requestMethod = $datian['serve']['context']['method'] ?? '';
$methods = $datian['serve']['arguments']['methods'] ?? null;
if (is_string($methods)) {
    $methods = [$methods];
}
if (is_array($methods) && !in_array($requestMethod, $methods, true)) {
    return;
}

foreach ($datian['serve']['arguments']['fields'] ?? [] as $target => $sources) {
    if (is_int($target)) {
        continue;
    }
    $target = trim((string) $target);
    if ($target === '' || array_key_exists($target, $datian['serve']['data'])) {
        continue;
    }

    if (!is_array($sources)) {
        $sources = [$sources];
    }
    foreach ($sources as $source) {
        $source = trim((string) $source);
        if ($source !== '' && array_key_exists($source, $datian['serve']['data'])) {
            $datian['serve']['data'][$target] = $datian['serve']['data'][$source];
            break;
        }
    }
}

?>
