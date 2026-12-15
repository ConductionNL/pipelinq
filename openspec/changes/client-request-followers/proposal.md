# Client request followers

## Why

Board conduction/PtTicket's Details card names who follows the ticket at the
client ("Volgers: Fatima el Idrissi, Bram Kok"). A ticket today has one
reporting `contact` and no way to say that more people of the client follow
it. The portal must not receive contact UUIDs, only the names.

## What changes

- A ticket gets `followers`: contact UUIDs of the client that staff add in the
  back office, besides the reporting `contact`.
- A ticket keeps `followerNames`: the full names of the reporting contact and
  the followers, reporter first, each once. `TicketFollowerNamesListener`
  writes it in memory on every save. Only a contact whose `client` is the
  ticket's own `client` counts; a ticket without a client names nobody. At
  most 20 contacts are read per ticket.
- `clientRequests` projects `followerNames` and shows it in the ticket card
  with the label "Volgers". `followers` and `contact` stay back.
- Ticket schema 1.24.0 (fragment named to merge after every earlier ticket
  fragment).

## Trade-off

The names are stored on the ticket, so a renamed contact shows on the
ticket's next save, not at once. In return the portal read does no contact
lookup per row, and the reader sees only names.

Portal followers (a client contact who follows a ticket from the portal
itself) are not part of this change: staff set the list.
