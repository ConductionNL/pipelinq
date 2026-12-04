# Proposal: mail-entry-translations-on-demand

## Why

`MailCreateDialogListener` added pipelinq's whole translation catalogue
(`l10n/nl.js`, 0.9 MB) to every Mail page, next to the small entry that only
registers the New ticket / New lead dialogs with OpenRegister's Mail panel.
`Util::addScript()` would add it with the entry anyway, unless the file name
holds "l10n". The page used two strings of it (the section titles) until the
reader opens a dialog.

## What

The entry is written and added as `pipelinq-mail-create-dialog-l10nOnDemand.js`
and the listener no longer adds the catalogue. It carries the two section
titles, translated on the server (`mailCreateTitles` initial state), and a
dialog loads the catalogue in the page's language (next to the entry, same
cache key and CSP nonce) when it opens, before it renders.
