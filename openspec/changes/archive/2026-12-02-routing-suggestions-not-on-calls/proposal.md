# Routing suggestions stay off the call screen

## Why
The call screen (a ticket of type `interaction`, a contact moment) showed "Laden van suggesties mislukt" under Suggested agents. A contact moment is handled by whoever takes the call, so there is nobody to route it to. A colleague without the CRM right also got the error instead of nothing.

## What changes
- The ticket page's `routing-suggestions` body section carries `visibleWhen: ticketType neq interaction`.
- RoutingSuggestionPanel treats a 403 from the suggestions API as no suggestions, not as an error.

Generic: every install and story gets this; nothing is configured per story.
