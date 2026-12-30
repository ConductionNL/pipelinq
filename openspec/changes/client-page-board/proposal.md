# The client page follows board PqCustomer

## Why
Board conduction/PqCustomer draws an organisation client's page with the contact-moment button as the header's primary action and a Contract card in the side column. Measured on 29 Dec 2026, the client page differs from the board in 16 places (pipelinq#6455). This change takes the first two.

## What changes
- Log contact is the client page's primary button and stands last among its quick actions, at the right end of the header.
- An organisation's side column shows a Contract card under Open tickets: the client's active or expiring sales contract that ends first, with its title, number and end date, linked to the contract page.

## Out of scope
- The Volgende actie and Ons team voor Zuiddrecht cards: the client schema has no account manager or consultant field yet.
- The tab set (Omgeving, Contract) and the body cards; they follow in the same story.
- Measuring the page with `./demo measure conduction`, which needs the workspace-demo stack.
