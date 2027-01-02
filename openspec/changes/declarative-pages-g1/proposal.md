# Declarative pages, group 1

Five hand-written pages become manifest config over shared widgets: Bulk changes, Prospects, Keyword intelligence, Competitor watches and Retention review (story 6510). Each page ships as its own slice.

## Slice 1: Bulk changes

The Bulk changes page is a declared index over the app's own endpoint `GET /api/bulk-changes`, which lists the caller's bulk changes to clients and contacts from OpenRegister's bulk jobs. Undo is a row action that previews what it would change (`GET /api/bulk-changes/{id}/undo-preview`), asks for a reason, and only then reverses and commits (`POST /api/bulk-changes/{id}/undo`). `BulkChangesView`, `BulkUndoDialog` and their row helpers are removed.
