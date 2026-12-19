# The Conduction set

Conduction's own house style as boards: the flagship behind `?ds=conduction`, the default of the gallery. Lane A (12 Dec 2026) drew the parts, the component sheet, the app shell and the public landing page. Lane B draws the client portal and the internal boards on the parts below. The token record and the AA table are in [`tokens/README.md`](tokens/README.md).

## Parts you import

| part | `dc-import` | props | what it is |
|---|---|---|---|
| `Header` | `<dc-import name="Header" app="dossiq" active="Dossiq" hint-size="100%,64px"></dc-import>` | `app` (dossiq, pipelinq, launchpad, files, portaliq, openregister, opencatalogi, or any label), `active` (the pinned app that carries the white underline), `create` (`uit` hides the orange New button), `menu="open"` (highlights the app menu button), `user`, `initials`, `role`, `notifications`, `placeholder` | the cobalt workspace top bar, 64 px: white emblem, mono organisation line (`data-sc-org`, filled by the chosen system), app name, app menu, pinned apps, search, the one orange (New), notifications with a hex counter, the account with a hex avatar, a hex mesh at the right |
| `Sidebar` | `<dc-import name="Sidebar" app="dossiq" active="Mijn zaken" hint-size="264px,836px"></dc-import>` inside a `flex: 0 0 264px` column | `app` (dossiq, pipelinq; add an entry in `APPS` for another app), `active` (label of the current row, or `Instellingen`) | the white 264 px sidebar: primary button, groups with mono eyebrows, the selected row on cobalt-100 with a straight 3 px rail, counters, My views with hex bullets, a hex divider, Help and Settings. Give the host column `min-height: 100%` so it stretches |
| `SiteHeader` | `<dc-import name="SiteHeader" active="Apps" cta="Installeer" hint-size="100%,81px"></dc-import>` | `active` (menu label), `cta` (button text), `login` (text of the sign-in link, default `Inloggen`) | the white site header: emblem, wordmark (`data-sc-logo`, swapped per system), five menu items, NL/EN, the sign-in link to Mijn Conduction (`PtSignIn`), one cobalt button |
| `Hero` | `<dc-import name="Hero" title="..." title2="..." lede="..." primary="..." secondary="..." eyebrow="..." hint-size="100%,620px"></dc-import>` | every text is a prop; the ring of six app hexes around the white emblem is fixed | the cobalt hero: mesh on the right half, orange hex bullet eyebrow, two-line title, orange primary CTA (the sanctioned exception on cobalt), white ghost CTA, three key figures |
| `SiteFooter` | `<dc-import name="SiteFooter" hint-size="100%,420px"></dc-import>` | none | the footer as a `<div role="contentinfo">` (theme.js replaces every `<footer>`): cobalt-900 ground, mesh at the right, white emblem and wordmark, four columns, social buttons, two ISO hexes, the legal line in mono |

Lane B (12 Dec 2026) added two portal parts on the same rules:

| part | `dc-import` | props | what it is |
|---|---|---|---|
| `PtHeader` | `<dc-import name="PtHeader" active="Tickets" hint-size="100%,73px"></dc-import>` | `active` (Overzicht, Tickets, Documenten, Berichten, Omgeving, Team), `user`, `initials`, `org`, `notifications` | the white 72 px head of Mijn Conduction: emblem, mono organisation line (`data-sc-org`), the portal name, six menu items with kobalt counters, notifications with a hex counter, Help, the customer's account with a kobalt hex avatar |
| `PtFooter` | `<dc-import name="PtFooter" hint-size="100%,73px"></dc-import>` | none | the white portal foot as a `<div role="contentinfo">`: grey emblem, five links, the system status with a forest hex, the legal line in mono |

The dashboard hero (12 Dec 2026, the Conduction answer to the Common Ground "Vandaag eerst" panel):

| part | `dc-import` | props | what it is |
|---|---|---|---|
| `TodayFirst` | `<dc-import name="TodayFirst" date="..." name-of="Noor" summary="..." primary="..." primary-href="Shell.dc.html" secondary="..." items="{{ first }}" hint-size="100%,272px"></dc-import>` | `date` (eyebrow), `greeting` (default `Goedemorgen`), `name-of` (the first name; `name` is reserved by `dc-import`), `summary` (one sentence built from counts), `primary` + `primary-href`, `secondary` + `secondary-href`, `label` (card title, default `Vandaag eerst`), `items` (a list of up to three `{title, ref, href, severity}`; `severity` is `urgent`, `normal` or `low`) | the cobalt panel a dashboard opens with: mono date with an orange hex bullet, 32 px greeting, the summary on cobalt-100, the orange primary button and a white ghost button, the hex mesh in the corner, and at the right the white card with up to three priorities, each a pointy-top hex number (urgent orange, normal cobalt, low cobalt-100), the title and a reference or time in mono. Under 720 px it stacks |

A portal page is `PtHeader`, a white title bar (`cn-wrap` of 1280 px, eyebrow with hex bullet, 32 px h1, one-line lede, the actions at the right, tabs when the page has views), the content on cobalt-50 as a grid of `1fr` plus a 340 to 380 px column of cards, then `PtFooter`. `PtHome.dc.html` is the one page with a kobalt head band (mesh at the right, the orange CTA) and key figures hanging over its edge. Block 11 of `Components.dc.html` holds the parts these boards added: key figure, step bar, agreement bar, timeline, conversation bubble, availability per day and the app tile. An internal board imports `Header` and `Sidebar` like `Shell`; `LpToday.dc.html` is the dashboard without a sidebar, `PqCustomer.dc.html` the Pipelinq customer page, `FirstRun.dc.html` the empty workspace.

`Shell.dc.html` shows Header and Sidebar around a page (eyebrow with hex bullet, title, actions, tabs, table with hex status and hex avatars, the selected row with rail, a team card, an empty state). Copy its `<main>` skeleton and its `<style>` block for an internal board. `Landing.dc.html` shows SiteHeader, Hero and SiteFooter around the public page; copy its section rhythm (80 px sections, `cn-wrap` of 1280 px, eyebrow + 40 px h2) for a portal board. `Components.dc.html` is the sheet to copy any single element from.

The portal has two customers on the same parts: `PtHome` is the overview of a municipality's information manager (Gemeente Zuiddrecht, environment hosted by Conduction, a consultant and an account manager), `PtHomeMkb` the overview of the IT lead of a 62-person engineering firm (Veldhuis Engineering) that hosts Nextcloud itself, installs the apps from the app store and has a light support contract with hours per month. Same `PtHeader` and `PtFooter`; the difference is in the content and the tone, not in the look. The customer's name is plain text, never `data-sc-org`: that attribute carries the provider's name (Conduction), which `theme.js` swaps per system.

## The rules, short

- **Colours are literals from `tokens/README.md`.** The flattener turns each into its `--sc-*` role (`CONDUCTION_ROLES` in `scripts/screens/flatten.py`), so a board follows `?ds=`. Use `#21468b` for anything that acts, `#1b3a75` for its hover and for the mesh on cobalt, `#dce3f0` for the selected row and the hex avatar, `#eef2f8` for the workspace ground, `#b6c2dd` for every hairline (rendered cobalt-100 in this system), `#8095bd` for a field's edge, `#0a172f` titles, `#152d5c` text, `#4d69a4` muted. Status colours and the two partner fills stay as they are.
- **One orange per component.** `#c64e0b` for orange text and buttons, `#f36c21` only as the hex bullet (a shape). On a cobalt surface the icon hex and the primary CTA both go orange, nothing else does.
- **Hexes are pointy-top, never rotated,** `clip-path: polygon(50% 0, 100% 25%, 100% 75%, 50% 100%, 0 75%, 0 25%)`, height = width / 0.866. Sizes in use: bullet 12x14, dot 10x12, avatar 28x32 / 36x41 / 48x55, app icon 48x55 / 56x64, logo cell 128x148 / 132x152. A background is an SVG `<pattern>` of `<polygon>` outlines (copy the `cn-mesh-*` block from Hero and give the pattern a new id per part), never a radial gradient, never rgba.
- **Radii:** 6 px on controls, 10 px on cards and panels, pills for chips and counters. A coloured rail is a straight 3 px inset shadow and the carrier squares that side.
- **Active tab or menu item:** a straight 3 px line with square ends, `box-shadow: inset 0 -3px 0` (cobalt on white, white on cobalt). The carrier squares the side the line is on: a pinned app in `Header` has `border-radius: 6px 6px 0 0` when it is current, a tab or site menu item has no radius at all. A line never bends round a rounded corner, and a `::after` bar is not the kit's way.
- **Type:** Figtree 700 for headings (−0.02 em), 600 for labels and buttons, 400 for text. IBM Plex Mono 500 at 11–12 px, uppercase via CSS, 0.08 em, for eyebrows, table headers, ids and key figures.
- **Logos on white.** A partner or client mark sits on a white hex or tile; only the Conduction emblem may sit on a cobalt one.
- **Copy:** `je`, sentence case, under 16 words, no em-dashes. Both languages: run `python3 scripts/screens/i18n.py extract --app conduction` after a board changes and fill the English in `preview/screens/i18n/en/conduction-<Board>.json`.

## Beweging (motion)

Block 13 of `Components.dc.html` shows the three tempos. Only solid shapes move (opacity and transform), never a gradient, never rgba, never the text someone is reading. Under `prefers-reduced-motion: reduce` every animation and transition is off and the hover transform is `none`.

| token | value | easing | what moves |
|---|---|---|---|
| `motion-fast` | 160 ms | `cubic-bezier(0.2, 0, 0, 1)` | hover: a KPI tile lifts 2 px (`translateY(-2px)`) and its hairline goes cobalt-300 `#8095bd`; the hex number in a `TodayFirst` row lifts 2 px; a row's background and a link's colour change |
| `motion-enter` | 320 ms | `cubic-bezier(0.2, 0, 0, 1)` | entrance, once per page load, `animation-fill-mode: both`: from `opacity: 0; translateY(8px)` (tiles and widget cards) or `translateY(6px)` (`TodayFirst` rows) |
| `motion-stagger` | 50 ms per tile, 70 ms per `TodayFirst` row | | `animation-delay` by position: KPI tiles 0 to 150 ms, widget cards 200 to 550 ms, the three priorities 0, 70, 140 ms |
| `motion-ambient` | 9 s loop, `infinite` | `ease-in-out` | the three solid hexes in the `TodayFirst` mesh: `opacity 1 → 0.45 → 1` and `translateY 0 → -6px → 0`, delays 0, -3 s, -6 s so they never move together. `transform-box: fill-box; transform-origin: center` on the SVG polygon. The hex outlines of the pattern stay still |

Not animated: the `Header` mesh (text sits on it), the Sidebar, tables, anything with a counter. A widget card (`section.cn-card`) only darkens its hairline on hover; it does not lift, because its rows are what the user reads.

## Register a new board

Add it to `canvas.json` (`rows`, `boards` with title and size, `notes.cap_<Board>`), build it with `python3 scripts/screens/build.py --only conduction-<Board>`, render it headless and look at it, then commit the source with `preview/screens/boards/conduction-<Board>.html`, the thumb, `screens.json` and `heights.json`.
