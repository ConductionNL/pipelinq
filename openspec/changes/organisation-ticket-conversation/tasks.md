# Tasks: organisation-ticket-conversation

- [x] T1 `RequestConversation::messages()`: a request's portal interactions, own client only, as case message entries.
- [x] T2 `clientRequests.messages` provider `requestMessages` on the contribution provider.
- [x] T3 `replyToRequest` create action (recordField `parentTicket`, stamped kind/channel/direction, owner stamp `client` from `clientId`) and `clientRequestMessages` read-back collection.
- [x] T4 `organisationRequests` messages block with the reply as its ask action.
- [x] T5 Unit tests: RequestConversationTest, PortalContributionProviderTest, golden re-recorded.
