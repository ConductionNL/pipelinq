# Proposal: client-messages-in-the-customer-portal

## Why

Board zuidwaard/PtMessages draws Mijn Zuidwaard's messages page: Wilma Brands reads what Zuidwaard's
staff wrote to her (the fitter on the day of the installation, the adviser about the ISDE subsidy,
the finance office about an invoice, planning about her appointments) and her own question, with
"nieuw" on what she has not opened, the header badge counting those, and filter chips Alle / Nieuw /
Over mijn project / Facturen. The customer portal has no messages page for this audience yet
(demo-business-style NOTE, 5 Dec 2026).

Per the board note a conversation is a pipelinq ticket on the customer, and its messages are that
ticket's interactions from staff and from the customer.

## What changes

- A message is a portal interaction (`ticketType` interaction, `channel` portal) on the client's
  record. The ticket gets the fields the portal shows beside the text: `portalSender`,
  `portalAbout`, `portalAboutLink`, `portalTab` and `portalReadAt`.
- The customer contribution declares `myMessages`, a `kind: inbox` collection over those
  interactions, scoped by `clientRef`. Portaliq's own inbox merges it, so the existing Berichten
  page, unread count and about links work without a page of pipelinq's own.
- The Zuidwaard example set gives Wilma the board's six conversations, two of them new.

## Later in this change

- A conversation's earlier messages (Kees's line of 1 Dec and Wilma's of 30 Nov) shown in one
  thread: portaliq has no thread grouping in its inbox yet.
- A reply, with a file, that becomes a customer interaction on the same ticket.
- The filter chips on the portal's inbox, and the preferences block (e-mail per new message and a
  news opt-in; the board's SMS row is not built until an SMS transport exists, Ruben 5 Dec 2026).
