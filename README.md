# Datian Core

Datian Core is the reusable PHP runtime behind Datian applications. It contains
the request/context runtime, CRUD and migration functions, the `serve()`
pipeline, generic snippets, and the Svelte/TypeScript contract exporter.

Application models, routes, authentication, and domain workflows stay in the
application repository. Application files override Core defaults through the
configured path roots.

## Requirements

- PHP 8.2 or newer
- `mysqli` and `json`
- MySQL or MariaDB for runtime and migration operations

## Project layout

The `skeleton/` directory is a neutral starter project. A Datian application
normally contains:

```text
index.php
bootstrap.php
env.php
settings/
model/
routes/
snippets/
export2svelte/
storage/
tests/
```

The skeleton is copied only when a project is created. Core updates never
overwrite application files.

## Installation

Until the package is registered on Packagist, configure the Git repository once
and require the development branch explicitly:

```sh
composer config repositories.datian-core vcs https://github.com/damianuhx/datian-core.git
composer require damianuhx/datian-core:dev-main
```

After tagged releases are published through Packagist, the normal
`composer require damianuhx/datian-core` command is sufficient.

The included `skeleton/index.php` supports both Composer installation and a
checkout at `datian-core/` for source development.

For an application that develops Core at the same time, a Git submodule keeps
the files directly editable while the application pins the tested Core commit:

```sh
git submodule add https://github.com/damianuhx/datian-core datian-core
git submodule update --init --recursive
```

Changes made inside `datian-core/` belong to the Core repository immediately.
They still need their own Core commit and push; the application then records
the tested Core commit as its submodule pointer.

## Exporting Svelte contracts

Run the exporter from the application root or pass the project explicitly:

```sh
php datian-core/scripts/export2svelte.php \
  --project=. \
  --output=../frontend/src/lib/generated/backend \
  --artifacts-output=../frontend/generated/backend-contracts
```

Application export definitions under `export2svelte/` take precedence over the
generic definitions and templates under `resources/export2svelte/`.

## Tests

```sh
php tests/run.php
```

The framework currently retains its procedural API so existing applications
can migrate without a behavioral rewrite. Namespaced APIs can be introduced
later behind compatibility functions.
