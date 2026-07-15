<?php

/**
 * Snippet: serve/validate_context_fields
 * Ebene: serve-hook
 * Zweck: Normalisiert Request-Felder, prueft Required/Enum-Regeln, fuehrt Owner-Lookups aus und schreibt Werte in serve.context.
 * Args: methods, fields[*].source/sources, type, required, default, values, lookup, context, write, target.
 * Status: aktiv.
 */

global $datian;

$serveHelper = datian_resolve_file('snippets', 'helpers/serve.php');
if ($serveHelper !== null) {
    include_once $serveHelper;
}

if (!empty($datian['serve']['context']['stop']) || !empty($datian['serve']['context']['handled'])) {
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

$requestData = serve_request_data($datian['serve']['data']);
$fields = is_array($datian['serve']['arguments']['fields'] ?? null)
    ? $datian['serve']['arguments']['fields']
    : [];

foreach ($fields as $field => $config) {
    if (is_int($field)) {
        $field = $config;
        $config = [];
    }
    if (!is_string($field) || $field === '') {
        continue;
    }
    if (!is_array($config)) {
        $config = [];
    }

    $sources = $config['sources'] ?? ($config['source'] ?? [$field]);
    if (!is_array($sources)) {
        $sources = [$sources];
    }

    $found = false;
    $rawValue = null;
    foreach ($sources as $source) {
        $sourceKey = trim((string) $source);
        if ($sourceKey !== '' && array_key_exists($sourceKey, $requestData)) {
            $rawValue = $requestData[$sourceKey];
            $found = true;
            break;
        }
    }

    if (!$found && array_key_exists('default', $config)) {
        $rawValue = $config['default'];
        $found = true;
    }

    $type = strtolower(trim((string) ($config['type'] ?? 'string')));
    $value = $rawValue;
    $isEmpty = !$found;

    if ($found) {
        if ($type === 'int' || $type === 'integer') {
            $value = intval($rawValue);
            $isEmpty = empty($config['allow_zero']) ? $value <= 0 : $value < 0;
        } elseif ($type === 'enum') {
            $allowed = is_array($config['values'] ?? null) ? $config['values'] : [];
            if (trim((string) $rawValue) === '') {
                $value = null;
                $isEmpty = true;
            } else {
                $value = serve_normalize_enum($rawValue, $allowed);
                if ($value === null) {
                    serve_fail(
                        $datian['serve']['context'],
                        $datian['serve']['response'],
                        intval($config['status'] ?? 400),
                        $config['message'] ?? ($field . ' ungueltig')
                    );
                    return;
                }
                $isEmpty = false;
            }
        } else {
            $value = trim((string) $rawValue);
            $isEmpty = $value === '';
        }
    }

    if ($isEmpty) {
        if (!empty($config['required'])) {
            serve_fail(
                $datian['serve']['context'],
                $datian['serve']['response'],
                intval($config['required_status'] ?? 400),
                $config['required_message'] ?? ($field . ' fehlt')
            );
            return;
        }
        continue;
    }

    if ($type === 'enum') {
        $allowed = is_array($config['values'] ?? null) ? $config['values'] : [];
        if (empty($allowed) || !in_array($value, $allowed, true)) {
            serve_fail(
                $datian['serve']['context'],
                $datian['serve']['response'],
                intval($config['status'] ?? 400),
                $config['message'] ?? ($field . ' ungueltig')
            );
            return;
        }
    }

    $lookup = is_array($config['lookup'] ?? null) ? $config['lookup'] : null;
    if ($lookup) {
        $table = trim((string) ($lookup['table'] ?? ''));
        $ownerColumn = $lookup['owner'] ?? 'user';
        $mode = strtolower(trim((string) ($lookup['mode'] ?? 'id')));
        $select = (string) ($lookup['select'] ?? 'id');
        $foundRow = null;

        if ($table !== '') {
            if ($mode === 'value' || $mode === 'column') {
                $column = trim((string) ($lookup['column'] ?? $field));
                if ($column !== '') {
                    $lookupType = $lookup['type'] ?? $type;
                    $foundRow = serve_find_owned_values(
                        $table,
                        [$column => ['value' => $value, 'type' => $lookupType]],
                        $select,
                        $ownerColumn
                    );
                }
            } else {
                $foundRow = serve_find_owned_id($table, $value, $select, $ownerColumn);
            }
        }

        if (!$foundRow) {
            serve_fail(
                $datian['serve']['context'],
                $datian['serve']['response'],
                intval($lookup['status'] ?? ($config['lookup_status'] ?? 404)),
                $lookup['message'] ?? ($config['lookup_message'] ?? ($field . ' nicht gefunden'))
            );
            return;
        }

        $lookupContext = trim((string) ($lookup['context'] ?? ''));
        if ($lookupContext !== '') {
            $datian['serve']['context'][$lookupContext] = $foundRow;
        }
    }

    $contextKey = trim((string) ($config['context'] ?? $field));
    if ($contextKey !== '') {
        $datian['serve']['context'][$contextKey] = $value;
    }

    $targetKey = trim((string) ($config['target'] ?? ''));
    if (!empty($config['write']) && $targetKey !== '') {
        $datian['serve']['data'][$targetKey] = $value;
    }
}

?>
