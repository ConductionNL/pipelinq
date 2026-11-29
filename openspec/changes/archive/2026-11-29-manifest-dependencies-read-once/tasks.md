# Tasks

## 1. Server

- [x] 1.1 `ManifestDependencies` (parse as before, local cache keyed on path + mtime + size); `Application::readManifestDependencies()` uses it.

## 2. Verification

- [x] 2.1 PHPUnit: `ManifestDependenciesTest` (entries parsed and malformed ones dropped; decoded once per file version; a broken cache only costs a decode).
- [x] 2.2 Live on the sandbox reference stack: pipelinq boot per page render before and after (excimer), in the PR body.
