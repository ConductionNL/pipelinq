# Tasks: one-portal-client-claim

- [x] 1.1 `myMessages` and its reply action scope on `clientId` (`PortalMessages::CLIENT_CLAIM`).
- [x] 1.2 `myQuotes`, `myQuoteLines` and `acceptQuote` scope on `clientId`.
- [x] 1.3 `PortalMessageController` and `PortalQuoteController` read the client from the assertion's `clientId`.
- [x] 1.4 PHPUnit: every client and customer declaration scopes on `clientId`, `contactId` or `customerUid`, never `clientRef`.
- [x] 2.1 portaliq Zuidwaard example set: `claims.pipelinq.clientId` for Wilma and Ahmed (portaliq PR).
- [x] 3.1 Archive this change after both PRs merge.
