# App settings for an installation

Some choices belong to an installation, not to a person. Set them with `occ`.

## The support note

On a person's first visit Pipelinq opens a short support note ("Steun Pipelinq": the App Store page, a feature request, a donation). An installation that should not show it, such as a demo or a customer that already pays for support, turns it off for everyone:

```sh
occ config:app:set pipelinq show_support_note --value=false
```

Any other value, or no value, keeps the note. Each person still sees it only once.

## Your own words in the navigation

`manifest_delta` holds a keyed delta over the app's manifest (the format Buildiq writes): rename or remove menu entries, retitle pages, change a list's columns. A municipality says "Inwoners en bedrijven" and "Vragen en meldingen"; a services company can say "Klanten" and "Tickets":

```sh
occ config:app:set pipelinq manifest_delta --value='{"menu":[{"id":"Clients","label":"Klanten"},{"id":"Tickets","label":"Tickets"}],"pages":[{"id":"Clients","title":"Klanten"},{"id":"Tickets","title":"Tickets"}]}'
```

Menu entries and pages merge by `id`; a list such as a page's `columns` is replaced as a whole. The example sets `kvk` and `conduction` (`lib/Settings/example-sets/`) carry complete examples.
