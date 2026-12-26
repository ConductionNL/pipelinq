# Link share contacts

## Why

keepiq's "Deel via link met een klant" dialog (keepiq change keepiq-share-sender, boards conduction/CnKqShareCreate) sends a secret to a contact person of a client, who often has no portal account. keepiq has no source for contact persons with an e-mail address and phone number: its handover directory answers portal subjects only. Coordinator decision 15 Dec 2026 08:12Z: keepiq asks with an event, pipelinq answers it from its contact persons, as the requesting user.

## What changes

- `LinkShareContactsListener` answers `OCA\Keepiq\Event\LinkShare\LinkShareContactsRequestedEvent` (registered by class name, so nothing happens without keepiq) with rows `{name, email, phone?}` for the contact persons matching the search text.
- The read goes through OpenRegister with RBAC and multitenancy on, as the session user, and only when that user is the one keepiq asks for. Unconfigured, failing or foreign questions answer no rows.
- No schema change. Other contact fields (role, BSN, consent) never leave pipelinq.
