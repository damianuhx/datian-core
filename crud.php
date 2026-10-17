<?php

function crud_include_model($table)
{
    // Model files register into the global $datian, not this function's scope.
    global $datian;
    if (!is_string($table) || !preg_match('/^[A-Za-z0-9_]+$/', $table)) {
        return false;
    }
    $path = datian_resolve_file('models', $table . '.php');
    if ($path === null) {
        return false;
    }
    include_once $path;
    return true;
}

function set($table, $array, $entries, $mode = 'POST')
{
    global $datian;
    crud_include_model($table);

    if (flag('all', $array)) {
        all($table, $array);
    }

    $array['id'] = [];
    $models = [];
    foreach ($array as $key => $_) {
        $models[$key] = get_model($table, $key);
    }

    foreach ($entries as $data) {
        $post = [];
        $id = null;

        if (crud_run_snippets($array['_snippets'] ?? [], $table, $data, $datian['registry']['models'][$table]['_snippets'] ?? [], '_serve_stop')) {
            return;
        }

        foreach ($array as $key => $value) {
            $model = $models[$key];
            $type = $model[0] ?? '';

            if (!is_array($value)) {
                $post[$key] = $value;
            } elseif (!crud_is_meta_key($key)) {
                $lib = $model['snippets'] ?? [];
                if ($type !== 'rkey') {
                    if (crud_run_snippets($model['_snippets'] ?? [], $key, $data, $lib, '_serve_stop')) return;
                    if (crud_run_snippets($value, $key, $data, $lib, '_serve_stop')) return;
                }
                if (crud_run_snippets($datian['registry']['input'][$type] ?? [], $key, $data, $lib, '_serve_stop')) return;

                if ($type === 'id') {
                    if (isset($data[$key])) {
                        if ($mode === 'POST' || $mode === 'PUT') {
                            $post['id'] = $data[$key];
                        } else {
                            $id = $data[$key];
                        }
                    }
                } elseif ($type === 'fkey') {
                    if (isset($data[$key]['id'])) {
                        $post[$key] = $data[$key]['id'];
                    } elseif (isset($data[$key]) && !is_array($data[$key])) {
                        $post[$key] = $data[$key];
                    }
                } elseif ($type === 'position' && isset($data[$key])) {
                    $sql = 'UPDATE `' . $table . '` SET ' . $key . ' = ' . $key . '+1 WHERE ' . $key . ' >= ' . $data[$key];
                    foreach ($model['unique'] ?? [] as $unique) {
                        if (is_array($data[$unique])) {
                            if (isset($data[$unique]['id'])) {
                                $sql .= ' AND ' . $unique . ' = ' . $data[$unique]['id'];
                            } else {
                                $sql .= ' AND ISNULL(' . $unique . ')';
                            }
                        } else {
                            $sql .= ' AND ' . $unique . ' = ' . $data[$unique];
                        }
                    }
                    inf($sql);
                    sql_set($sql);
                    $post[$key] = $data[$key];
                } elseif ($type !== 'rkey' && isset($data[$key])) {
                    $post[$key] = $data[$key];
                } elseif ($type !== 'rkey') {
                    inf($data, 'data');
                    inf($key, 'key');
                }
            }

            if ($type === 'rkey' && isset($data[$key]) && is_array($data[$key]) && is_numeric($id)) {
                $value[$model['key']] = $id;
                set($model['table'], $value, $data[$key], $mode);
            }
        }

        switch ($mode) {
            case 'POST':
            case 'PUT':
                if ($mode === 'POST') {
                    unset($post['id']);
                }
                if (isset($post['id'])) {
                    sql_update($table, $post, $post['id']);
                } else {
                    $datian['response']['data'] = ['id' => sql_create($table, $post)];
                }
                break;
            case 'PATCH':
            case 'DELETE':
                if (is_numeric($id)) {
                    $mode === 'PATCH' ? sql_update($table, $post, $id) : sql_delete($table, $id);
                } else {
                    warning($mode === 'PATCH'
                        ? 'Id is not set. Entry was not updated'
                        : 'Id is not set. Entry was not deleted.');
                }
                break;
        }
    }
}

function crud_is_meta_key($key) { return !is_string($key) || $key === '' || $key[0] === '_' || is_numeric($key); }

function crud_is_snippet_entry($key, $args)
{
    if (is_numeric($key) && is_string($args)) {
        return true;
    }
    if (!is_string($key) || $key === '') {
        return false;
    }
    static $readable = [];
    return $readable[$key] ??= datian_resolve_file('snippets', $key . '.php') !== null;
}

function crud_run_snippets($snippets, $key, &$data, $lib = [], $stopKey = '')
{
    if (!is_array($snippets)) {
        return false;
    }
    foreach ($snippets as $snippet => $args) {
        snippet($snippet, $key, $data, $args, $lib);
        if ($stopKey !== '' && !empty($data[$stopKey])) {
            return true;
        }
    }
    return false;
}

function crud_array_has_read_fields($array)
{
    if (!is_array($array)) {
        return false;
    }
    foreach ($array as $key => $value) {
        if (!crud_is_meta_key($key) && !crud_is_snippet_entry($key, $value)) {
            return true;
        }
    }
    return false;
}

function crud_route_snippets($array)
{
    $snippets = [];
    if (!is_array($array)) {
        return $snippets;
    }
    foreach ($array as $snippet => $args) {
        if (crud_is_snippet_entry($snippet, $args)) {
            $snippets[$snippet] = $args;
        }
    }
    return $snippets;
}

function crud_run_table_hooks($stage, $table, &$array, &$entries)
{
    global $datian;

    $hooks = $array[$stage] ?? [];
    if (!is_array($hooks) || !count($hooks)) {
        return;
    }

    $hookArray = [];
    $hookArray[$table] =& $array;
    $context = [
        'stage' => $stage,
        'table' => $table,
        'method' => $datian['request']['method'] ?? 'GET',
        'stop' => false,
        'array' => &$hookArray,
        'table_array' => &$array,
        'entries' => &$entries,
        'data' => &$datian['request']['data'],
        'paras' => &$datian['request']['paras'],
        'response' => &$datian['response'],
    ];

    serve_run_hooks($stage, [$stage => $hooks], $context);
}

function crud_quote_identifier($identifier) { return '`' . str_replace('`', '``', (string) $identifier) . '`'; }

function crud_column_alias($alias, $column) { return $alias . '__' . $column; }

function crud_column_sql($alias, $column) { return crud_quote_identifier($alias) . '.' . crud_quote_identifier($column); }

function crud_prepare_read_array($table, $array)
{
    global $datian;
    crud_include_model($table);
    if (!is_array($array)) {
        $array = [];
    }
    if (flag('all', $array)) {
        all($table, $array);
    }
    return $array;
}

function crud_add_select(&$plan, $column, $selectAlias = null)
{
    $selectAlias ??= crud_column_alias($plan['alias'], $column);
    $plan['selects'][$selectAlias] = crud_column_sql($plan['alias'], $column) . ' AS ' . crud_quote_identifier($selectAlias);
}

function crud_build_read_plan($table, $array, $alias, $prepared = false)
{
    global $datian;
    if (!$prepared) {
        $array = crud_prepare_read_array($table, $array);
    }
    $idAlias = crud_column_alias($alias, 'id');
    $plan = [
        'table' => $table,
        'array' => $array,
        'alias' => $alias,
        'root_columns' => ['id' => true],
        'output_columns' => ['id' => $idAlias],
        'internal_columns' => [],
        'fields' => [],
        'fkeys' => [],
        'rkeys' => [],
        'selects' => [],
        'joins' => [],
    ];
    crud_add_select($plan, 'id', $idAlias);

    foreach (($array['_crud_internal_columns'] ?? []) as $column => $enabled) {
        if (is_int($column)) {
            $column = $enabled;
        }
        if (is_string($column) && $column !== '') {
            $columnAlias = crud_column_alias($alias, $column);
            $plan['root_columns'][$column] = true;
            $plan['internal_columns'][$column] = $columnAlias;
            crud_add_select($plan, $column, $columnAlias);
        }
    }

    foreach ($array as $key => $value) {
        if (crud_is_meta_key($key) || !is_array($value) || crud_is_snippet_entry($key, $value)) {
            continue;
        }

        $model = get_model($table, $key);
        $type = $model[0] ?? '';
        $plan['fields'][$key] = [
            'model' => $model,
            'lib' => $model['snippets'] ?? [],
            'snippets' => array_values(array_filter([
                $model['_snippets'] ?? [],
                crud_route_snippets($value),
                $datian['registry']['output'][$type] ?? [],
            ])),
        ];

        if ($type === 'rkey') {
            $plan['rkeys'][$key] = [
                'model' => $model,
                'array' => $value,
            ];
            continue;
        }

        if ($type === 'fkey') {
            $plan['root_columns'][$key] = true;
            if (crud_array_has_read_fields($value)) {
                $subtable = $model['table'];
                $subalias = $alias . '_' . $key;
                $subplan = crud_build_read_plan($subtable, $value, $subalias);
                $plan['joins'][] = 'LEFT JOIN ' . crud_quote_identifier($subtable) . ' ' .
                    crud_quote_identifier($subalias) . ' ON ' . crud_column_sql($subalias, $model['key']) .
                    ' = ' . crud_column_sql($alias, $key);
                $plan['joins'] = array_merge($plan['joins'], $subplan['joins']);
                $plan['selects'] = array_replace($plan['selects'], $subplan['selects']);
                $plan['fkeys'][$key] = [
                    'kind' => 'object',
                    'output_key' => $subtable,
                    'plan' => $subplan,
                ];
            } else {
                $columnAlias = crud_column_alias($alias, $key);
                crud_add_select($plan, $key, $columnAlias);
                $plan['fkeys'][$key] = [
                    'kind' => 'id',
                    'output_key' => $key,
                    'alias' => $columnAlias,
                ];
            }
            continue;
        }

        $columnAlias = crud_column_alias($alias, $key);
        $plan['root_columns'][$key] = true;
        $plan['output_columns'][$key] = $columnAlias;
        crud_add_select($plan, $key, $columnAlias);
    }

    return $plan;
}

function crud_read_sql($plan)
{
    $select = implode(', ', $plan['selects']);
    $where = where2string($plan['array']['_where'] ?? []);
    $append = append2string($plan['array']['_append'] ?? []);
    $tableSql = crud_quote_identifier($plan['table']);
    $aliasSql = crud_quote_identifier($plan['alias']);

    $from = $tableSql . ' ' . $aliasSql . $where . $append;
    if ($plan['joins']) {
        $columns = implode(', ', array_map('crud_quote_identifier', array_keys($plan['root_columns'])));
        $from = '(SELECT ' . $columns . ' FROM ' . $tableSql . $where . $append .
            ') ' . $aliasSql . ' ' . implode(' ', $plan['joins']);
    }
    return 'SELECT ' . $select . ' FROM ' . $from . ';';
}

function crud_hydrate_read_row($plan, $row)
{
    $entry = [];

    foreach ($plan['output_columns'] as $key => $alias) {
        $entry[$key] = $row[$alias] ?? null;
    }

    foreach ($plan['internal_columns'] as $key => $alias) {
        $entry['_crud_internal'][$key] = $row[$alias] ?? null;
    }

    foreach ($plan['fkeys'] as $key => $field) {
        if ($field['kind'] === 'id') {
            $entry[$field['output_key']] = ['id' => $row[$field['alias']] ?? null];
            continue;
        }

        $subentry = crud_hydrate_read_row($field['plan'], $row);
        $entry[$field['output_key']] = ($subentry['id'] ?? '') === '' ? [] : $subentry;
    }

    foreach ($plan['rkeys'] as $key => $_) {
        $entry[$key] = [];
    }

    return $entry;
}

function crud_strip_internal_from_entry(&$entry)
{
    if (!is_array($entry)) {
        return;
    }
    unset($entry['_crud_internal']);
    foreach ($entry as &$value) {
        if (is_array($value)) {
            crud_strip_internal_from_entry($value);
        }
    }
    unset($value);
}

function crud_load_read_relations(&$entries, $plan)
{
    if (!$entries) {
        return;
    }

    foreach ($plan['fkeys'] as $field) {
        if ($field['kind'] !== 'object') {
            continue;
        }
        $childEntries = [];
        foreach ($entries as &$entry) {
            if (!empty($entry[$field['output_key']]) && is_array($entry[$field['output_key']])) {
                $childEntries[] =& $entry[$field['output_key']];
            }
        }
        unset($entry);
        if ($childEntries) {
            crud_load_read_relations($childEntries, $field['plan']);
        }
    }

    foreach ($plan['rkeys'] as $key => $field) {
        $ids = [];
        foreach ($entries as $entry) {
            if (isset($entry['id']) && $entry['id'] !== '' && $entry['id'] !== null) {
                $ids[(int) $entry['id']] = (int) $entry['id'];
            }
        }

        if (!$ids) {
            foreach ($entries as &$entry) {
                $entry[$key] = [];
            }
            unset($entry);
            continue;
        }

        $model = $field['model'];
        $subtable = $model['table'];
        $linkKey = $model['key'];
        $childArray = $field['array'];
        $childArray['_where'][] = crud_quote_identifier($linkKey) . ' IN (' . implode(', ', $ids) . ')';
        $childArray['_crud_internal_columns'][$linkKey] = true;

        $children = crud_get_table($subtable, $childArray, false);
        $grouped = [];
        foreach ($children as $child) {
            $parentId = $child['_crud_internal'][$linkKey] ?? null;
            if ($parentId === null || $parentId === '') {
                continue;
            }
            $parentId = (int) $parentId;
            unset($child['_crud_internal']);
            $grouped[$parentId][] = $child;
        }

        foreach ($entries as &$entry) {
            $entry[$key] = $grouped[(int) ($entry['id'] ?? 0)] ?? [];
        }
        unset($entry);
    }
}

function crud_apply_output_snippets($plan, &$entries)
{
    global $datian;
    $tableSnippets = $plan['array']['_snippets'] ?? [];
    $tableLib = $datian['registry']['models'][$plan['table']]['_snippets'] ?? [];

    foreach ($entries as &$entry) {
        foreach ($plan['fields'] as $key => $field) {
            $model = $field['model'];
            $targetKey = $key;

            $relation = $plan['fkeys'][$key] ?? null;
            if ($relation && $relation['kind'] === 'object') {
                $targetKey = $relation['output_key'];
                if (!empty($entry[$targetKey]) && is_array($entry[$targetKey])) {
                    $childEntries = [&$entry[$targetKey]];
                    crud_apply_output_snippets($relation['plan'], $childEntries);
                }
            }

            foreach ($field['snippets'] as $snippets) {
                crud_run_snippets($snippets, $targetKey, $entry, $field['lib']);
            }
        }

        if ($tableSnippets) {
            crud_run_snippets($tableSnippets, $plan['table'], $entry, $tableLib);
        }
    }
    unset($entry);
}

function crud_get_table($table, $array, $stripInternal = true)
{
    $array = crud_prepare_read_array($table, $array);
    $entries = [];
    crud_run_table_hooks('_before', $table, $array, $entries);

    $plan = crud_build_read_plan($table, $array, 't0', true);
    $rows = sql_get(crud_read_sql($plan));

    foreach ($rows as $row) {
        $entries[] = crud_hydrate_read_row($plan, $row);
    }

    crud_load_read_relations($entries, $plan);
    crud_apply_output_snippets($plan, $entries);

    if ($stripInternal) {
        crud_strip_internal_from_entry($entries);
    }

    crud_run_table_hooks('_after', $table, $plan['array'], $entries);

    return $entries;
}

function get($output)
{
    $result = [];
    foreach ($output as $table => $array) {
        $result[$table] = crud_get_table($table, $array);
    }
    return $result;
}
function crud_sql_value($value) { return strlen((string) $value) ? '"' . sql_escape($value) . '"' : 'null'; }

function sql_create($table, $array)
{
    if (!$array) {
        return;
    }
    return sql_set(
        'REPLACE INTO `' . $table . '` (`' . implode('`, `', array_keys($array)) . '`) VALUES (' .
        implode(', ', array_map('crud_sql_value', array_values($array))) . ');',
        true
    );
}

function sql_update($table, $array, $id)
{
    if (!$array) {
        return;
    }
    $id = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($id === false) {
        warning('Id is invalid. Entry was not updated');
        return false;
    }
    $set = [];
    foreach ($array as $column => $value) {
        $set[] = '`' . $column . '`=' . crud_sql_value($value);
    }
    return sql_set('UPDATE `' . $table . '` SET ' . implode(', ', $set) . ' WHERE id =' . $id . ';');
}

function sql_delete($table, $id)
{
    $id = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($id === false) {
        warning('Id is invalid. Entry was not deleted.');
        return false;
    }
    return sql_set('DELETE FROM `' . $table . '` WHERE id =' . $id . ';');
}
