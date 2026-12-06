# Design

- Format: the keyed delta Buildiq writes (`mergeManifestDelta`), merged after the structure profile.
- Renames: `MyWork` Mijn opvolging, `Queue` Opvolging team, `RelationsCaption` Relaties, `OrganisationsMenu`
  Organisaties (order 41, before Personen), `Clients` Personen with `query.type = person` (order 43),
  `ContactMomentsMenu` Contactmomenten (order 45). Page `Clients` titled Relaties.
- Removals: `ContactCaption`, `Tickets`, `AppointmentsMenu`, `Municipalities` (the board has none of them).
- Additions: caption `TrajectsCaption` Trajecten (50); `OnboardingsMenu` to the client list for organisations that are
  customers (51); `RenewalsMenu` to the contract list in its renewal window, `status = expiring` (52). Both pages stay
  routable in the simple profile even with their modules off.
- Primary action label Nieuw contactmoment; it still opens the request dialog, where a contact is registered.
