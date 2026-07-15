<?php

$datian['registry']['model_to_sql'] = [
    'id' => 'none',
    'int' => 'int',
    'position' => 'int',
    'word' => 'varchar',
    'bool' => 'bool',
    'enum' => 'int',
    'email' => 'varchar',
    'array' => 'text',
    'text' => 'text',
    'longtext' => 'longtext',
    'fkey' => 'int',
    'rkey' => 'none',
    'float' => 'float',
    'date' => 'date',
    'time' => 'time',
    'token' => 'varchar',
    'timestamp' => 'datetime',
    'password' => 'varchar',
];

$datian['registry']['sql_types'] = [
    'varchar' => 'VARCHAR(255)',
    'text' => 'TEXT',
    'longtext' => 'LONGTEXT',
    'int' => 'INT',
    'bool' => 'INT(1)',
    'date' => 'DATE',
    'time' => 'TIME',
    'float' => 'FLOAT',
    'datetime' => 'DATETIME',
];

$datian['registry']['input'] = [
    'id' => ['validate/type' => 'integer'],
    'position' => ['validate/type' => 'integer'],
    'word' => ['transform/trim' => [], 'validate/type' => 'string', 'validate/length' => 255],
    'password' => ['transform/encrypt' => ''],
    'text' => ['validate/type' => 'string'],
    'longtext' => ['validate/type' => 'string'],
    'enum' => ['validate/type' => 'integer'],
    'email' => ['transform/trim' => [], 'transform/lowercase' => [], 'validate/email' => ''],
    'int' => ['validate/type' => 'integer'],
    'bool' => ['validate/type' => 'integer', 'validate/range' => ['min' => 0, 'max' => 1]],
    'date' => ['validate/dateformat' => ''],
    'float' => ['validate/numeric' => ''],
];

$datian['registry']['output'] = [];

?>
