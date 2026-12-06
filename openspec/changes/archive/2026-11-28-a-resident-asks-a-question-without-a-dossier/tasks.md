# Tasks: a-resident-asks-a-question-without-a-dossier

- [x] **T1**: `PortalContributionProvider::questionActions()` contributes `askQuestion`
  - PHPUnit `PortalContributionProviderTest::testAResidentAsksAQuestionWithoutADossier`
- [x] **T2**: Live check on the Zuiddrecht rehearsal: `/contact/vraag` shows the form, and a sent question is listed under Mijn vragen
  - Live 28 Nov 2026 (sandbox NC 34 + MariaDB, OpenRegister main 90e8e364, portaliq/opencatalogi/dossiq/integriq development, pipelinq development, `occ portaliq:example-site:install zuiddrecht` + `occ openregister:example-set:install zuiddrecht`, demo sign-in as Sanne de Vries, Chromium): `/contact/vraag` shows Onderwerp and Uw vraag; sending empty names both as required and posts nothing; a filled question posts `askQuestion` (200), reads "Wij hebben uw vraag ontvangen", and Mijn vragen lists it as Ontvangen, Gesteld 28-11-2026.
