# The ticket conversation names the handler in full

## Why

Board conduction/PtTicket draws the staff posts in a ticket's conversation as "Jules Bakker" with the initials "JB". The conversation showed "Jules" and "J": answers took `handlerName`, the first word of the assignee's display name. The ticket's Tijdlijn already reads the full display name from `assignments` ("Toegewezen aan Jules Bakker"), so the portal already shows the full name of who handles the ticket; the conversation was the only place that cut it short.

## What changes

- `RequestConversation` names the sender of a handler's answers with the full display name of the latest entry in the ticket's `assignments`, when that entry's first word is the ticket's current `handlerName`. Otherwise (no assignments, or the latest assignment is someone else) it keeps `handlerName`.
- A `portalSender` the handler chose still wins.
- No register or schema change: both fields already exist on the ticket.

## Decision

The first-name rule (requirement "An organisation reads who handles its request, by first name") stays for the ticket card and the tickets table. Only the conversation uses the full name, because the Tijdlijn on the same page already does, and the board asks for it.

## Out of scope

The role line under the name ("Conduction support") is portal configuration in portaliq, not a pipelinq field.
