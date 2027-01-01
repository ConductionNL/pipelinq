## Why

The Pipeline page (`/pipeline`) is a 2,800-line hand-written view, `PipelineBoardView`, registered as a `type: "custom"`
page. It draws its own header, actions, filter chips and cards instead of the fleet's shared page chrome. The library
now draws a board over an index page whose columns are the stages of a chosen parent record (nextcloud-vue#3774), so
the page can be manifest config over the Leads list.

## What changes

- The `Pipeline` page is removed as a page of its own: the Leads index page (the only index page over `lead`, ADR-097)
  gains the board view in place, and the Pipeline menu entry opens it with `?_view=board`. `/pipeline` and links by route
  name `Pipeline` redirect there.
- The pipeline selector is `board.narrow` on `pipeline`; the stage columns are the chosen pipeline's `stages`
  (`columnFields[].source.itemsPath`), with the stage limit (`maxItems`) and closed stages folded.
- The cards show the client, value and qualification score; a drop writes the new stage through the standard save.
- `@conduction/nextcloud-vue` moves to 2.313.0-dev.86, the first dev release carrying the board scoping and drop calls.
- Live updates follow the page's default `subscribe`. The Pipelines page stays in the settings menu for pipeline settings.
- Follow-up in later commits of this change: confirm a lead on no board lands in the library's "Elsewhere" column, then
  delete `PipelineBoardView` and its specs.
