# Changelog

## Unreleased

- Fix model loading: `crud_include_model()` now registers models in the global `$datian` registry again, so `set()`/`get()` see field types and model snippets on fresh requests.
- Share owned-target validation and field lookups while preserving existing query and error behavior.
- Allow write payload fields to use validated context values and choose ID context keys by method.
- Extend owned-ID hooks with selected columns and a context row without changing existing defaults.
- Restored Datian as an independently consumable framework repository.
- Added explicit project path resolution with application overrides and Core fallbacks.
- Added the Svelte contract exporter, generic exporter resources, a neutral project skeleton, and standalone tests.
- Kept the procedural API compatible for existing Datian applications.
