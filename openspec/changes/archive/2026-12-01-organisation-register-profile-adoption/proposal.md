# pipelinq adopts the registered-organisation profile and the shared organisation page

## Why

kvk/PqOnderneming is the same board as kvk/DqOnderneming plus a contact moments card. Contact person and organisation
screens are (almost) identical across the fleet (Ruben, 11 Oct). OpenRegister names the register facts once
(openregister `openspec/changes/organisation-register-profile`) and nextcloud-vue ships the page once
(`cn:organisation-detail`, nextcloud-vue `openspec/changes/organisation-page-template`).

## What changes

- `client` (1.10.0) carries every property of the `registered-organisation` profile. All optional, additive.
- A new page `OrganisationDetail` (`/organisations/:id`) is an instance of `cn:organisation-detail` over `client`
  (`src/manifest.d/90-organisation-page.json`). Pipelinq adds only its own parts: the contact moments (side card and
  tab), Log contact, a link back to the client record, the address and e-mail facts, and its contact persons list.
- The client page links to it for an organisation ("Organisation page").
- Needs the nextcloud-vue release that ships the template; the lock is bumped in this change.
