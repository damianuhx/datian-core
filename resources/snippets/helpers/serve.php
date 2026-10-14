<?php

/**
 * Snippet: helpers/serve
 * Ebene: helper
 * Zweck: Gemeinsame Request-, Lookup-, Schema- und Fehler-Helfer fuer serve-Snippets.
 * Direkt nutzbar: nein; per include_once einbinden.
 * Args: keine.
 * Status: aktiv.
 */

if (!function_exists('serve_fail')) {
    function serve_fail(&$serveContext, &$response, $status, $message, $handled = true, $stop = true)
    {
        $response['status'] = intval($status);
        warning((string) $message);
        if ($handled) {
            $serveContext['handled'] = true;
        }
        if ($stop) {
            $serveContext['stop'] = true;
        }
        return false;
    }
}

if (!function_exists('serve_request_data')) {
    function serve_request_data($data)
    {
        return is_array($data) ? $data : [];
    }
}

if (!function_exists('serve_request_id')) {
    function serve_request_id($requestData, $paras, $key = 'id')
    {
        return $requestData[$key] ?? ($paras[0] ?? null);
    }
}

if (!function_exists('serve_find_owned_row')) {
    function serve_find_owned_row($table, $conditions, $select = 'id', $ownerColumn = 'user')
    {
        global $datian;

        $table = trim((string) $table);
        if ($table === '') {
            return null;
        }

        $where = [];
        foreach ((array) $conditions as $condition) {
            if (is_string($condition) && trim($condition) !== '') {
                $where[] = $condition;
            }
        }
        if ($ownerColumn !== false && $ownerColumn !== '') {
            $where[] = serve_value_condition($ownerColumn, $datian['request']['user']['id'] ?? 0, 'int');
        }
        if (!count($where)) {
            return null;
        }

        $rows = sql_get(
            'SELECT ' .
                (string) $select .
                ' FROM `' .
                sql_escape($table) .
                '` WHERE ' .
                implode(' AND ', $where) .
                ' LIMIT 1;'
        );
        return $rows[0] ?? null;
    }
}

if (!function_exists('serve_find_owned_id')) {
    function serve_find_owned_id($table, $id, $select = 'id', $ownerColumn = 'user')
    {
        return serve_find_owned_row(
            $table,
            [serve_value_condition('id', $id, 'int')],
            $select,
            $ownerColumn
        );
    }
}

if (!function_exists('serve_require_owned_id')) {
    /** Resolve an owned row where the caller already performs its target check. */
    function serve_require_owned_id(&$serveContext, &$response, $requestData, $paras, $table, $select = 'id', $options = [])
    {
        $idKey = trim((string) ($options['id_key'] ?? 'id'));
        $id = serve_request_id(serve_request_data($requestData), $paras, $idKey);
        if (!$id) {
            serve_fail($serveContext, $response, intval($options['missing_status'] ?? 400), $options['missing_message'] ?? 'id fehlt');
            return null;
        }

        $row = serve_find_owned_id($table, $id, $select, $options['owner'] ?? 'user');
        if (!$row) {
            serve_fail($serveContext, $response, intval($options['not_found_status'] ?? 404), $options['not_found_message'] ?? ($table . ' nicht gefunden'));
            return null;
        }
        return $row;
    }
}

if (!function_exists('serve_sql_identifier')) {
    function serve_sql_identifier($name)
    {
        $identifier = trim((string)$name);
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $identifier)) {
            return '';
        }
        return '`' . $identifier . '`';
    }
}

if (!function_exists('serve_condition_eq')) {
    function serve_condition_eq($column, $value, $type = 'string')
    {
        $columnSql = serve_sql_identifier($column);
        if ($columnSql === '') {
            return '';
        }

        if ($type === 'int' || $type === 'integer') {
            return $columnSql . ' = ' . intval($value);
        }
        if ($type === 'bool' || $type === 'boolean') {
            return $columnSql . ' = ' . (intval($value) ? 1 : 0);
        }
        if ($value === null) {
            return $columnSql . ' IS NULL';
        }
        return $columnSql . ' = "' . sql_escape(trim((string)$value)) . '"';
    }
}

if (!function_exists('serve_condition_like')) {
    function serve_condition_like($column, $value)
    {
        $columnSql = serve_sql_identifier($column);
        if ($columnSql === '') {
            return '';
        }
        return $columnSql . ' LIKE "' . sql_escape((string)$value) . '"';
    }
}

if (!function_exists('serve_condition_in_int')) {
    function serve_condition_in_int($column, $values)
    {
        $columnSql = serve_sql_identifier($column);
        if ($columnSql === '') {
            return '';
        }

        $ints = [];
        foreach ((array)$values as $value) {
            $ints[] = intval($value);
        }
        $ints = array_values(array_unique($ints));
        if (!count($ints)) {
            return '1 = 0';
        }

        return $columnSql . ' IN (' . implode(',', $ints) . ')';
    }
}

if (!function_exists('serve_value_condition')) {
    function serve_value_condition($column, $value, $type = 'string')
    {
        $condition = serve_condition_eq($column, $value, $type);
        return $condition !== '' ? $condition : '1 = 0';
    }
}

if (!function_exists('serve_find_owned_values')) {
    function serve_find_owned_values($table, $values, $select = 'id', $ownerColumn = 'user')
    {
        $conditions = [];
        foreach ((array) $values as $column => $config) {
            if (!is_string($column) || $column === '') {
                continue;
            }
            if (is_array($config)) {
                $value = $config['value'] ?? null;
                $type = $config['type'] ?? 'string';
            } else {
                $value = $config;
                $type = 'string';
            }
            $conditions[] = serve_value_condition($column, $value, $type);
        }
        return serve_find_owned_row($table, $conditions, $select, $ownerColumn);
    }
}

if (!function_exists('serve_find_owned_id_or_values')) {
    function serve_find_owned_id_or_values($table, $id, $values, $select = 'id', $ownerColumn = 'user')
    {
        if ($id) {
            return serve_find_owned_id($table, $id, $select, $ownerColumn);
        }
        return serve_find_owned_values($table, $values, $select, $ownerColumn);
    }
}

if (!function_exists('serve_normalize_enum')) {
    function serve_normalize_enum($value, $allowed, $default = null)
    {
        if (($value === null || $value === '') && $default !== null) {
            $value = $default;
        }
        $normalized = strtolower(trim((string) $value));
        if ($normalized === '' || !in_array($normalized, $allowed, true)) {
            return null;
        }
        return $normalized;
    }
}

if (!function_exists('serve_assign_values')) {
    function serve_assign_values(&$serveContext, $values)
    {
        foreach ($values as $key => $value) {
            $serveContext[$key] = $value;
        }
    }
}

if (!function_exists('serve_table_exists')) {
    function serve_table_exists($table)
    {
        static $cache = [];

        $name = trim((string) $table);
        if ($name === '') {
            return false;
        }
        if (array_key_exists($name, $cache)) {
            return $cache[$name];
        }

        $rows = sql_get("SHOW TABLES LIKE '" . sql_escape($name) . "';");
        $cache[$name] = !empty($rows);
        return $cache[$name];
    }
}

if (!function_exists('serve_table_has_column')) {
    function serve_table_has_column($table, $column)
    {
        static $cache = [];

        $tableName = trim((string) $table);
        $columnName = trim((string) $column);
        if ($tableName === '' || $columnName === '') {
            return false;
        }

        $key = $tableName . '.' . $columnName;
        if (array_key_exists($key, $cache)) {
            return $cache[$key];
        }
        if (!serve_table_exists($tableName)) {
            $cache[$key] = false;
            return false;
        }

        $rows = sql_get(
            'SHOW COLUMNS FROM `' . sql_escape($tableName) . '` LIKE "' . sql_escape($columnName) . '";'
        );
        $cache[$key] = !empty($rows);
        return $cache[$key];
    }
}

?>
