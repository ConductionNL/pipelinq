# Screens

- pipelinq/PqBeheerPortaal beheer, klantportaal: de openbare formulieren en waar ze heen gaan https://identity.conduction.nl/screens/board?id=pipelinq/PqBeheerPortaal
- pipelinq/PqIntakeFormulier intakeformulieren: Forms koppelen, bestemming en publiceren https://identity.conduction.nl/screens/board?id=pipelinq/PqIntakeFormulier
- pipelinq/PqWachtrij wachtrij: alle kanalen in één lijst https://identity.conduction.nl/screens/board?id=pipelinq/PqWachtrij
- pipelinq has no board of its own for the visitor's form: it lives on an external site or a portaliq page.
- Board note, PqIntakeFormulier (decision of 29 Nov 2026 on task 3.5, option b): the board's 'Nieuw publiek formulier' button and the address `/apps/pipelinq/f/<key>` are not built. Pipelinq hosts no public form; a form without a Nextcloud Forms link is shown with Source 'Een externe website' and is fed by `POST /api/web-forms/<key>/submit`.

Components: CnAdminSettingsShell, CnAppNav, CnBreadcrumbs, CnBuildiqEditButton, CnDataTable, CnDetailCard, CnDetailGrid, CnKpiGrid, CnNoteCard, CnPageHeader, CnSegmentedControl, CnSettingsPage, CnSettingsSection, CnStatsBlock, CnStatusBadge, CnTabs, CnTeamWorkloadWidget, CnWorkQueue
