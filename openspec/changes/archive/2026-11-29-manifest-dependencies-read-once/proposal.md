# The manifest's dependency list is decoded once per file version

## What was wrong

On every Nextcloud page render with pipelinq enabled, `Application::boot()`
decodes the whole `src/manifest.json` (374 KB, the SPA configuration) to read its
`dependencies` list for the `dependency_statuses` initial state. That decode
costs ~2.4 ms of every page (excimer, core Dashboard, fleet install).

## What changes

- `ManifestDependencies` reads the ids exactly as before (string entries,
  object entries with an `id`; malformed entries drop out) and keeps them in the
  local memory cache, keyed on the file's path, modification time and size, for
  an hour. A deployed manifest is a new key and is read at once.
- Without a local cache, or when the cache fails, the manifest is decoded as before.
