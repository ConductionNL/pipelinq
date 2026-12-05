# Tasks: client-messages-in-the-customer-portal

- [x] **T01**: ticket 1.11.0 gets `portalSender`, `portalAbout`, `portalAboutLink`, `portalTab`, `portalReadAt` (register.d fragment)
- [x] **T02**: `PortalMessages::collection()`: the customer contribution's `myMessages` inbox over the client's portal interactions, scoped by `clientRef`, only the portal fields projected (REQ-CMP-001)
  - PHPUnit `PortalMessagesTest`, `PortalContributionProviderTest`, golden updated
- [x] **T03**: Zuidwaard example set: Wilma's six conversations as drawn, Kees and Joost unread (badge 2) (REQ-CMP-002)
  - PHPUnit `ZuidwaardExampleSetTest::testWilmaReadsSixPortalMessagesTwoOfThemNew`
- [x] **T04**: Live: Nextcloud 34 + PostgreSQL 16 with OpenRegister, portaliq, pipelinq and shillinq; Wilma signs in to Mijn Zuidwaard and Berichten lists her six messages newest first, two new, each with sender and about line
  - Verified 5 Dec 2026 at 1440 and 390: badge 2, six messages, five about lines, the overview's Nieuwe berichten reads Kees and Joost, Markeren als gelezen writes `portalReadAt` (badge 1 after a reload), no page errors. planninq was not installed, so the about links to Mijn project open an empty page there
- [x] **T05**: Threads: a conversation's earlier messages under its newest one (portaliq inbox grouping; Kees's 1 Dec and Wilma's 30 Nov lines in the Kees thread) (REQ-CMP-004)
  - `myMessages` names `threadField: parentTicket` and projects it; the Zuidwaard set gets Wilma's question of 30 Nov and Kees's answer of 1 Dec, and Kees's message of today names that question as its conversation. Portaliq's side is its change an-inbox-shows-a-conversation-once (`threadField` served as `thread`, the list by newest message, "Eerder in dit gesprek")
  - PHPUnit `PortalMessagesTest`, `PortalContributionProviderTest` (golden), `ZuidwaardExampleSetTest::testWilmaReadsSixPortalMessagesTwoOfThemNew`
- [x] **T06**: A reply with a file becomes an inbound portal interaction on the same ticket that the staff member sees in Pipelinq (REQ-CMP-003)
  - `replyToMessage` on `myMessages` (files: up to 5), `POST /api/portal/messages/reply`, `PortalMessageReply`; PHPUnit `PortalMessageReplyTest`, `PortalMessageControllerTest`, `PortalMessagesTest`, golden updated
- [ ] **T07**: The filter chips Alle / Nieuw / Over mijn project / Facturen on Mijn Zuidwaard's Berichten, and the preferences block from the portal account's notification settings
  - Chips done 5 Dec 2026: Mijn Zuidwaard already turned the inbox tabs on (`inboxTabs`) and words them Alle / Nieuw; portaliq's an-inbox-shows-a-conversation-once gives every chip its count, so they read as the board: Alle (6), Nieuw (2), Over mijn project (4), Facturen (1)
  - Preferences block per Ruben's answer (5 Dec 2026, option a: only what sends): the e-mail toggle per new message (exists) plus a news opt-in; no SMS row, no appointment reminder (REQ-CMP-005). The customer contribution declares `pipelinq.news`; `PortalNewsNotice` + `occ pipelinq:portal:news` write the news message; portaliq's a-resident-opts-in-to-news offers the News row (off by default) and e-mails news only after the opt-in
  - PHPUnit `PortalNewsNoticeTest`, `PortalContributionProviderTest::testTheAnswerNoticeIsADeclaredKeyNotAChangeRule`, golden updated
