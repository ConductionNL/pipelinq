# Proposal: admin-tab-in-fragment

## Why

ADR-004 Settings (amended 29 Nov 2026, hydra change `admin-settings-tabs`, row 3) puts the open tab of every fleet admin page in the address fragment: `/settings/admin/pipelinq#portal`, not `?tab=portal`. A link to a tab is then a plain fragment, Back and Forward follow the tabs, and the shell does it for every app (nextcloud-vue#2487, `CnAdminSettingsShell` `tabInFragment`, first released in 2.259.0).

## What changes

- The admin shell gets `tabInFragment`; `@conduction/nextcloud-vue` is raised to `^2.259.0`.
- The page reads the open tab from the fragment. A link written before (`?tab=<id>`, optionally `#<section>`, such as the section links in `lib/Settings/connections.json` that integriq shows) is rewritten in place to `#<id>` before the shell reads the address, so it still opens its tab, and the page scrolls to the section it named once that renders.
- The till's link to the customer lookup tab becomes `#pos-lookup`.
- The seven tabs, their ids and their sections stay as they are (boards PqBeheer*).

## Not in this change

- Splitting `Settings.vue` into one component per tab, and folding `pos-lookup` into `pos` (the hydra table: "if the board agrees"): a follow-up, after the board says so.
