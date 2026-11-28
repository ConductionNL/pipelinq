# Tasks: question-text-is-required-on-the-portal

- [x] **T1**: `PortalContributionProvider::questionActions()` names `requiredFields` on both actions
  - PHPUnit `PortalContributionProviderTest::testCitizenAndClientMayAskAndReply`
- [x] **T2**: Live check on the Zuiddrecht rehearsal: the dossier question form reads "Uw vraag" without "(niet verplicht)" and refuses an empty question before sending
  - Live 28 Nov 2026 (same sandbox, Sanne de Vries, a dossier made on Mijn dossiers): "Stel een vraag over dit dossier" labels the field "Uw vraag" (only Onderwerp reads "(niet verplicht)"); Vraag versturen without a question shows "Uw vraag is verplicht." and sends no request; with a question it posts `askAboutDossier` and reads "Uw vraag is verstuurd". Seen on the way, not this change: the seeded dossier "Fietspad Lindelaan" (`owner` sanne.devries, `@self.owner` __system__) is not listed on her Mijn dossiers.
