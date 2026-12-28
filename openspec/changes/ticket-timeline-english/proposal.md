## Why

A client who reads mijn.conduction.nl in English sees a ticket's timeline in Dutch: "Ontvangen", "In behandeling" and "Toegewezen aan Sam Pieters". pipelinq builds these entries without knowing the page language, and the portal can only swap an entry's words when it knows the exact text. A handler's name changes from ticket to ticket, so the portal cannot word the assignment entry itself.

## What changes

- Each entry of an organisation ticket's timeline keeps its Dutch `message` and also carries `messages`, its words per other language, as a site block carries `label` and `labels`.
- English words for every ticket status, and "Assigned to <name>" for a handler the ticket was given.
- Dutch reads as before.

## Out of scope

Showing the English words: portaliq picks `messages[<page language>]` over `message` in its timeline block. That is its own story in portaliq.

Source: ConductionNL/pipelinq#6249, split from ConductionNL/portaliq#5339.
