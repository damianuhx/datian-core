<?php

require_once dirname(__DIR__) . '/context.php';
require_once dirname(__DIR__) . '/crud.php';

function model_loading_assert($condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

$datian = ['registry' => ['models' => []]];
datian_configure_paths(dirname(__DIR__) . '/skeleton');

model_loading_assert(crud_include_model('product') === true, 'Skeleton-Modell wurde nicht gefunden.');
model_loading_assert(
    ($datian['registry']['models']['product']['name'] ?? null) === ['word'],
    'Modell wurde nicht im globalen Register eingetragen.'
);
model_loading_assert(crud_include_model('missing_model') === false, 'Fehlendes Modell muss false liefern.');
model_loading_assert(crud_include_model('../product') === false, 'Ungültiger Tabellenname muss false liefern.');

fwrite(STDOUT, "model_loading_test: ok\n");
