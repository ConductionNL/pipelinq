## Why

Ruben decided on 18 Dec how a client's contact gets into the client's portal: on pipelinq's client
page (board conduction/PqCustomer) each contact gets the action "Portaalaccount aanmaken". The
contact receives a mail with a link to set their own password, and the account is made on the
portal the client uses. Clients and contacts stay pipelinq's; portaliq has no Clients page. Today no
app draws that button, and the client does not record which portal it uses.

## What Changes

- **The client's portal.** A field `portal` on the client: the slug of the portaliq portal its
  people sign in to (today `mijn-conduction` or `mijn-commonground`). Its choices are the portals
  portaliq publishes, read through the existing integration, never a hard-coded list.
- **Portaalaccount aanmaken.** On the client page, each contact row gets "Portaalaccount aanmaken",
  drawn only when portaliq answers that the client's portal can take accounts
  (`GET /api/accounts/for-object?portal=<slug>`). It posts the contact, the client's portal and the
  contact's address to `POST /api/accounts/for-object`, with claim fields that map the contact to
  its client, so the portal shows that client's tickets and environment.
- **State and re-send.** Once an account exists the row shows "Uitgenodigd" or "Actief", and
  "Uitnodiging opnieuw sturen" while it is invited.
- **Seeds.** The conduction example set gives each client its portal, so the demo shows the flow.

Portaliq's part (the portal per ask, the set-password mail, the state and re-send, the no-access
page) is portaliq's change `client-account-invitation`; it merges first.

## Boards

conduction/PqCustomer (contact row action, state chip, re-send).

## Impact

- `lib/Settings/register.d/` (a fragment with `client.portal`), the ClientDetail page's contacts
  widget, a small action module and dialog, l10n (en, nl), the conduction example set.
