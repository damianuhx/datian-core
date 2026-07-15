<?php

foreach (datian_path_roots('models') as $modelRoot) {
    foreach (glob($modelRoot . '/*.php') ?: [] as $filename) {
        include_once $filename;
    }
}

function migration_table_exists(): bool
{
    $result = sql_get("SHOW TABLES LIKE 'migration';");
    return !empty($result);
}

function ensure_migration_table(): void
{
    if (migration_table_exists()) return;
    sql_set(
        'CREATE TABLE IF NOT EXISTS `migration`(' .
            'id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, ' .
            'table_name VARCHAR(255), ' .
            'field_name VARCHAR(255), ' .
            'field_type VARCHAR(255)' .
            ');'
    );
}

function table_exists(string $table): bool
{
    $tableEsc = sql_escape($table);
    $result = sql_get("SHOW TABLES LIKE '" . $tableEsc . "';");
    return !empty($result);
}

function ensure_table_exists(string $table): void
{
    if (table_exists($table)) return;
    // Minimal base table; columns will be added by alter_sql().
    sql_set(
        'CREATE TABLE IF NOT EXISTS `' .
            sql_escape($table) .
            '`(id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY);'
    );
}

function get_table_columns(string $table): array
{
    if (!table_exists($table)) return [];
    // SHOW COLUMNS returns: Field, Type, Null, Key, Default, Extra
    return sql_get('SHOW COLUMNS FROM `' . sql_escape($table) . '`;');
}

function migration_quote_identifier(string $identifier): string
{
    return '`' . str_replace('`', '``', $identifier) . '`';
}

function migration_existing_indexes(string $table): array
{
    if (!table_exists($table)) return [];

    $rows = sql_get('SHOW INDEX FROM ' . migration_quote_identifier($table) . ';');
    $indexes = [];
    foreach ($rows as $row) {
        $name = (string)($row['Key_name'] ?? '');
        $column = (string)($row['Column_name'] ?? '');
        if ($name === '' || $column === '') {
            continue;
        }
        if (!isset($indexes[$name])) {
            $indexes[$name] = [
                'unique' => intval($row['Non_unique'] ?? 1) === 0,
                'columns' => [],
            ];
        }
        $seq = max(1, intval($row['Seq_in_index'] ?? 1));
        $indexes[$name]['columns'][$seq] = $column;
    }

    foreach ($indexes as &$index) {
        ksort($index['columns']);
        $index['columns'] = array_values($index['columns']);
    }
    unset($index);

    return $indexes;
}

function migration_normalize_index_definition($name, $definition): array
{
    if (is_int($name) && is_string($definition)) {
        $name = $definition;
        $definition = ['columns' => [$definition]];
    }

    if (!is_array($definition)) {
        $definition = [];
    }

    $columns = $definition['columns'] ?? $definition;
    if (is_string($columns)) {
        $columns = [$columns];
    }

    $cleanColumns = [];
    foreach ((array)$columns as $column) {
        if (!is_string($column) || trim($column) === '') {
            continue;
        }
        $cleanColumns[] = trim($column);
    }

    $lengths = [];
    foreach (($definition['lengths'] ?? []) as $column => $length) {
        if (!is_string($column) || trim($column) === '') {
            continue;
        }
        $length = intval($length);
        if ($length > 0) {
            $lengths[trim($column)] = $length;
        }
    }

    return [
        'name' => is_string($name) ? trim($name) : '',
        'columns' => $cleanColumns,
        'lengths' => $lengths,
        'unique' => !empty($definition['unique']),
    ];
}

function ensure_table_indexes(string $table): void
{
    global $datian;

    $configured = $datian['registry']['indexes'][$table] ?? [];
    if (!is_array($configured) || !count($configured)) return;
    if (!table_exists($table)) return;

    $existingColumns = [];
    foreach (get_table_columns($table) as $column) {
        if (isset($column['Field'])) {
            $existingColumns[$column['Field']] = true;
        }
    }

    $existingIndexes = migration_existing_indexes($table);

    foreach ($configured as $indexName => $definition) {
        $index = migration_normalize_index_definition($indexName, $definition);
        if ($index['name'] === '' || !count($index['columns'])) {
            continue;
        }
        if (isset($existingIndexes[$index['name']])) {
            continue;
        }

        $missingColumns = [];
        foreach ($index['columns'] as $column) {
            if (!isset($existingColumns[$column])) {
                $missingColumns[] = $column;
            }
        }
        if (count($missingColumns)) {
            warning(
                'Index ' .
                    $index['name'] .
                    ' auf ' .
                    $table .
                    ' wurde uebersprungen, fehlende Spalten: ' .
                    implode(', ', $missingColumns)
            );
            continue;
        }

        $columnSql = [];
        foreach ($index['columns'] as $column) {
            $columnSpec = migration_quote_identifier($column);
            $length = intval($index['lengths'][$column] ?? 0);
            if ($length > 0) {
                $columnSpec .= '(' . $length . ')';
            }
            $columnSql[] = $columnSpec;
        }

        try {
            sql_set(
                'ALTER TABLE ' .
                    migration_quote_identifier($table) .
                    ' ADD ' .
                    ($index['unique'] ? 'UNIQUE ' : '') .
                    'INDEX ' .
                    migration_quote_identifier($index['name']) .
                    ' (' .
                    implode(', ', $columnSql) .
                    ');'
            );
        } catch (Throwable $e) {
            warning(
                'Index ' .
                    $index['name'] .
                    ' auf ' .
                    $table .
                    ' konnte nicht erstellt werden: ' .
                    $e->getMessage()
            );
        }
    }
}

function init_sql()
{
    global $datian;
    // Safe initialization: ensure schema metadata table exists and base tables exist.
    // This MUST NOT drop existing tables/data.
    ensure_migration_table();
    foreach ($datian['registry']['models'] as $table=>$values) {
        ensure_table_exists($table);
    }
}

function alter_sql()
{
    global $datian;
    ensure_migration_table();

    foreach ($datian['registry']['models'] as $table=>$columns) {
        ensure_table_exists($table);

        $existingColumns = get_table_columns($table);
        $existingMap = [];
        foreach ($existingColumns as $col) {
            if (isset($col['Field'])) {
                $existingMap[$col['Field']] = $col;
            }
        }

        $tableEsc = sql_escape($table);
        $migrations = sql_get('SELECT * FROM `migration` WHERE table_name="' . $tableEsc . '";');
        $migrationMap = [];
        foreach ($migrations as $mig) {
            if (isset($mig['field_name'])) {
                $migrationMap[$mig['field_name']] = $mig;
            }
        }

        foreach ($columns as $name=>$type) {
            $modelType = $type[0] ?? '';
            $sqlType = sql_type($modelType);
            if (!$sqlType) continue;

            $columnExists = array_key_exists($name, $existingMap);
            $migration = $migrationMap[$name] ?? null;

            if ($columnExists) {
                if (empty($migration)) {
                    sql_set(
                        'INSERT INTO `migration` (table_name, field_name, field_type) VALUES ("' .
                            $tableEsc .
                            '", "' .
                            sql_escape($name) .
                            '", "' .
                            sql_escape($sqlType) .
                            '");'
                    );
                } elseif (($migration['field_type'] ?? '') !== $sqlType) {
                    sql_set(
                        'ALTER TABLE `' .
                            $tableEsc .
                            '` MODIFY COLUMN `' .
                            sql_escape($name) .
                            '` ' .
                            $sqlType .
                            ';'
                    );
                    sql_set(
                        'UPDATE `migration` SET field_type = "' .
                            sql_escape($sqlType) .
                            '" WHERE id = ' .
                            intval($migration['id']) .
                            ';'
                    );
                }
                continue;
            }

            sql_set(
                'ALTER TABLE `' .
                    $tableEsc .
                    '` ADD COLUMN `' .
                    sql_escape($name) .
                    '` ' .
                    $sqlType .
                    ';'
            );
            sql_set(
                'INSERT INTO `migration` (table_name, field_name, field_type) VALUES ("' .
                    $tableEsc .
                    '", "' .
                    sql_escape($name) .
                    '", "' .
                    sql_escape($sqlType) .
                    '");'
            );
        }

        ensure_table_indexes($table);
    }
}

function sql_type($type){
    global $datian;
    return ($datian['registry']['sql_types'][$datian['registry']['model_to_sql'][$type]]) ?? false;
}

function reset_table($table){
    sql_set('DROP TABLE IF EXISTS `'.$table.'`;');
    sql_set('CREATE TABLE `'.$table.'`(id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY);');
}

?>
