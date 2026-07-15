# Datian Core Working Guide

This repository is the application-independent Datian framework. Keep domain
models, authentication queries, product-specific routes, and application
integrations out of Core.

## Layout

- Root PHP files retain the procedural compatibility API used by existing apps.
- `resources/snippets/` contains generic runtime snippets and serve helpers.
- `resources/export2svelte/` contains generic exporter effects, model types, and templates.
- `scripts/export2svelte.php` is the reusable exporter CLI implementation.
- `skeleton/` is copied once for a new application; Core updates must never overwrite app files.
- `tests/` must run without an application checkout or application database.

## Rules

- Resolve app files through `datian_resolve_file()` and configured path roots; do not rely on the current working directory.
- Application paths take precedence over Core defaults.
- Preserve the existing procedural API unless a compatibility shim is provided.
- Add generic behavior here; keep product-specific behavior in the application repository.
- Do not add generated application contracts or secrets.

## Verification

```sh
php tests/run.php
find . -path './.git' -prune -o -name '*.php' -print0 | xargs -0 -n1 php -l
docker run --rm -v "$PWD:/app" -w /app composer:2 validate --strict --no-check-publish
```
