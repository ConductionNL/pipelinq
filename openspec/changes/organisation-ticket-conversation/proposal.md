# Proposal: organisation-ticket-conversation

## Summary

A client opens one of their organisation's tickets in the client portal and
reads and answers its conversation there (board conduction/PtTicket). The
organisation's ticket page already opens one ticket as a card (pipelinq#5243);
this adds the messages on it and a reply form above them.

## Motivation

Lane env-portal-tickets-r3 (pixel round 3, Mijn Conduction and Mijn
commonground.nu). The board shows one ticket as a conversation with a reply
form ("Je antwoord", "Verstuur antwoord"). The only reply path today is the
customer inbox (`replyToMessage`, scoped on `clientRef`), which an organisation
contact signing in with a `clientId` claim cannot use.

## What changes

- `clientRequests` declares a `messages` provider, `requestMessages`: the
  portal interactions (`ticketType` interaction, `channel` portal) whose
  `parentTicket` is the opened request, read from the request's own `client`
  only (`RequestConversation`). The portal calls it only after it proved the
  request is the subject's.
- `replyToRequest`: a `create` action with `recordField` `parentTicket`, so the
  form opens on the opened ticket. Kind, channel, direction, status and title
  are stamped server-side; the owner stamp writes the subject's own `clientId`
  into `client`. A `parentTicket` naming a foreign ticket only files a message
  in the caller's own scope and is never shown on that ticket.
- A reply is a portal interaction of the organisation, so it is also read
  back in the organisation's contactmomenten list (same scope and kind).
- `organisationRequests` ends with a `messages` block over `clientRequests`
  with `replyToRequest` as its ask action.

## Out of scope

Files on a reply (the create action carries none), the board's side column
(Details, Afspraak, Tijdlijn, Hoort bij) and "Zet op opgelost": portal layout
and a status action, later steps of the lane.
