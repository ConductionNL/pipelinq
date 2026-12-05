# Design: call-screen-side-column

- The person is found by `contactsUid` (the address-book UID the CTI or the agent stamps on a contact moment) among the
  clients of type person, not by the ticket's `contact`, because a contact moment about a company names the company as
  its client and the caller only by UID.
- Running cases reuse the client-cases endpoint ClientDetail reads, with `status: open`, so case visibility stays the
  case app's decision (ADR-048, no app id here).
- Earlier contact moments are the client's interaction tickets with `occurredAt` before this one.
- The note and task go to OpenRegister's generic `/notes` and `/tasks` on the case object: every case app gets them
  without an endpoint of its own. Permission asked is `update` on the case schema. The task form has no assignee:
  OpenRegister's task create takes an assignee only inside `fields`, which the endpoint form cannot nest; the task lands
  on the case, where the handler sees it.
- The side cards live in the simple overlay, not the full page: the full structure is pinned to today's page (no side
  column), and the simple page is the one whose side column the boards draw.
