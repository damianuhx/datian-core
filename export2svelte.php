<?php

/**
 * Builds a declarative backend contract plus headless Svelte/TypeScript files.
 * Backend snippets are never included here. Their frontend effects are loaded
 * from export2svelte/snippets/<same-path>.php.
 */

function export2svelte_root()
{
    return datian_path('project');
}

function export2svelte_resource_path($relative)
{
    return datian_resolve_file('export', ltrim((string) $relative, '/'));
}

function export2svelte_normalize_hooks($beforeOrHooks = [], $after = [])
{
    if (is_array($beforeOrHooks) && isset($beforeOrHooks['snippetorder']) && is_array($beforeOrHooks['snippetorder'])) {
        $hooks = $beforeOrHooks['snippetorder'];
    } elseif (is_array($beforeOrHooks) && (isset($beforeOrHooks['before']) || isset($beforeOrHooks['after']))) {
        $hooks = $beforeOrHooks;
    } else {
        $hooks = ['before' => $beforeOrHooks, 'after' => $after];
    }

    foreach (['before', 'after'] as $stage) {
        $hooks[$stage] = $hooks[$stage] ?? [];
        if (!is_array($hooks[$stage])) {
            $hooks[$stage] = [$hooks[$stage]];
        }
    }
    return ['before' => $hooks['before'], 'after' => $hooks['after']];
}

function export2svelte_route_path()
{
    global $datian;

    $override = trim((string) ($datian['export2svelte']['route'] ?? ''));
    if ($override !== '') {
        return trim($override, '/');
    }

    $requestPath = (string) ($datian['request']['path'] ?? ($_SERVER['REQUEST_URI'] ?? ''));
    $path = parse_url($requestPath, PHP_URL_PATH);
    $path = is_string($path) ? ltrim($path, '/') : '';
    $basePath = defined('PATH') ? trim((string) PATH, '/') : '';
    if ($basePath !== '' && ($path === $basePath || str_starts_with($path, $basePath . '/'))) {
        $path = ltrim(substr($path, strlen($basePath)), '/');
    }
    $path = explode('//', $path, 2)[0];
    return $path !== '' ? $path : 'index';
}

function export2svelte_pascal($value)
{
    $parts = preg_split('/[^a-zA-Z0-9]+/', (string) $value, -1, PREG_SPLIT_NO_EMPTY);
    $name = implode('', array_map(static fn($part) => ucfirst(strtolower($part)), $parts ?: []));
    if ($name === '') {
        return 'BackendRoute';
    }
    return ctype_digit($name[0]) ? ('Route' . $name) : $name;
}

function export2svelte_slug($value)
{
    $slug = strtolower(trim((string) preg_replace('/[^a-zA-Z0-9]+/', '-', (string) $value), '-'));
    return $slug !== '' ? $slug : 'backend-route';
}

function export2svelte_relative_path($path)
{
    $root = rtrim(str_replace('\\', '/', export2svelte_root()), '/');
    $core = rtrim(str_replace('\\', '/', datian_path('core')), '/');
    $path = str_replace('\\', '/', (string) $path);
    if (str_starts_with($path, $root . '/')) {
        return substr($path, strlen($root) + 1);
    }
    if ($core !== '' && str_starts_with($path, $core . '/')) {
        return 'datian-core/' . substr($path, strlen($core) + 1);
    }
    return $path;
}

function export2svelte_add_source(&$schema, $path)
{
    if (is_string($path) && is_readable($path)) {
        $schema['_sourceFiles'][$path] = true;
    }
}

function export2svelte_add_warning(&$schema, $message)
{
    if (!in_array($message, $schema['warnings'], true)) {
        $schema['warnings'][] = $message;
    }
}

function export2svelte_snippet_path($snippet)
{
    if (!is_string($snippet) || !preg_match('#^[a-zA-Z0-9_-]+(?:/[a-zA-Z0-9_-]+)+$#', $snippet)) {
        return null;
    }
    return export2svelte_resource_path('snippets/' . $snippet . '.php');
}

function export2svelte_load_snippet_definition($snippet, &$schema)
{
    static $cache = [];

    if (array_key_exists($snippet, $cache)) {
        $definition = $cache[$snippet];
        if ($definition === null) {
            export2svelte_add_warning($schema, 'Keine Exportdefinition fuer Snippet ' . $snippet);
        } elseif (isset($definition['_source'])) {
            export2svelte_add_source($schema, $definition['_source']);
        }
        return $definition;
    }

    $path = export2svelte_snippet_path($snippet);
    if ($path === null || !is_readable($path)) {
        $cache[$snippet] = null;
        export2svelte_add_warning($schema, 'Keine Exportdefinition fuer Snippet ' . $snippet);
        return null;
    }

    $definition = include $path;
    if (!is_array($definition) || trim((string) ($definition['kind'] ?? '')) === '') {
        $cache[$snippet] = null;
        export2svelte_add_warning($schema, 'Ungueltige Exportdefinition fuer Snippet ' . $snippet);
        return null;
    }
    $definition['_source'] = $path;
    $cache[$snippet] = $definition;
    export2svelte_add_source($schema, $path);
    return $definition;
}

function export2svelte_is_list($value)
{
    return is_array($value) && ($value === [] || array_keys($value) === range(0, count($value) - 1));
}

function export2svelte_merge($left, $right)
{
    if (!is_array($left) || !is_array($right)) {
        return $right;
    }
    if ($left === []) {
        return $right;
    }
    if ($right === []) {
        return $left;
    }
    if (export2svelte_is_list($left) && export2svelte_is_list($right)) {
        return array_values(array_unique(array_merge($left, $right), SORT_REGULAR));
    }
    if (export2svelte_is_list($left) !== export2svelte_is_list($right)) {
        return $right;
    }
    foreach ($right as $key => $value) {
        $left[$key] = array_key_exists($key, $left)
            ? export2svelte_merge($left[$key], $value)
            : $value;
    }
    return $left;
}

function export2svelte_model_types(&$schema)
{
    global $datian;

    $frontendTypes = [];
    foreach (array_reverse(datian_path_roots('export')) as $root) {
        $path = $root . '/model-types.php';
        if (!is_readable($path)) {
            continue;
        }
        $types = include $path;
        if (!is_array($types)) {
            export2svelte_add_warning($schema, export2svelte_relative_path($path) . ' ist ungueltig');
            continue;
        }
        foreach ($types as $name => $definition) {
            $frontendTypes[$name] = isset($frontendTypes[$name]) && is_array($frontendTypes[$name]) && is_array($definition)
                ? array_replace($frontendTypes[$name], $definition)
                : $definition;
        }
        export2svelte_add_source($schema, $path);
    }

    $types = array_unique(array_merge(
        array_keys($datian['registry']['model_to_sql'] ?? []),
        array_keys($frontendTypes)
    ));
    sort($types);

    $result = [];
    foreach ($types as $type) {
        $sqlAlias = $datian['registry']['model_to_sql'][$type] ?? null;
        $effects = [];
        foreach ($datian['registry']['input'][$type] ?? [] as $snippet => $arguments) {
            if (is_int($snippet)) {
                continue;
            }
            $definition = export2svelte_load_snippet_definition($snippet, $schema);
            $effects[] = [
                'snippet' => $snippet,
                'arguments' => $arguments,
                'effect' => $definition ? array_diff_key($definition, ['_source' => true]) : null,
            ];
        }
        $result[$type] = array_merge(
            [
                'name' => $type,
                'sqlAlias' => $sqlAlias,
                'sqlType' => $sqlAlias !== null ? ($datian['registry']['sql_types'][$sqlAlias] ?? null) : null,
                'inputEffects' => $effects,
            ],
            $frontendTypes[$type] ?? [
                'typescript' => 'unknown',
                'inputTypescript' => 'unknown',
                'initial' => null,
                'inputInitial' => null,
                'control' => 'text',
            ]
        );
    }
    return $result;
}

function export2svelte_include_model($table, &$schema)
{
    global $datian;

    if (!preg_match('/^[a-zA-Z0-9_]+$/', (string) $table)) {
        export2svelte_add_warning($schema, 'Ungueltiger Modellname ' . $table);
        return false;
    }
    $path = datian_resolve_file('models', $table . '.php');
    if (isset($datian['registry']['models'][$table])) {
        if ($path !== null) export2svelte_add_source($schema, $path);
        return true;
    }
    if ($path === null || !is_readable($path)) {
        export2svelte_add_warning($schema, 'Modell fehlt: model/' . $table . '.php');
        return false;
    }
    include_once $path;
    export2svelte_add_source($schema, $path);
    if (!isset($datian['registry']['models'][$table]) || !is_array($datian['registry']['models'][$table])) {
        export2svelte_add_warning($schema, 'Modell wurde nicht registriert: ' . $table);
        return false;
    }
    return true;
}

function export2svelte_snippet_record($snippet, $arguments, $definition, $scope, $source, $context = [])
{
    return array_merge(
        [
            'snippet' => $snippet,
            'scope' => $scope,
            'source' => $source,
            'arguments' => $arguments,
            'effect' => $definition ? array_diff_key($definition, ['_source' => true]) : null,
        ],
        $context
    );
}

function export2svelte_apply_field_snippet(&$field, $snippet, $arguments, $source, &$schema)
{
    $definition = export2svelte_load_snippet_definition($snippet, $schema);
    $schema['snippetEffects'][] = export2svelte_snippet_record(
        $snippet,
        $arguments,
        $definition,
        'field',
        $source,
        ['table' => $field['table'], 'field' => $field['name']]
    );
    if (!$definition) {
        return;
    }

    $kind = $definition['kind'];
    if ($kind === 'field.transform') {
        $field['transforms'][] = [
            'name' => $definition['name'] ?? basename($snippet),
            'arguments' => $arguments,
            'client' => $definition['client'] ?? true,
            'server' => $definition['server'] ?? true,
            'source' => $source,
        ];
        if (!empty($definition['sensitive'])) {
            $field['sensitive'] = true;
        }
        return;
    }

    if ($kind === 'field.validation' || $kind === 'field.relation-validation') {
        $rule = $definition['rule'] ?? basename($snippet);
        $field['validation'][] = [
            'rule' => $rule,
            'arguments' => $arguments,
            'client' => $definition['client'] ?? true,
            'server' => $definition['server'] ?? true,
            'source' => $source,
        ];
        $args = is_array($arguments) ? $arguments : [];
        if ($rule === 'required' || ($kind === 'field.relation-validation' && !empty($args['required']))) {
            $field['required'] = true;
        }
        if ($rule === 'enum') {
            $field['options'] = array_values(is_array($args['values'] ?? null) ? $args['values'] : []);
        }
        if ($kind === 'field.relation-validation') {
            $field['relation'] = array_filter([
                'kind' => 'fkey',
                'table' => $args['table'] ?? ($field['relation']['table'] ?? null),
                'key' => $field['relation']['key'] ?? 'id',
                'owned' => true,
            ], static fn($value) => $value !== null);
        }
        return;
    }

    if ($kind === 'field.default') {
        $default = [
            'name' => $definition['name'] ?? basename($snippet),
            'source' => $definition['source'] ?? 'server',
            'arguments' => $arguments,
        ];
        if (array_key_exists('value', $definition)) {
            $default['value'] = $definition['value'] === '@arguments' ? $arguments : $definition['value'];
        } elseif (($definition['source'] ?? '') === 'static') {
            $default['value'] = $arguments;
        }
        if (array_key_exists('value', $default)) {
            if ($field['modelType'] === 'bool') {
                $default['value'] = (bool) $default['value'];
            } elseif (in_array($field['modelType'], ['id', 'int', 'position'], true) && is_numeric($default['value'])) {
                $default['value'] = (int) $default['value'];
            } elseif ($field['modelType'] === 'float' && is_numeric($default['value'])) {
                $default['value'] = (float) $default['value'];
            }
        }
        $field['default'] = $default;
        if (($default['source'] ?? '') === 'static' && array_key_exists('value', $default)) {
            $field['initial'] = $default['value'];
            $field['inputInitial'] = $default['value'];
        }
        if (($definition['source'] ?? 'server') === 'server' || !empty($definition['serverControlled'])) {
            $field['serverControlled'] = true;
        }
        return;
    }

    if ($kind === 'field.behavior') {
        $field['behaviors'][] = array_merge(
            ['name' => $definition['name'] ?? basename($snippet), 'arguments' => $arguments, 'source' => $source],
            $definition['frontend'] ?? []
        );
        if (!empty($definition['serverControlled'])) {
            $field['serverControlled'] = true;
        }
    }
}

function export2svelte_apply_field_snippets(&$field, $snippets, $source, &$schema)
{
    if (!is_array($snippets)) {
        return;
    }
    foreach ($snippets as $snippet => $arguments) {
        if (is_int($snippet)) {
            export2svelte_add_warning($schema, 'Snippet-Alias kann nicht exportiert werden: ' . (string) $arguments);
            continue;
        }
        export2svelte_apply_field_snippet($field, $snippet, $arguments, $source, $schema);
    }
}

function export2svelte_build_field($table, $name, $model, &$schema)
{
    global $datian;

    $type = is_array($model) ? (string) ($model[0] ?? '') : '';
    $typeMeta = $schema['modelTypes'][$type] ?? [
        'typescript' => 'unknown',
        'inputTypescript' => 'unknown',
        'initial' => null,
        'inputInitial' => null,
        'control' => 'text',
    ];
    $field = [
        'name' => $name,
        'table' => $table,
        'modelType' => $type,
        'sqlType' => $typeMeta['sqlType'] ?? null,
        'typescript' => $typeMeta['typescript'] ?? 'unknown',
        'inputTypescript' => $typeMeta['inputTypescript'] ?? ($typeMeta['typescript'] ?? 'unknown'),
        'initial' => $typeMeta['initial'] ?? null,
        'inputInitial' => array_key_exists('inputInitial', $typeMeta)
            ? $typeMeta['inputInitial']
            : ($typeMeta['initial'] ?? null),
        'control' => $typeMeta['control'] ?? 'text',
        'nullable' => $typeMeta['nullable'] ?? true,
        'readOnly' => $typeMeta['readOnly'] ?? in_array($type, ['id', 'rkey'], true),
        'writeOnly' => $typeMeta['writeOnly'] ?? ($type === 'password'),
        'sensitive' => $typeMeta['sensitive'] ?? ($type === 'password'),
        'serverControlled' => $typeMeta['serverControlled'] ?? in_array($type, ['id', 'rkey'], true),
        'required' => false,
        'options' => [],
        'relation' => null,
        'transforms' => [],
        'validation' => [],
        'behaviors' => [],
        'default' => null,
        'model' => [],
        'exposed' => false,
    ];

    if (is_array($model)) {
        foreach ($model as $key => $value) {
            if ($key !== 0 && $key !== '_snippets' && $key !== 'snippets') {
                $field['model'][$key] = $value;
            }
        }
        if ($type === 'fkey' || $type === 'rkey') {
            $field['relation'] = [
                'kind' => $type,
                'table' => $model['table'] ?? null,
                'key' => $model['key'] ?? 'id',
            ];
        }
    }

    export2svelte_apply_field_snippets(
        $field,
        $datian['registry']['input'][$type] ?? [],
        'model-type',
        $schema
    );
    export2svelte_apply_field_snippets($field, $model['_snippets'] ?? [], 'model', $schema);
    return $field;
}

function export2svelte_route_field_names($routeConfig, $model)
{
    $names = [];
    $useAll = false;
    foreach ($routeConfig as $key => $value) {
        if (is_int($key) && $value === 'all') {
            $useAll = true;
            continue;
        }
        if (is_string($key) && $key !== '' && $key[0] !== '_' && !str_contains($key, '/')) {
            $names[] = $key;
        }
    }
    if ($useAll) {
        foreach ($model as $name => $field) {
            $type = is_array($field) ? ($field[0] ?? '') : '';
            if (!in_array($type, ['id', 'rkey', 'password', 'token'], true)) {
                $names[] = $name;
            }
        }
    }
    if (isset($model['id'])) {
        array_unshift($names, 'id');
    }
    return array_values(array_unique($names));
}

function export2svelte_build_resource($table, $routeConfig, &$schema)
{
    global $datian;

    if (!export2svelte_include_model($table, $schema)) {
        return null;
    }
    $model = $datian['registry']['models'][$table];
    $modelFields = [];
    foreach ($model as $name => $definition) {
        if (!is_string($name) || $name === '' || $name[0] === '_' || !is_array($definition)) {
            continue;
        }
        $modelFields[$name] = export2svelte_build_field($table, $name, $definition, $schema);
        $relatedTable = $modelFields[$name]['relation']['table'] ?? null;
        if (is_string($relatedTable) && $relatedTable !== '') {
            $schema['_requestedModels'][$relatedTable] = true;
        }
    }
    foreach ($model['_snippets'] ?? [] as $snippet => $arguments) {
        if (is_int($snippet)) {
            $snippet = $arguments;
            $arguments = [];
        }
        if (is_string($snippet) && $snippet !== '') {
            export2svelte_apply_route_snippet($schema, $snippet, $arguments, 'model');
        }
    }

    $fields = [];
    foreach (export2svelte_route_field_names($routeConfig, $model) as $name) {
        if (!isset($modelFields[$name])) {
            export2svelte_add_warning($schema, 'Routefeld ' . $table . '.' . $name . ' fehlt im Modell');
            continue;
        }
        $field = $modelFields[$name];
        $field['exposed'] = true;
        $routeField = $routeConfig[$name] ?? [];
        if (is_array($routeField)) {
            $routeSnippets = [];
            $selection = [];
            foreach ($routeField as $snippet => $arguments) {
                if (is_string($snippet) && str_contains($snippet, '/')) {
                    $routeSnippets[$snippet] = $arguments;
                } elseif (is_string($snippet) && $snippet !== '' && $snippet[0] !== '_') {
                    $selection[$snippet] = $arguments;
                }
            }
            export2svelte_apply_field_snippets($field, $routeSnippets, 'route-field', $schema);
            if ($selection) {
                $field['selection'] = $selection;
            }
        } elseif ($routeField !== null) {
            $field['constant'] = $routeField;
            $field['initial'] = $routeField;
            $field['inputInitial'] = $routeField;
        }
        $fields[$name] = $field;
    }

    return [
        'name' => $table,
        'typescript' => export2svelte_pascal($table),
        'fields' => $fields,
        'modelFields' => $modelFields,
        'initialData' => [],
        'initialInput' => [],
        'inputFields' => [],
    ];
}

function export2svelte_normalize_query_fields($query)
{
    $fields = [];
    foreach (is_array($query) ? $query : [] as $name => $config) {
        if (is_int($name)) {
            $name = $config;
            $config = [];
        }
        if (!is_string($name) || $name === '') {
            continue;
        }
        if (is_string($config)) {
            $config = ['type' => $config];
        }
        $fields[$name] = is_array($config) ? $config : [];
        $fields[$name]['type'] = $fields[$name]['type'] ?? 'string';
        $fields[$name]['required'] = $fields[$name]['required'] ?? false;
    }
    return $fields;
}

function export2svelte_normalize_input_fields($fields)
{
    $result = [];
    foreach (is_array($fields) ? $fields : [] as $name => $config) {
        if (is_int($name)) {
            $name = $config;
            $config = [];
        }
        if (!is_string($name) || $name === '') {
            continue;
        }
        $result[$name] = is_array($config) ? $config : [];
    }
    return $result;
}

function export2svelte_normalize_invalidation_targets($targets)
{
    if (is_string($targets)) {
        $targets = [$targets];
    }
    $result = [];
    foreach (is_array($targets) ? $targets : [] as $target) {
        $target = trim((string) $target);
        if ($target !== '' && !in_array($target, $result, true)) {
            $result[] = $target;
        }
    }
    return $result;
}

function export2svelte_normalize_commands($commands)
{
    $result = [];
    foreach (is_array($commands) ? $commands : [] as $name => $command) {
        if (!is_string($name) || $name === '' || !is_array($command)) {
            continue;
        }
        $method = strtoupper(trim((string) ($command['method'] ?? 'POST')));
        $input = is_array($command['input'] ?? null) ? $command['input'] : [];
        $fields = $input['fields'] ?? $input;
        $result[$name] = array_merge($command, [
            'method' => $method,
            'input' => array_merge($input, [
                'fields' => export2svelte_normalize_input_fields($fields),
            ]),
            'response' => $command['response'] ?? 'unknown',
            'invalidates' => export2svelte_normalize_invalidation_targets($command['invalidates'] ?? []),
        ]);
    }
    return $result;
}

function export2svelte_merge_invalidations(&$schema, $invalidations)
{
    foreach (is_array($invalidations) ? $invalidations : [] as $operation => $targets) {
        $operation = strtoupper(trim((string) $operation));
        if ($operation === '') {
            continue;
        }
        $schema['route']['invalidations'][$operation] = export2svelte_merge(
            $schema['route']['invalidations'][$operation] ?? [],
            export2svelte_normalize_invalidation_targets($targets)
        );
    }
}

function export2svelte_apply_custom_frontend(&$schema, $frontend)
{
    if (!is_array($frontend)) {
        return;
    }
    if (isset($frontend['summary'])) {
        $schema['route']['summary'] = (string) $frontend['summary'];
    }
    foreach ($frontend['models'] ?? [] as $model) {
        if (is_string($model) && $model !== '') {
            $schema['_requestedModels'][$model] = true;
        }
    }
    if (isset($frontend['query'])) {
        $schema['route']['query']['fields'] = export2svelte_merge(
            $schema['route']['query']['fields'],
            export2svelte_normalize_query_fields($frontend['query'])
        );
    }
    foreach ($frontend['input'] ?? [] as $method => $input) {
        $method = strtoupper((string) $method);
        $input = is_array($input) ? $input : [];
        $fields = $input['fields'] ?? $input;
        $schema['route']['input'][$method] = export2svelte_merge(
            $schema['route']['input'][$method] ?? ['fields' => []],
            array_merge($input, ['fields' => export2svelte_normalize_input_fields($fields)])
        );
    }
    if (isset($frontend['response'])) {
        $schema['route']['response'] = export2svelte_merge($schema['route']['response'], $frontend['response']);
    }
    if (isset($frontend['responseTypes']) && is_array($frontend['responseTypes'])) {
        $schema['responseTypes'] = export2svelte_merge($schema['responseTypes'], $frontend['responseTypes']);
    }
    if (isset($frontend['responses']) && is_array($frontend['responses'])) {
        $schema['route']['responses'] = export2svelte_merge($schema['route']['responses'], $frontend['responses']);
    }
    if (isset($frontend['commands']) && is_array($frontend['commands'])) {
        $schema['route']['commands'] = export2svelte_merge(
            $schema['route']['commands'],
            export2svelte_normalize_commands($frontend['commands'])
        );
    }
    if (isset($frontend['invalidations']) && is_array($frontend['invalidations'])) {
        export2svelte_merge_invalidations($schema, $frontend['invalidations']);
    }
    if (isset($frontend['contentType'])) {
        $schema['route']['contentType'] = $frontend['contentType'];
    }
    if (isset($frontend['aliases']) && is_array($frontend['aliases'])) {
        $schema['route']['aliases'] = export2svelte_merge($schema['route']['aliases'], $frontend['aliases']);
    }
    foreach ($frontend['behaviors'] ?? [] as $behavior) {
        $schema['route']['behaviors'][] = $behavior;
    }
    $known = [
        'summary',
        'models',
        'query',
        'input',
        'response',
        'responseTypes',
        'responses',
        'commands',
        'invalidations',
        'contentType',
        'behaviors',
        'aliases',
    ];
    $extra = array_diff_key($frontend, array_fill_keys($known, true));
    if ($extra) {
        $schema['route']['custom'] = export2svelte_merge($schema['route']['custom'], $extra);
    }
}

function export2svelte_apply_context_validation(&$schema, $arguments)
{
    $methods = $arguments['methods'] ?? $schema['route']['methods'];
    $methods = is_array($methods) ? $methods : [$methods];
    $fields = export2svelte_normalize_input_fields($arguments['fields'] ?? []);

    foreach ($methods as $method) {
        $method = strtoupper((string) $method);
        $schema['route']['input'][$method]['fields'] = export2svelte_merge(
            $schema['route']['input'][$method]['fields'] ?? [],
            $fields
        );
    }

    foreach ($fields as $name => $config) {
        foreach ($schema['resources'] as &$resource) {
            if (!isset($resource['fields'][$name])) {
                continue;
            }
            $field =& $resource['fields'][$name];
            if (!empty($config['required'])) {
                $field['required'] = true;
            }
            if (($config['type'] ?? '') === 'enum' && is_array($config['values'] ?? null)) {
                $field['options'] = array_values($config['values']);
            }
            if (array_key_exists('default', $config)) {
                $field['inputInitial'] = $config['default'];
            }
            $field['validation'][] = [
                'rule' => 'route-context',
                'arguments' => $config,
                'client' => true,
                'server' => true,
                'source' => 'serve-hook',
            ];
            unset($field);
        }
        unset($resource);
    }
}

function export2svelte_apply_route_snippet(&$schema, $snippet, $arguments, $stage)
{
    $definition = export2svelte_load_snippet_definition($snippet, $schema);
    $schema['snippetEffects'][] = export2svelte_snippet_record(
        $snippet,
        $arguments,
        $definition,
        'route',
        'serve-' . $stage,
        ['stage' => $stage]
    );
    if (!$definition) {
        return;
    }

    $kind = $definition['kind'];
    $args = is_array($arguments) ? $arguments : [];
    if ($kind === 'route.auth') {
        $schema['route']['auth'] = [
            'required' => true,
            'type' => $definition['type'] ?? 'bearer',
            'status' => $args['status'] ?? 401,
            'message' => $args['message'] ?? null,
        ];
    } elseif ($kind === 'route.query') {
        $schema['route']['query']['config'] = export2svelte_merge($schema['route']['query']['config'], $args);
        $schema['route']['query']['fields'] = export2svelte_merge(
            $schema['route']['query']['fields'],
            export2svelte_normalize_query_fields($args['query'] ?? [])
        );
    } elseif ($kind === 'route.aliases') {
        $schema['route']['aliases'] = export2svelte_merge($schema['route']['aliases'], $args['fields'] ?? []);
    } elseif ($kind === 'route.write') {
        $schema['route']['write'] = export2svelte_merge($schema['route']['write'], $args);
        $writeFields = export2svelte_normalize_input_fields($args['fields'] ?? []);
        foreach (['POST', 'PUT', 'PATCH'] as $method) {
            $schema['route']['input'][$method]['fields'] = export2svelte_merge(
                $schema['route']['input'][$method]['fields'] ?? [],
                $writeFields
            );
        }
        $schema['route']['input']['DELETE']['fields']['id'] = ['type' => 'integer', 'required' => true];
    } elseif ($kind === 'route.validation') {
        $schema['route']['validation'][] = $args;
        if (isset($args['fields']) && is_array($args['fields'])) {
            export2svelte_apply_context_validation($schema, $args);
        }
    } elseif ($kind === 'route.side-effect') {
        $frontend = $definition['frontend'] ?? [];
        $schema['route']['sideEffects'][] = array_merge(
            ['name' => $definition['name'] ?? basename($snippet), 'arguments' => $arguments],
            $frontend
        );
        if (isset($frontend['invalidations']) && is_array($frontend['invalidations'])) {
            export2svelte_merge_invalidations($schema, $frontend['invalidations']);
        }
        if (!empty($frontend['invalidatesArgumentTables'])) {
            $targets = [];
            foreach ($args['steps'] ?? [] as $step) {
                $table = is_array($step) ? trim((string) ($step['table'] ?? '')) : '';
                if ($table !== '') {
                    $targets[] = $table;
                }
            }
            export2svelte_merge_invalidations($schema, ['DELETE' => $targets]);
        }
    } elseif ($kind === 'route.response') {
        $schema['route']['response'] = export2svelte_merge(
            $schema['route']['response'],
            array_merge($definition['frontend'] ?? [], ['arguments' => $arguments])
        );
    } elseif ($kind === 'route.custom') {
        export2svelte_apply_custom_frontend($schema, $definition['frontend'] ?? []);
    }
}

function export2svelte_apply_route_hooks(&$schema, $hooks)
{
    foreach (['before', 'after'] as $stage) {
        foreach ($hooks[$stage] ?? [] as $snippet => $arguments) {
            if (is_int($snippet)) {
                $snippet = $arguments;
                $arguments = [];
            }
            if (!is_string($snippet) || $snippet === '') {
                export2svelte_add_warning($schema, 'Callback-Hook kann nicht nach Svelte exportiert werden');
                continue;
            }
            export2svelte_apply_route_snippet($schema, $snippet, $arguments, $stage);
        }
    }
}

function export2svelte_input_type_for_model($type)
{
    if (in_array($type, ['id', 'int', 'position', 'fkey'], true)) {
        return 'integer';
    }
    if ($type === 'float') {
        return 'number';
    }
    if ($type === 'bool') {
        return 'boolean';
    }
    if ($type === 'email') {
        return 'email';
    }
    return 'string';
}

function export2svelte_finalize_schema(&$schema)
{
    global $datian;

    foreach (array_keys($schema['_requestedModels']) as $table) {
        if (!export2svelte_include_model($table, $schema)) {
            continue;
        }
        if (!isset($schema['models'][$table])) {
            $fields = [];
            foreach ($datian['registry']['models'][$table] as $name => $definition) {
                if (is_string($name) && $name !== '' && $name[0] !== '_' && is_array($definition)) {
                    $fields[$name] = export2svelte_build_field($table, $name, $definition, $schema);
                }
            }
            $schema['models'][$table] = ['name' => $table, 'fields' => $fields];
        }
    }

    foreach ($schema['resources'] as $table => &$resource) {
        $schema['models'][$table] = ['name' => $table, 'fields' => $resource['modelFields']];
        $createFields = [];
        $updateFields = $schema['route']['input']['PATCH']['fields'] ?? [];
        foreach ($resource['fields'] as $name => &$field) {
            if (empty($field['writeOnly'])) {
                $resource['initialData'][$name] = $field['initial'];
            }
            $writable = !$field['readOnly'] && !$field['serverControlled'];
            if ($writable) {
                $createFields[$name] = [
                    'type' => export2svelte_input_type_for_model($field['modelType']),
                    'required' => $field['required'],
                    'default' => $field['inputInitial'],
                ];
                $resource['initialInput'][$name] = $field['inputInitial'];
            }
            if (isset($updateFields[$name])) {
                $resource['inputFields'][$name] = $updateFields[$name];
            } elseif ($writable) {
                $resource['inputFields'][$name] = $createFields[$name];
            }
        }
        unset($field);

        if (in_array('POST', $schema['route']['methods'], true)) {
            $schema['route']['input']['POST']['fields'] = export2svelte_merge(
                $createFields,
                $schema['route']['input']['POST']['fields'] ?? []
            );
        }
        foreach (['PUT', 'PATCH'] as $method) {
            if (in_array($method, $schema['route']['methods'], true) && empty($schema['route']['input'][$method]['fields'])) {
                $schema['route']['input'][$method]['fields'] =
                    $method === 'PUT' && !empty($schema['route']['input']['PATCH']['fields'])
                        ? $schema['route']['input']['PATCH']['fields']
                        : $createFields;
            }
            if (isset($schema['route']['input'][$method])) {
                $schema['route']['input'][$method]['fields'] = array_merge(
                    ['id' => ['type' => 'integer', 'required' => true]],
                    $schema['route']['input'][$method]['fields'] ?? []
                );
            }
        }
    }
    unset($resource);

    $primaryResource = $schema['primaryResource'];
    if ($primaryResource !== null) {
        foreach (['POST', 'PUT', 'PATCH', 'DELETE'] as $method) {
            if (in_array($method, $schema['route']['methods'], true)) {
                $schema['route']['invalidations'][$method] = export2svelte_merge(
                    $schema['route']['invalidations'][$method] ?? [],
                    [$primaryResource]
                );
            }
        }
    }

    foreach ($schema['route']['commands'] as $name => &$command) {
        $method = strtoupper((string) ($command['method'] ?? ''));
        if (!in_array($method, $schema['route']['methods'], true)) {
            export2svelte_add_warning($schema, 'Kommando ' . $name . ' verwendet nicht freigegebene Methode ' . $method);
        }
        if (empty($command['invalidates']) && $primaryResource !== null && $method !== 'GET') {
            $command['invalidates'] = [$primaryResource];
        }
    }
    unset($command);

    foreach ($schema['route']['aliases'] as $target => $sources) {
        $sources = is_array($sources) ? $sources : [$sources];
        foreach ($schema['route']['input'] as &$input) {
            if (isset($input['fields'][$target])) {
                $input['fields'][$target]['aliases'] = array_values($sources);
            }
        }
        unset($input);
    }

    $sourceFiles = array_keys($schema['_sourceFiles']);
    sort($sourceFiles);
    $hash = hash_init('sha256');
    foreach ($sourceFiles as $sourceFile) {
        hash_update($hash, export2svelte_relative_path($sourceFile) . "\n");
        hash_update_file($hash, $sourceFile);
    }
    $schema['sourceHash'] = hash_final($hash);
    $schema['sources'] = array_map('export2svelte_relative_path', $sourceFiles);
    sort($schema['warnings']);
    unset($schema['_sourceFiles'], $schema['_requestedModels']);
}

function export2svelte_build_schema($array, $methods, $beforeOrHooks, $after)
{
    $routePath = export2svelte_route_path();
    $methods = array_values(array_unique(array_map('strtoupper', is_array($methods) ? $methods : [])));
    $routeName = export2svelte_pascal($routePath);
    $schema = [
        'version' => 2,
        'generator' => 'Datian export2svelte',
        'sourceHash' => '',
        'route' => [
            'name' => $routeName,
            'path' => $routePath === 'index' ? '' : $routePath,
            'methods' => $methods,
            'pathParameterSeparator' => '//',
            'pathParameters' => [],
            'auth' => ['required' => false, 'type' => 'bearer'],
            'operations' => [
                'list' => in_array('GET', $methods, true),
                'get' => in_array('GET', $methods, true),
                'create' => in_array('POST', $methods, true),
                'replace' => in_array('PUT', $methods, true),
                'update' => in_array('PATCH', $methods, true),
                'delete' => in_array('DELETE', $methods, true),
            ],
            'query' => ['fields' => [], 'config' => []],
            'input' => [],
            'response' => ['envelope' => ['message', 'warning', 'debug', 'data', 'log']],
            'responses' => [],
            'commands' => [],
            'invalidations' => [],
            'aliases' => [],
            'write' => [],
            'validation' => [],
            'sideEffects' => [],
            'behaviors' => [],
            'custom' => [],
            'contentType' => 'application/json',
            'summary' => '',
        ],
        'primaryResource' => null,
        'resources' => [],
        'models' => [],
        'modelTypes' => [],
        'responseTypes' => [],
        'snippetEffects' => [],
        'sources' => [],
        'warnings' => [],
        '_sourceFiles' => [],
        '_requestedModels' => [],
    ];

    export2svelte_add_source($schema, __FILE__);
    export2svelte_add_source($schema, datian_resolve_file('settings', 'database.php'));
    export2svelte_add_source($schema, datian_resolve_file('routes', $routePath . '.php'));
    export2svelte_add_source($schema, export2svelte_resource_path('templates/runtime.ts'));
    export2svelte_add_source($schema, export2svelte_resource_path('templates/Resource.svelte'));
    $schema['modelTypes'] = export2svelte_model_types($schema);

    foreach (is_array($array) ? $array : [] as $table => $routeConfig) {
        if (!is_string($table) || $table === '' || $table[0] === '_' || !is_array($routeConfig)) {
            continue;
        }
        $resource = export2svelte_build_resource($table, $routeConfig, $schema);
        if ($resource !== null) {
            $schema['resources'][$table] = $resource;
            $schema['primaryResource'] ??= $table;
        }
        foreach (['_snippets' => 'table', '_before' => 'table-before', '_after' => 'table-after'] as $key => $stage) {
            foreach ($routeConfig[$key] ?? [] as $snippet => $arguments) {
                if (is_int($snippet)) {
                    $snippet = $arguments;
                    $arguments = [];
                }
                if (is_string($snippet) && $snippet !== '') {
                    export2svelte_apply_route_snippet($schema, $snippet, $arguments, $stage);
                }
            }
        }
    }

    if ($schema['primaryResource'] !== null && in_array('GET', $methods, true)) {
        $schema['route']['pathParameters']['id'] = ['type' => 'integer', 'required' => false];
    }

    $hooks = export2svelte_normalize_hooks($beforeOrHooks, $after);
    export2svelte_apply_route_hooks($schema, $hooks);
    export2svelte_finalize_schema($schema);
    return $schema;
}

function export2svelte_ts_property($name)
{
    return preg_match('/^[A-Za-z_$][A-Za-z0-9_$]*$/', $name)
        ? $name
        : json_encode((string) $name, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

function export2svelte_ts_literal_union($values)
{
    $parts = [];
    foreach ($values as $value) {
        $parts[] = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
    return $parts ? implode(' | ', $parts) : 'string';
}

function export2svelte_field_ts_type($field, $input = false)
{
    if (!empty($field['options'])) {
        return export2svelte_ts_literal_union($field['options']);
    }
    return (string) ($field[$input ? 'inputTypescript' : 'typescript'] ?? 'unknown');
}

function export2svelte_query_ts_type($type)
{
    $type = strtolower((string) $type);
    if (in_array($type, ['int', 'integer', 'number', 'float'], true)) {
        return 'number | null';
    }
    if (in_array($type, ['bool', 'boolean'], true)) {
        return 'boolean | null';
    }
    if ($type === 'array') {
        return 'QueryValue[]';
    }
    return 'string | null';
}

function export2svelte_input_ts_type($type)
{
    $type = strtolower((string) $type);
    if (in_array($type, ['int', 'integer', 'number', 'float'], true)) {
        return 'number | null';
    }
    if (in_array($type, ['bool', 'boolean'], true)) {
        return 'boolean';
    }
    if ($type === 'array') {
        return 'unknown[]';
    }
    return 'string';
}

function export2svelte_ts_type_name($name)
{
    $name = trim((string) $name);
    return preg_match('/^[A-Za-z_$][A-Za-z0-9_$]*$/', $name)
        ? $name
        : export2svelte_pascal($name);
}

function export2svelte_response_ts_type($descriptor, $schema)
{
    if (is_string($descriptor)) {
        $descriptor = trim($descriptor);
        if ($descriptor === '') {
            return 'unknown';
        }
        if (str_ends_with($descriptor, '[]')) {
            return 'Array<' . export2svelte_response_ts_type(substr($descriptor, 0, -2), $schema) . '>';
        }
        $primitive = strtolower($descriptor);
        if (in_array($primitive, ['int', 'integer', 'number', 'float'], true)) {
            return 'number';
        }
        if (in_array($primitive, ['bool', 'boolean'], true)) {
            return 'boolean';
        }
        if (in_array($primitive, ['string', 'email', 'timestamp', 'datetime', 'date', 'html', 'token'], true)) {
            return 'string';
        }
        if (in_array($primitive, ['unknown', 'any', 'never', 'null'], true)) {
            return $primitive;
        }
        if ($primitive === 'object' || $primitive === 'record') {
            return 'Record<string, unknown>';
        }
        if (isset($schema['resources'][$descriptor]['typescript'])) {
            return $schema['resources'][$descriptor]['typescript'];
        }
        if (isset($schema['models'][$descriptor])) {
            return export2svelte_pascal($descriptor);
        }
        if (isset($schema['responseTypes'][$descriptor])) {
            return export2svelte_ts_type_name($descriptor);
        }
        return 'unknown';
    }

    if (!is_array($descriptor)) {
        return 'unknown';
    }
    if (export2svelte_is_list($descriptor)) {
        $types = array_map(
            static fn($item) => export2svelte_response_ts_type($item, $schema),
            $descriptor
        );
        return $types ? implode(' | ', array_values(array_unique($types))) : 'unknown';
    }
    if (isset($descriptor['ref'])) {
        return export2svelte_response_ts_type((string) $descriptor['ref'], $schema);
    }

    $type = strtolower((string) ($descriptor['type'] ?? (isset($descriptor['fields']) ? 'object' : 'unknown')));
    if ($type === 'array') {
        $result = 'Array<' . export2svelte_response_ts_type($descriptor['items'] ?? 'unknown', $schema) . '>';
    } elseif ($type === 'object') {
        $properties = [];
        foreach (is_array($descriptor['fields'] ?? null) ? $descriptor['fields'] : [] as $name => $field) {
            $fieldConfig = is_array($field) ? $field : ['type' => $field];
            $optional = empty($fieldConfig['required']) ? '?' : '';
            $properties[] = export2svelte_ts_property($name) . $optional . ': ' . export2svelte_response_ts_type($fieldConfig, $schema);
        }
        $result = $properties ? ('{ ' . implode('; ', $properties) . ' }') : 'Record<string, never>';
    } elseif ($type === 'model') {
        $result = export2svelte_response_ts_type((string) ($descriptor['model'] ?? ''), $schema);
    } elseif ($type === 'union') {
        $result = export2svelte_response_ts_type($descriptor['variants'] ?? [], $schema);
    } elseif ($type === 'literal') {
        $result = json_encode($descriptor['value'] ?? null, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    } else {
        $result = export2svelte_response_ts_type($type, $schema);
    }
    if (!empty($descriptor['nullable']) && !str_contains($result, 'null')) {
        $result .= ' | null';
    }
    return $result;
}

function export2svelte_input_field_ts_type($name, $config, $schema)
{
    $primary = $schema['primaryResource'];
    $resourceField = $primary !== null ? ($schema['resources'][$primary]['fields'][$name] ?? null) : null;
    return $resourceField
        ? export2svelte_field_ts_type($resourceField, true)
        : export2svelte_input_ts_type($config['type'] ?? 'string');
}

function export2svelte_output_schema($schema)
{
    $objectIfEmpty = static function (&$value) {
        if (is_array($value) && $value === []) {
            $value = new stdClass();
        }
    };

    $objectIfEmpty($schema['route']['query']['fields']);
    $objectIfEmpty($schema['route']['query']['config']);
    $objectIfEmpty($schema['route']['aliases']);
    $objectIfEmpty($schema['route']['write']);
    $objectIfEmpty($schema['route']['custom']);
    $objectIfEmpty($schema['route']['responses']);
    $objectIfEmpty($schema['route']['commands']);
    $objectIfEmpty($schema['route']['invalidations']);

    if (is_array($schema['route']['commands'])) {
        foreach ($schema['route']['commands'] as &$command) {
            if (isset($command['input']['fields'])) {
                $objectIfEmpty($command['input']['fields']);
            }
        }
        unset($command);
    }

    if (empty($schema['route']['input'])) {
        $schema['route']['input'] = new stdClass();
    } else {
        foreach ($schema['route']['input'] as &$input) {
            $input['fields'] = $input['fields'] ?? [];
            if (empty($input['fields'])) {
                $input['fields'] = new stdClass();
                continue;
            }
            foreach ($input['fields'] as &$fieldConfig) {
                $objectIfEmpty($fieldConfig);
            }
            unset($fieldConfig);
        }
        unset($input);
    }

    foreach ($schema['resources'] as &$resource) {
        foreach (['fields', 'modelFields', 'initialData', 'initialInput', 'inputFields'] as $key) {
            $objectIfEmpty($resource[$key]);
        }
    }
    unset($resource);
    foreach ($schema['models'] as &$model) {
        if (isset($model['fields'])) {
            $objectIfEmpty($model['fields']);
        }
    }
    unset($model);
    foreach (['resources', 'models', 'modelTypes', 'responseTypes'] as $key) {
        $objectIfEmpty($schema[$key]);
    }
    return $schema;
}

function export2svelte_pick($value, $keys)
{
    $result = [];
    foreach ($keys as $key) {
        if (is_array($value) && array_key_exists($key, $value)) {
            $result[$key] = $value[$key];
        }
    }
    return $result;
}

function export2svelte_object($value)
{
    return is_array($value) && $value === [] ? new stdClass() : $value;
}

function export2svelte_runtime_input_field($field)
{
    return export2svelte_object(export2svelte_pick($field, [
        'type',
        'required',
        'default',
        'values',
        'empty_as_null',
        'message',
        'required_message',
    ]));
}

function export2svelte_runtime_field($field)
{
    $runtime = export2svelte_pick($field, [
        'modelType',
        'required',
        'options',
        'relation',
        'transforms',
        'validation',
    ]);
    $runtime['modelType'] = (string) ($runtime['modelType'] ?? 'string');
    $runtime['required'] = !empty($runtime['required']);
    $runtime['options'] = is_array($runtime['options'] ?? null) ? array_values($runtime['options']) : [];
    $runtime['transforms'] = array_map(
        fn ($effect) => export2svelte_object(export2svelte_pick($effect, [
            'rule',
            'name',
            'arguments',
            'client',
        ])),
        is_array($runtime['transforms'] ?? null) ? array_values($runtime['transforms']) : []
    );
    $runtime['validation'] = array_map(
        fn ($effect) => export2svelte_object(export2svelte_pick($effect, [
            'rule',
            'name',
            'arguments',
            'client',
        ])),
        is_array($runtime['validation'] ?? null) ? array_values($runtime['validation']) : []
    );
    if (is_array($runtime['relation'] ?? null)) {
        $runtime['relation'] = export2svelte_pick($runtime['relation'], ['kind', 'table', 'key']);
    }
    return $runtime;
}

function export2svelte_runtime_definition($schema)
{
    $primary = $schema['primaryResource'] ?? null;
    $fields = [];
    $pendingModels = $primary !== null ? [$primary] : [];
    $seenModels = [];
    while ($pendingModels) {
        $modelName = array_shift($pendingModels);
        if (isset($seenModels[$modelName])) {
            continue;
        }
        $seenModels[$modelName] = true;
        $modelFields = $modelName === $primary && isset($schema['resources'][$modelName])
            ? ($schema['resources'][$modelName]['fields'] ?? [])
            : ($schema['models'][$modelName]['fields'] ?? []);
        foreach ($modelFields as $fieldName => $field) {
            $fields[$modelName][$fieldName] = export2svelte_runtime_field($field);
            if (($field['modelType'] ?? '') === 'rkey') {
                $relatedTable = (string) ($field['relation']['table'] ?? '');
                if ($relatedTable !== '' && !isset($seenModels[$relatedTable])) {
                    $pendingModels[] = $relatedTable;
                }
            }
        }
    }

    $input = [];
    foreach ($schema['route']['input'] ?? [] as $method => $config) {
        foreach ($config['fields'] ?? [] as $fieldName => $field) {
            $input[strtoupper((string) $method)][$fieldName] = export2svelte_runtime_input_field($field);
        }
    }

    $commands = [];
    foreach ($schema['route']['commands'] ?? [] as $name => $command) {
        $commandFields = [];
        foreach ($command['input']['fields'] ?? [] as $fieldName => $field) {
            $commandFields[$fieldName] = export2svelte_runtime_input_field($field);
        }
        $commands[$name] = [
            'method' => strtoupper((string) ($command['method'] ?? 'POST')),
            'fields' => $commandFields,
            'invalidates' => array_values($command['invalidates'] ?? []),
        ];
    }

    $resource = $primary !== null ? ($schema['resources'][$primary] ?? []) : [];
    $initialInput = $resource['initialInput'] ?? [];
    foreach ($schema['route']['input']['POST']['fields'] ?? [] as $fieldName => $field) {
        if (array_key_exists('default', $field)) {
            $initialInput[$fieldName] = $field['default'];
        }
    }
    return [
        'path' => (string) ($schema['route']['path'] ?? ''),
        'methods' => array_values($schema['route']['methods'] ?? []),
        'pathParameterSeparator' => (string) ($schema['route']['pathParameterSeparator'] ?? '//'),
        'contentType' => (string) ($schema['route']['contentType'] ?? 'application/json'),
        'primaryResource' => $primary,
        'initialData' => export2svelte_object($resource['initialData'] ?? []),
        'initialInput' => export2svelte_object($initialInput),
        'fields' => export2svelte_object($fields),
        'input' => export2svelte_object($input),
        'aliases' => export2svelte_object($schema['route']['aliases'] ?? []),
        'commands' => export2svelte_object($commands),
        'invalidations' => export2svelte_object($schema['route']['invalidations'] ?? []),
    ];
}

function export2svelte_field_ui_metadata($schema)
{
    $primary = $schema['primaryResource'] ?? null;
    $resource = $primary !== null ? ($schema['resources'][$primary] ?? []) : [];
    $postFields = $schema['route']['input']['POST']['fields'] ?? [];
    $fieldNames = array_values(array_unique(array_merge(
        array_keys($resource['fields'] ?? []),
        array_keys($postFields)
    )));
    sort($fieldNames);

    $options = [];
    $constraints = [];
    foreach ($fieldNames as $fieldName) {
        $field = $resource['fields'][$fieldName] ?? [];
        $input = $postFields[$fieldName] ?? [];
        $values = is_array($input['values'] ?? null) && count($input['values'])
            ? array_values($input['values'])
            : array_values(is_array($field['options'] ?? null) ? $field['options'] : []);
        if ($values) {
            $options[$fieldName] = $values;
        }

        $fieldConstraints = [];
        if (!empty($input['required']) || !empty($field['required'])) {
            $fieldConstraints['required'] = true;
        }
        foreach ($field['validation'] ?? [] as $effect) {
            $rule = (string) ($effect['rule'] ?? '');
            $arguments = $effect['arguments'] ?? null;
            if ($rule === 'length') {
                $max = is_array($arguments)
                    ? ($arguments['max'] ?? ($arguments['length'] ?? null))
                    : $arguments;
                if (is_numeric($max) && floatval($max) > 0) {
                    $fieldConstraints['maxlength'] = intval($max);
                }
            } elseif ($rule === 'range' && is_array($arguments)) {
                if (isset($arguments['min']) && is_numeric($arguments['min'])) {
                    $fieldConstraints['min'] = floatval($arguments['min']);
                }
                if (isset($arguments['max']) && is_numeric($arguments['max'])) {
                    $fieldConstraints['max'] = floatval($arguments['max']);
                }
            }
        }
        if ($fieldConstraints) {
            $constraints[$fieldName] = $fieldConstraints;
        }
    }
    return [
        'options' => export2svelte_object($options),
        'constraints' => export2svelte_object($constraints),
    ];
}

function export2svelte_generate_typescript($schema)
{
    $routeName = $schema['route']['name'];
    $variableName = lcfirst($routeName);
    $primary = $schema['primaryResource'];
    $primaryType = $primary !== null ? export2svelte_pascal($primary) : ($routeName . 'Record');
    $lines = [
        'import {',
        '  createBackendClient,',
        '  createBackendStore,',
        '  prepareCompiledInput,',
        '  type ApiConfig,',
        '  type CompiledRoute,',
        '  type EntityReference,',
        '  type QueryValue',
        "} from './runtime';",
        '',
    ];

    foreach ($schema['resources'] as $resource) {
        $typeName = $resource['typescript'];
        $lines[] = 'export interface ' . $typeName . ' {';
        foreach ($resource['fields'] as $name => $field) {
            if (!empty($field['writeOnly'])) {
                continue;
            }
            $lines[] = '  ' . export2svelte_ts_property($name) . ': ' . export2svelte_field_ts_type($field) . ';';
        }
        $lines[] = '  [key: string]: unknown;';
        $lines[] = '}';
        $lines[] = '';
    }
    if ($primary === null) {
        $lines[] = 'export type ' . $primaryType . ' = Record<string, unknown>;';
        $lines[] = '';
    }

    foreach ($schema['responseTypes'] as $name => $descriptor) {
        $typeName = export2svelte_ts_type_name($name);
        $descriptor = is_array($descriptor) ? $descriptor : ['type' => $descriptor];
        $descriptorType = strtolower((string) ($descriptor['type'] ?? (isset($descriptor['fields']) ? 'object' : 'unknown')));
        if ($descriptorType === 'object') {
            $lines[] = 'export interface ' . $typeName . ' {';
            foreach (is_array($descriptor['fields'] ?? null) ? $descriptor['fields'] : [] as $fieldName => $fieldConfig) {
                $fieldConfig = is_array($fieldConfig) ? $fieldConfig : ['type' => $fieldConfig];
                $optional = empty($fieldConfig['required']) ? '?' : '';
                $lines[] = '  ' . export2svelte_ts_property($fieldName) . $optional . ': ' . export2svelte_response_ts_type($fieldConfig, $schema) . ';';
            }
            $lines[] = '}';
        } else {
            $lines[] = 'export type ' . $typeName . ' = ' . export2svelte_response_ts_type($descriptor, $schema) . ';';
        }
        $lines[] = '';
    }

    $inputFields = [];
    foreach ($schema['route']['input'] as $input) {
        foreach ($input['fields'] ?? [] as $name => $config) {
            $inputFields[$name] = export2svelte_merge($inputFields[$name] ?? [], $config);
        }
    }
    $postFields = $schema['route']['input']['POST']['fields'] ?? [];
    $lines[] = 'export interface ' . $routeName . 'Input {';
    foreach ($inputFields as $name => $config) {
        $type = export2svelte_input_field_ts_type($name, $config, $schema);
        $optional = empty($postFields[$name]['required']) ? '?' : '';
        $lines[] = '  ' . export2svelte_ts_property($name) . $optional . ': ' . $type . ';';
    }
    $lines[] = '  [key: string]: unknown;';
    $lines[] = '}';
    $lines[] = '';

    $commandTypeNames = [];
    foreach ($schema['route']['commands'] as $name => $command) {
        $suffix = preg_match('/^[A-Za-z_$][A-Za-z0-9_$]*$/', $name)
            ? ucfirst($name)
            : export2svelte_pascal($name);
        $inputType = $routeName . $suffix . 'CommandInput';
        $commandTypeNames[$name] = $inputType;
        $lines[] = 'export interface ' . $inputType . ' {';
        foreach ($command['input']['fields'] ?? [] as $fieldName => $config) {
            $optional = empty($config['required']) ? '?' : '';
            $lines[] = '  ' . export2svelte_ts_property($fieldName) . $optional . ': ' . export2svelte_input_field_ts_type($fieldName, $config, $schema) . ';';
        }
        $lines[] = '  [key: string]: unknown;';
        $lines[] = '}';
        $lines[] = '';
    }
    $lines[] = 'export interface ' . $routeName . 'CommandMap {';
    foreach ($schema['route']['commands'] as $name => $command) {
        $lines[] = '  ' . export2svelte_ts_property($name) . ': {';
        $lines[] = '    input: ' . $commandTypeNames[$name] . ';';
        $lines[] = '    output: ' . export2svelte_response_ts_type($command['response'] ?? 'unknown', $schema) . ';';
        $lines[] = '  };';
    }
    $lines[] = '}';
    $lines[] = 'export type ' . $routeName . 'CommandName = keyof ' . $routeName . 'CommandMap;';
    $lines[] = 'export type ' . $routeName . 'CommandInput<TName extends ' . $routeName . 'CommandName> = ' . $routeName . 'CommandMap[TName][\'input\'];';
    $lines[] = 'export type ' . $routeName . 'CommandOutput<TName extends ' . $routeName . 'CommandName> = ' . $routeName . 'CommandMap[TName][\'output\'];';
    $lines[] = '';
    $lines[] = 'export interface ' . $routeName . 'ResponseMap {';
    foreach ($schema['route']['responses'] as $operation => $descriptor) {
        $lines[] = '  ' . export2svelte_ts_property($operation) . ': ' . export2svelte_response_ts_type($descriptor, $schema) . ';';
    }
    $lines[] = '}';
    $lines[] = '';

    $queryFields = $schema['route']['query']['fields'] ?? [];
    $lines[] = 'export type ' . $routeName . 'Query = {';
    foreach ($queryFields as $name => $config) {
        $lines[] = '  ' . export2svelte_ts_property($name) . '?: ' . export2svelte_query_ts_type($config['type'] ?? 'string') . ';';
    }
    $lines[] = '} & Record<string, QueryValue>;';
    $lines[] = '';

    $runtimeJson = json_encode(
        export2svelte_runtime_definition($schema),
        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
    );
    $uiMetadata = export2svelte_field_ui_metadata($schema);
    $initialInput = json_encode(
        export2svelte_runtime_definition($schema)['initialInput'],
        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );
    $fieldOptions = json_encode(
        $uiMetadata['options'],
        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );
    $fieldConstraints = json_encode(
        $uiMetadata['constraints'],
        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );
    $lines[] = 'const routeDefinition: CompiledRoute = ' . $runtimeJson . ';';
    $lines[] = '';
    $lines[] = 'export const ' . $variableName . 'InitialInput: Partial<' . $routeName . 'Input> = ' . $initialInput . ';';
    $lines[] = '';
    $lines[] = 'export const ' . $variableName . 'FieldOptions = ' . $fieldOptions . ' as const;';
    $lines[] = '';
    $lines[] = 'export const ' . $variableName . 'FieldConstraints = ' . $fieldConstraints . ' as const;';
    $lines[] = '';
    if ($primary !== null) {
        $initial = json_encode(
            $schema['resources'][$primary]['initialData'],
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );
        $lines[] = 'export const initial' . $primaryType . ': ' . $primaryType . ' = ' . $initial . ';';
        $lines[] = '';
        $lines[] = 'export const create' . $primaryType . ' = (overrides: Partial<' . $primaryType . '> = {}): ' . $primaryType . ' => ({';
        $lines[] = '  ...initial' . $primaryType . ',';
        $lines[] = '  ...overrides';
        $lines[] = '});';
        $lines[] = '';
    }
    $lines[] = 'export const create' . $routeName . 'Input = (';
    $lines[] = '  overrides: Partial<' . $routeName . 'Input> = {}';
    $lines[] = '): ' . $routeName . 'Input => ({';
    $lines[] = '  ...' . $variableName . 'InitialInput,';
    $lines[] = '  ...overrides';
    $lines[] = '}) as ' . $routeName . 'Input;';
    $lines[] = '';
    $lines[] = 'export const prepare' . $routeName . 'Input = (';
    $lines[] = '  input: Record<string, unknown>,';
    $lines[] = "  method = 'POST'";
    $lines[] = ') => prepareCompiledInput(routeDefinition, input, method);';
    $lines[] = '';
    $lines[] = 'export const create' . $routeName . 'Client = (config: ApiConfig) =>';
    $lines[] = '  createBackendClient<' . $primaryType . ', ' . $routeName . 'Input, ' . $routeName . 'CommandMap>(routeDefinition, config);';
    $lines[] = '';
    $lines[] = 'export const create' . $routeName . 'Store = (config: ApiConfig) =>';
    $lines[] = '  createBackendStore<' . $primaryType . ', ' . $routeName . 'Input, ' . $routeName . 'CommandMap>(routeDefinition, config);';
    $lines[] = '';
    return implode("\n", $lines);
}

function export2svelte_generate_component($schema, $moduleFile)
{
    $templatePath = export2svelte_resource_path('templates/Resource.svelte');
    $template = is_readable($templatePath) ? file_get_contents($templatePath) : '';
    $routeName = $schema['route']['name'];
    $primary = $schema['primaryResource'];
    $recordType = $primary !== null ? export2svelte_pascal($primary) : ($routeName . 'Record');
    return strtr($template, [
        '__MODULE__' => './' . preg_replace('/\.ts$/', '', $moduleFile),
        '__ROUTE_NAME__' => $routeName,
        '__RECORD_TYPE__' => $recordType,
        '__CAN_LIST__' => !empty($schema['route']['operations']['list']) ? 'true' : 'false',
    ]);
}

function export2svelte_runtime_source()
{
    $path = export2svelte_resource_path('templates/runtime.ts');
    return is_readable($path) ? file_get_contents($path) : '';
}

function export2svelte_catalog_data($artifacts)
{
    $routes = [];
    $resources = [];
    $models = [];
    $modelTypes = [];
    $snippetEffects = [];

    foreach ($artifacts as $route => $artifact) {
        $schema = $artifact['schema'] ?? [];
        $routePath = (string) ($schema['route']['path'] ?? $route);
        $routes[$routePath] = [
            'version' => $schema['version'] ?? 1,
            'sourceHash' => $schema['sourceHash'] ?? ($artifact['sourceHash'] ?? ''),
            'route' => $schema['route'] ?? [],
            'primaryResource' => $schema['primaryResource'] ?? null,
            'responseTypes' => $schema['responseTypes'] ?? [],
            'warnings' => $schema['warnings'] ?? [],
        ];

        $primaryResource = $schema['primaryResource'] ?? null;
        if ($primaryResource !== null && isset($schema['resources'][$primaryResource])) {
            $resources[$routePath] = $schema['resources'][$primaryResource];
        }

        foreach ($schema['models'] ?? [] as $name => $model) {
            if (isset($models[$name]) && $models[$name] !== $model) {
                throw new RuntimeException('Uneinheitliches Modell im Exportkatalog: ' . $name);
            }
            $models[$name] = $model;
        }

        $routeModelTypes = $schema['modelTypes'] ?? [];
        if ($routeModelTypes) {
            if ($modelTypes && $modelTypes !== $routeModelTypes) {
                throw new RuntimeException('Uneinheitliche Modelltypen im Exportkatalog');
            }
            $modelTypes = $routeModelTypes;
        }

        if (!empty($schema['snippetEffects'])) {
            $snippetEffects[$routePath] = $schema['snippetEffects'];
        }
    }

    ksort($routes);
    ksort($resources);
    ksort($models);
    ksort($modelTypes);
    ksort($snippetEffects);

    return [
        'routes' => $routes,
        'resources' => $resources,
        'models' => $models,
        'modelTypes' => $modelTypes,
        'snippetEffects' => $snippetEffects,
    ];
}

function export2svelte_generate_routes_typescript($artifacts)
{
    $routes = [];
    foreach ($artifacts as $route => $artifact) {
        $schema = $artifact['schema'] ?? [];
        $routePath = (string) ($schema['route']['path'] ?? $route);
        $routes[$routePath] = [
            'methods' => array_values($schema['route']['methods'] ?? []),
            'pathParameterSeparator' => (string) ($schema['route']['pathParameterSeparator'] ?? '//'),
            'hasPathParameters' => !empty($schema['route']['pathParameters']),
            'contentType' => (string) ($schema['route']['contentType'] ?? 'application/json'),
        ];
    }
    ksort($routes);
    $json = json_encode(
        $routes,
        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
    );
    return implode("\n", [
        '// Generated by Datian export2svelte. Do not edit by hand.',
        '',
        'export const backendRoutes = ' . $json . ' as const;',
        '',
        'export type BackendRoutePath = keyof typeof backendRoutes;',
        '',
    ]);
}

function export2svelte_generate_agent_catalog_typescript($artifacts)
{
    $catalog = export2svelte_catalog_data($artifacts);
    $models = [];
    foreach ($catalog['models'] as $modelName => $model) {
        foreach ($model['fields'] ?? [] as $fieldName => $field) {
            $models[$modelName]['fields'][$fieldName] = export2svelte_pick($field, [
                'name',
                'modelType',
                'sensitive',
                'required',
                'serverControlled',
                'relation',
            ]);
            if (is_array($models[$modelName]['fields'][$fieldName]['relation'] ?? null)) {
                $models[$modelName]['fields'][$fieldName]['relation'] = export2svelte_pick(
                    $models[$modelName]['fields'][$fieldName]['relation'],
                    ['kind', 'table', 'key']
                );
            }
        }
    }

    $routes = [];
    foreach ($catalog['routes'] as $routePath => $contract) {
        $routes[$routePath] = [
            'methods' => array_values($contract['route']['methods'] ?? []),
            'summary' => (string) ($contract['route']['summary'] ?? ''),
            'primaryResource' => $contract['primaryResource'] ?? null,
        ];
    }
    $encode = static fn($value) => json_encode(
        $value,
        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
    );
    return implode("\n", [
        '// Generated by Datian export2svelte for the in-app agent catalog. Do not edit by hand.',
        '',
        'export const backendAgentModels = ' . $encode($models) . ' as const;',
        '',
        'export const backendAgentRoutes = ' . $encode($routes) . ' as const;',
        '',
    ]);
}

function export2svelte_generate_catalog_json($artifacts)
{
    return json_encode(
        ['version' => 2] + export2svelte_catalog_data($artifacts),
        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
    ) . "\n";
}

function export2svelte_build_artifact($schema)
{
    $routeName = $schema['route']['name'];
    $slug = export2svelte_slug($schema['route']['path'] !== '' ? $schema['route']['path'] : 'index');
    $moduleFile = $slug . '.generated.ts';
    $componentFile = $routeName . 'Resource.svelte';
    $outputSchema = export2svelte_output_schema($schema);
    return [
        'route' => $schema['route']['path'],
        'name' => $routeName,
        'sourceHash' => $schema['sourceHash'],
        'schema' => $outputSchema,
        'files' => [
            'runtime.ts' => export2svelte_runtime_source(),
            $moduleFile => export2svelte_generate_typescript($schema),
            $componentFile => export2svelte_generate_component($schema, $moduleFile),
        ],
    ];
}

function export2svelte(
    $array,
    $methods = ['GET', 'POST', 'PATCH', 'PUT', 'DELETE'],
    $beforeOrHooks = [],
    $after = []
) {
    global $datian;

    $schema = export2svelte_build_schema($array, $methods, $beforeOrHooks, $after);
    $artifact = export2svelte_build_artifact($schema);
    $datian['response']['data']['export2svelte'] = $artifact;
    return $artifact;
}
