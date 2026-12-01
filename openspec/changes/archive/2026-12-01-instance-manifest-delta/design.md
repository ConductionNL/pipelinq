# Design
- Format: the delta Buildiq writes, so a story's configuration moves to Buildiq unchanged once it is installed.
- Order: bundled manifest, structure profile, `manifest_delta`, Buildiq override. The install's delta is the
  administrator's default; Buildiq is the editor on top.
- Failure: the server drops anything that is not a JSON object; the client ignores a non-object and logs a merge that
  throws or names missing entries. The setting can never stop the app from booting.
- Labels in the delta pass through `t()` like every manifest label; a story may write them in its own language.
- Limit: arrays that `mergeManifestDelta` does not key (an index page's `queryPresets`) are replaced whole, so the KvK
  delta does not touch them yet. A nextcloud-vue change keys `queryPresets` by `id`; the preset titles follow then.
