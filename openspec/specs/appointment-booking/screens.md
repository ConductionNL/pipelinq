# Screens

- pipelinq/PqAppointment afspraak https://identity.conduction.nl/screens/board?id=pipelinq/PqAppointment
- pipelinq/PqRescheduleAppointment boeking verzetten of annuleren https://identity.conduction.nl/screens/board?id=pipelinq/PqRescheduleAppointment
- pipelinq/PqAppointments afspraken https://identity.conduction.nl/screens/board?id=pipelinq/PqAppointments
- pipelinq/PqWalkIn inloopwachtrij https://identity.conduction.nl/screens/board?id=pipelinq/PqWalkIn (queue numbers and the number being called, REQ-APT-012)
- pipelinq/PqResource resource https://identity.conduction.nl/screens/board?id=pipelinq/PqResource
- pipelinq/PqService dienst https://identity.conduction.nl/screens/board?id=pipelinq/PqService
- pipelinq/PqServices diensten en resources (geavanceerd) https://identity.conduction.nl/screens/board?id=pipelinq/PqServices
- portaliq/MakeAppointment Mijn Zuiddrecht: afspraak maken, datum en tijdslot (REQ-APT-005A) https://identity.conduction.nl/screens/board?id=portaliq/MakeAppointment
- portaliq/AppointmentConfirmation Mijn Zuiddrecht: bevestiging van de afspraak https://identity.conduction.nl/screens/board?id=portaliq/AppointmentConfirmation
- PqBookingLink https://identity.conduction.nl/screens/board?id=pipelinq/PqBookingLink (the personal booking link and the recipient's slot page, meeting-link; the booker's own appointment page `/book/{token}/appointment/{ref}`, opened from the confirmation mail, follows this board's look: the guest box with 'Your appointment with <owner>', the slot line in bold, How and About, then Pick another moment (primary) and Cancel appointment side by side. No separate board is drawn for it: FINISH-ORDER decision 29 Nov 2026, booking link reschedule/cancel option (a))

Components: CnActionButtons, CnActionsBar, CnActionsMenu, CnAppNav, CnAuditTrailCard, CnBreadcrumbs, CnBuildiqEditButton, CnDataTable, CnDetailCard, CnDetailGrid, CnDetailPage, CnFilterBar, CnFormDialog, CnIndexPage, CnKpiGrid, CnObjectCalendar, CnPageHeader, CnPagination, CnQuickFilterBar, CnRelatedCollections, CnRowActions, CnSettingsPage, CnSettingsSection, CnStatsBlock, CnStatusBadge, CnTabs
