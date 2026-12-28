# Design: retire the in-app customer portal

## How the inventory was made

Every PHP class under `lib/` was put in a graph with an edge for each `use` import, each fully qualified name, each same-namespace class name and each `registerServiceAlias()` binding (interface to implementation). The composition roots (`Application`, `ContractBindings`, `ServiceRegistrar`, `PortalRegistrar`) were left out as edges, because they name every class.

A file is needed after the retirement when it is reachable from an entry point that survives: a controller, listener, job, command, repair step or setup check that no other class references, plus `lib/Portal/` itself. The in-app portal's controllers, its cleanup job and commands and its setup check were taken out as entry points. Three facts that static references do not show were added by reading the code:

1. **Five `Portal*` controllers are the contribution's endpoint-action receivers.** Portaliq forwards declared endpoint actions server to server to `/api/portal/*` (the `endpoint` values in `lib/Portal/PortalMessages.php`, `PortalQuestionActions.php`, `PortalQuotes.php`, `PortalTicketAnswer.php`, `PortalTicketApprove.php` and `PortalTicketResolve.php`), verified by `PortalAssertionVerifier`. Those controllers and what they use stay.
2. **`PortalRequestAttachments` is a hinge.** The receivers, `ConnectedMailFiler` and `QuoteSigningDocument` use only its file checks and storage (`checkedFile`, `storeOn`, `safeName`, `freeName`). Only `attach()` and `visibleTicket()` need `PortalRequestServiceInterface`, and through it the whole in-app request service, guard, scope resolver, delegation, audit and object repository. Split there, all of those fall away.
3. **`ResidentViewController` is half in-app.** Its staff preview shows a `bespoke` panel through `PortalRequestServiceInterface::previewDetail()` and `PortalTenantServiceInterface::getConfig()`, and a `portaliq` panel through the contribution. The bespoke half goes; the controller stays.

With those three, the needed set is exactly: `lib/Portal/*`, the contracts it reads, `ClientServiceLevels`, `ContractDocuments`, `MainRegisterReader`, `QuestionDetailService`, `RequestConversation`, `TicketFileNames`, the receivers and the services they use, and the news and answer notices that write the messages the contribution's notification rules announce.

## Verdicts

- **keep**: needed after the retirement and stays where it is.
- **move**: needed after the retirement, but it sits in the in-app area or carries in-app parts. The slice moves it out (or strips the in-app part) without changing what it does for the contribution.
- **remove**: reached only from the in-app portal. The slice deletes it, with its tests.

Slices: #6320 login and account, #6321 administration, tenants, delegation, audit, export and cleanup, #6322 the data screens and their services, including the moves. A slice deletes a file only when nothing left on main uses it: where a file in one slice is still used by a file of another slice, it goes out with its last user.

## Files

| File | Verdict | Slice | Why |
|---|---|---|---|
| `lib/BackgroundJob/PortalCleanupJob.php` | remove | #6321 | Reached only from the in-app portal. |
| `lib/Command/PortalCleanupCommand.php` | remove | #6321 | Reached only from the in-app portal. |
| `lib/Command/PortalNewsCommand.php` | keep | - | `occ` entry that posts the news the contribution's news rule announces. |
| `lib/Controller/PortalAccountController.php` | remove | #6320 | Reached only from the in-app portal. |
| `lib/Controller/PortalAdminController.php` | remove | #6321 | Reached only from the in-app portal. |
| `lib/Controller/PortalApiController.php` | remove | #6320 | Reached only from the in-app portal. |
| `lib/Controller/PortalAuditController.php` | remove | #6321 | Reached only from the in-app portal. |
| `lib/Controller/PortalAuthController.php` | remove | #6320 | Reached only from the in-app portal. |
| `lib/Controller/PortalController.php` | keep | - | Anonymous booking API (`/portal/api/booking/*`), HMAC-signed tokens, no portal login. Stays. |
| `lib/Controller/PortalDataController.php` | remove | #6322 | Reached only from the in-app portal. |
| `lib/Controller/PortalDelegationController.php` | remove | #6321 | Reached only from the in-app portal. |
| `lib/Controller/PortalDocumentController.php` | remove | #6322 | Reached only from the in-app portal. |
| `lib/Controller/EndpointMessageController.php` | move | #6322 | Endpoint-action receiver of the contribution (send, reply and answerRequest), verified by `X-Portal-Subject`. Leaves the `Portal*` in-app naming, keeps its route. |
| `lib/Controller/EndpointOwnTicketController.php` | move | #6322 | Endpoint-action receiver of the contribution (approve and resolve on own requests), verified by `X-Portal-Subject`. Leaves the `Portal*` in-app naming, keeps its route. |
| `lib/Controller/PortalPageController.php` | move | #6322 | Serves the public page shell that the booking portal, the public survey form and (today) the widget ride on; it stays for booking and surveys and loses the signed-in pages. |
| `lib/Controller/EndpointQuestionController.php` | move | #6322 | Endpoint-action receiver of the contribution (askAboutDossier / askQuestion and replyToQuestion), verified by `X-Portal-Subject`. Leaves the `Portal*` in-app naming, keeps its route. |
| `lib/Controller/EndpointQuoteController.php` | move | #6322 | Endpoint-action receiver of the contribution (acceptQuote), verified by `X-Portal-Subject`. Leaves the `Portal*` in-app naming, keeps its route. |
| `lib/Controller/EndpointQuoteSigningController.php` | move | #6322 | Endpoint-action receiver of the contribution (sign, decline and document on quotes), verified by `X-Portal-Subject`. Leaves the `Portal*` in-app naming, keeps its route. |
| `lib/Controller/PortalRequestAttachmentController.php` | remove | #6322 | Reached only from the in-app portal. |
| `lib/Controller/PortalRequestController.php` | remove | #6322 | Reached only from the in-app portal. |
| `lib/Controller/PortalTenantController.php` | remove | #6321 | Reached only from the in-app portal. |
| `lib/Controller/Support/EndpointAssertionGate.php` | move | #6322 | Used by the endpoint-action receivers above. |
| `lib/Controller/Support/EndpointOwnTicketAction.php` | move | #6322 | Used by the endpoint-action receivers above. |
| `lib/Controller/Support/EndpointUploads.php` | move | #6322 | Used by the endpoint-action receivers above. |
| `lib/Controller/Support/VerifiesEndpointAssertion.php` | move | #6322 | Used by the endpoint-action receivers above. |
| `lib/Event/PortalRequestSubmittedEvent.php` | remove | #6322 | Dispatched only by `PortalRequestService::create()`; no listener outside it. |
| `lib/Kernel/Contracts/PortalAccountServiceInterface.php` | remove | #6320 | Reached only from the in-app portal. |
| `lib/Kernel/Contracts/PortalAssertionVerifierInterface.php` | keep | - | Read by the contribution (`lib/Portal`). |
| `lib/Kernel/Contracts/PortalAuditServiceInterface.php` | remove | #6321 | Reached only from the in-app portal. |
| `lib/Kernel/Contracts/PortalAuthServiceInterface.php` | remove | #6320 | Reached only from the in-app portal. |
| `lib/Kernel/Contracts/PortalCleanupServiceInterface.php` | remove | #6321 | Reached only from the in-app portal. |
| `lib/Kernel/Contracts/PortalContractServiceInterface.php` | remove | #6322 | Reached only from the in-app portal. |
| `lib/Kernel/Contracts/PortalContributionInterface.php` | keep | - | Read by the contribution (`lib/Portal`). Also used by ResidentViewController, PortalContributionProvider. |
| `lib/Kernel/Contracts/PortalDelegationServiceInterface.php` | remove | #6321 | Reached only from the in-app portal. |
| `lib/Kernel/Contracts/PortalExportServiceInterface.php` | remove | #6321 | Reached only from the in-app portal. |
| `lib/Kernel/Contracts/PortalInvoiceServiceInterface.php` | remove | #6322 | Reached only from the in-app portal. |
| `lib/Kernel/Contracts/PortalMfaServiceInterface.php` | remove | #6320 | Reached only from the in-app portal. |
| `lib/Kernel/Contracts/PortalNewsNoticeInterface.php` | keep | - | Contract of the news producer above. |
| `lib/Kernel/Contracts/PortalObjectRepositoryInterface.php` | remove | #6321 | Reached only from the in-app portal. |
| `lib/Kernel/Contracts/PortalOrderServiceInterface.php` | remove | #6322 | Reached only from the in-app portal. |
| `lib/Kernel/Contracts/PortalProfileServiceInterface.php` | remove | #6320 | Reached only from the in-app portal. |
| `lib/Kernel/Contracts/PortalReadFacadeInterface.php` | remove | #6322 | Reached only from the in-app portal. |
| `lib/Kernel/Contracts/PortalRequestAttachmentsInterface.php` | move | #6322 | Narrowed with the split above to the file checks and storage the receivers call. |
| `lib/Kernel/Contracts/PortalRequestGuardInterface.php` | remove | #6322 | Reached only from the in-app portal. |
| `lib/Kernel/Contracts/PortalRequestServiceInterface.php` | remove | #6322 | Reached only from the in-app portal. |
| `lib/Kernel/Contracts/PortalSessionManagerInterface.php` | remove | #6320 | Reached only from the in-app portal. |
| `lib/Kernel/Contracts/PortalTenantServiceInterface.php` | remove | #6321 | Reached only from the in-app portal. |
| `lib/Service/Portal/AbstractPortalReadFacade.php` | remove | #6322 | Reached only from the in-app portal. |
| `lib/Service/Portal/AbstractPosTransactionFacade.php` | remove | #6322 | Reached only from the in-app portal. |
| `lib/Service/Portal/ClientServiceLevels.php` | keep | - | Read by the contribution (`lib/Portal`). Also used by PortalContributionProvider. |
| `lib/Service/Portal/ContractDocuments.php` | keep | - | Read by the contribution (`lib/Portal`). Also used by PortalContributionProvider. |
| `lib/Service/Portal/DocumentSigningService.php` | remove | #6322 | Reached only from the in-app portal. |
| `lib/Service/Portal/MainRegisterReader.php` | keep | - | Read by the contribution (`lib/Portal`). Also used by MainRegisterReaderInterface, QuoteSigningConcludedListener, DossierQuestionService. |
| `lib/Service/Portal/OpenRequestCategories.php` | remove | #6322 | Reached only from the in-app portal. |
| `lib/Service/Portal/PasswordResetService.php` | remove | #6320 | Reached only from the in-app portal. |
| `lib/Service/Portal/PortalAccountService.php` | remove | #6320 | Reached only from the in-app portal. |
| `lib/Service/Portal/PortalActor.php` | remove | #6321 | Reached only from the in-app portal. |
| `lib/Service/Portal/EndpointAnswer.php` | move | #6322 | Used by the endpoint-action receivers. |
| `lib/Service/Portal/PortalAuditService.php` | remove | #6321 | Reached only from the in-app portal. |
| `lib/Service/Portal/PortalAuthService.php` | remove | #6320 | Reached only from the in-app portal. |
| `lib/Service/Portal/PortalCleanupService.php` | remove | #6321 | Reached only from the in-app portal. |
| `lib/Service/Portal/PortalClient.php` | remove | #6322 | Reached only from the in-app portal. |
| `lib/Service/Portal/PortalContractService.php` | remove | #6322 | Reached only from the in-app portal. |
| `lib/Service/Portal/PortalDelegationService.php` | remove | #6321 | Reached only from the in-app portal. |
| `lib/Service/Portal/PortalException.php` | move | #6322 | Used by the endpoint-action receivers. |
| `lib/Service/Portal/PortalExportService.php` | remove | #6321 | Reached only from the in-app portal. |
| `lib/Service/Portal/PortalInvoiceService.php` | remove | #6322 | Reached only from the in-app portal. |
| `lib/Service/Portal/PortalLedgerInvoicePdf.php` | remove | #6322 | Reached only from the in-app portal. |
| `lib/Service/Portal/PortalLedgerInvoices.php` | remove | #6322 | Reached only from the in-app portal. |
| `lib/Service/Portal/PortalLoginRun.php` | remove | #6320 | Reached only from the in-app portal. |
| `lib/Service/Portal/PortalMailService.php` | remove | #6320 | Reached only from the in-app portal. |
| `lib/Service/Portal/EndpointMessageReply.php` | move | #6322 | Used by the endpoint-action receivers. |
| `lib/Service/Portal/EndpointMessageStart.php` | move | #6322 | Used by the endpoint-action receivers. |
| `lib/Service/Portal/PortalMfaService.php` | remove | #6320 | Reached only from the in-app portal. |
| `lib/Service/Portal/PortalNewsNotice.php` | move | #6322 | Writes organisation news into the portal message register that portaliq reads for the contribution's `RULE_NEWS`. |
| `lib/Service/Portal/PortalObjectRepository.php` | remove | #6321 | Reached only from the in-app portal. |
| `lib/Service/Portal/PortalOrderService.php` | remove | #6322 | Reached only from the in-app portal. |
| `lib/Service/Portal/PortalProfileService.php` | remove | #6320 | Reached only from the in-app portal. |
| `lib/Service/Portal/EndpointQuoteAcceptance.php` | move | #6322 | Used by the endpoint-action receivers. |
| `lib/Service/Portal/EndpointQuoteSigning.php` | move | #6322 | Used by the endpoint-action receivers. |
| `lib/Service/Portal/PortalRequestAttachments.php` | move | #6322 | Its file checks and storage (`checkedFile`, `storeOn`, `safeName`, `freeName`) serve the message receivers, `ConnectedMailFiler` and `QuoteSigningDocument`; they leave for a ticket-uploads class. Only `attach()` and `visibleTicket()` need `PortalRequestServiceInterface` and go with the in-app portal. |
| `lib/Service/Portal/PortalRequestGuard.php` | remove | #6322 | Reached only from the in-app portal. |
| `lib/Service/Portal/PortalRequestService.php` | remove | #6322 | Reached only from the in-app portal. |
| `lib/Service/Portal/PortalScopeResolver.php` | remove | #6321 | Reached only from the in-app portal. |
| `lib/Service/Portal/PortalServiceAccount.php` | remove | #6320 | Reached only from the in-app portal. |
| `lib/Service/Portal/PortalSessionManager.php` | remove | #6320 | Reached only from the in-app portal. |
| `lib/Service/Portal/PortalTenantService.php` | remove | #6321 | Reached only from the in-app portal. |
| `lib/Service/Portal/EndpointTicketApproval.php` | move | #6322 | Used by the endpoint-action receivers. |
| `lib/Service/Portal/EndpointTicketResolution.php` | move | #6322 | Used by the endpoint-action receivers. |
| `lib/Service/Portal/PortalTokenService.php` | remove | #6320 | Reached only from the in-app portal. |
| `lib/Service/Portal/QuestionAnsweredNotice.php` | move | #6322 | Writes the answer message the contribution's question-answered rule announces; used by `QuestionAnsweredListener` and by `PortalNewsNotice`. |
| `lib/Service/Portal/QuestionDetailService.php` | keep | - | Read by the contribution (`lib/Portal`). Also used by QuestionDetailServiceInterface. |
| `lib/Service/Portal/EndpointQuoteSigningRequest.php` | move | #6322 | Used by the endpoint-action receivers. |
| `lib/Service/Portal/RequestConversation.php` | keep | - | Read by the contribution (`lib/Portal`). Also used by PortalContributionProvider. |
| `lib/Service/Portal/ScopedOwner.php` | remove | #6321 | Reached only from the in-app portal. |
| `lib/Service/Portal/Support/NestedIdValue.php` | remove | #6322 | Reached only from the in-app portal. |
| `lib/Service/Portal/TicketFileNames.php` | keep | - | Read by the contribution (`lib/Portal`). |
| `lib/SetupCheck/PortalServiceAccountCheck.php` | remove | #6320 | Reached only from the in-app portal. |
| `lib/Controller/ResidentViewController.php` | move | #6322 | Staff preview of what the resident reads. Its `bespoke` half calls `PortalRequestServiceInterface::previewDetail()` and `PortalTenantServiceInterface::getConfig()`; that half goes, the `portaliq` panel from the contribution stays. |
| `lib/Repair/CreatePortalServiceGroup.php` | remove | #6321 | Creates the group of the in-app portal's service account. |
| `lib/Service/Support/PortalCustomerUpsert.php` | keep | - | Used by the booking API (`PortalController`). |
| `lib/Service/Support/PortalQuoteTicks.php` | keep | - | Used by the quote receivers. |
| `lib/Service/Support/PortalClientCollections.php` | keep | - | Trait of the contribution provider. |
| `lib/Kernel/Contracts/DocumentSigningServiceInterface.php` | remove | #6322 | Only `PortalDocumentController` uses it. |
| `lib/Kernel/Contracts/PasswordResetServiceInterface.php` | remove | #6320 | Only `PortalAuthController` uses it. |
| `lib/Util/ContrastRatioCalculator.php` | remove | #6321 | Only `PortalTenantService` (branding check) uses it. |
| `lib/Util/NullableRowIdOf.php` | remove | #6321 | Only in-app portal services use it. |
| `lib/Portal/*` | keep | - | The contribution itself. |
| appinfo/routes.php (`portal*` names) | remove / keep | #6320 #6321 #6322 | Per route, in the routes table below. |
| `templates/portal.php` | move | #6322 | Shell of the public pages; keeps booking and the survey form. |
| `src/portal.js` | move | #6322 | Bundle entry of that shell; loses the session guard and the signed-in routes. |
| `src/portal/PortalApp.vue` | move | #6322 | Root of the shell; loses the signed-in navigation. |
| `src/portal/portalRoutes.js` | move | #6322 | Keeps `/book/:serviceSlug`, `/booking-confirmation/:bookingId` and `/survey/:token`; loses the rest and `installPortalGuard`. |
| `src/portal/portalApi.js` | remove | #6320 | Session-token client of the in-app API. |
| `src/portal/components/PortalSessionWarning.vue` | remove | #6320 | Session expiry warning. |
| `src/portal/views/PortalLogin.vue` | remove | #6320 | In-app login. |
| `src/portal/views/PortalPasswordReset.vue` | remove | #6320 | In-app password reset. |
| `src/portal/views/PortalAccountClose.vue` | remove | #6320 | In-app account closing. |
| `src/portal/views/PortalProfile.vue` | remove | #6320 | In-app profile. |
| `src/portal/views/PortalDelegations.vue` | remove | #6321 | In-app delegation. |
| `src/portal/views/PortalExport.vue` | remove | #6321 | In-app data export. |
| `src/portal/views/PortalDashboard.vue` | remove | #6322 | In-app data screen. |
| `src/portal/views/PortalRequests.vue` | remove | #6322 | In-app data screen. |
| `src/portal/views/PortalWidget.vue` | remove | #6322 | Embeds the in-app login and dashboard on another site. |
| ``src/views/portal/BookingPortal.vue`, `src/views/portal/BookingConfirmationPage.vue`, `src/services/bookingPortalApi.js`` | keep | - | Booking portal: anonymous, HMAC-signed tokens, no portal login. Stays on the narrowed shell. |
| `src/components/admin/PortalSettings.vue` | remove | #6321 | Admin tab of in-app portal tenants, accounts and audit. |
| `src/dialogs/PortalAccountDialog.vue` | remove | #6321 | Admin dialog for an in-app portal account. |
| `lib/Settings/register.d/40-portal.json` | remove | #6321 | Schemas `crmPortalAccount`, `crmPortalSession`, `portalDelegation`, `portalAuditEvent`, `portalTenantConfig`, used only by the in-app portal. |
| `lib/Settings/register.d/98-portal-mfa-pending-secret.json` | remove | #6320 | Second-factor field on `crmPortalAccount`. |
| `lib/Settings/register.d/99-portal-service-account.json` | remove | #6321 | Service-account grants on the in-app portal schemas. |
| `lib/Settings/register.d/99-zzzzz-portal-tenant-status.json` | remove | #6321 | Status on `portalTenantConfig`. |
| `lib/Settings/register.d/46-client-portal.json` | keep | - | `client.portal`: the portaliq portal a client signs in to. |
| `lib/Settings/register.d/99-…-client-portal-team.json` | keep | - | `client.portalTeam`, shown by the contribution. |
| `lib/Settings/register.d/99-…-portal-messages.json` | keep | - | Portal message fields on `ticket`, read by the contribution's messages collection. |
| `lib/Settings/register.d/99-…-portal-message-archive.json` | keep | - | `ticket.portalArchived`, written by portaliq's archive endpoint. |
| `lib/Settings/register.d/99-…-quote-signed-or-declined-in-portal.json` | keep | - | Quote fields the signing receiver writes. |


## Routes

All 58 `portal*` routes in `appinfo/routes.php`. "contribution" means the behaviour is offered through Portaliq; "stays" means the route itself is kept.

| Route | Verb | Path | Home | Contribution entry or reason |
|---|---|---|---|---|
| `portalTenant#config` | GET | `/portal/api/tenant-config` | dropped | Tenant branding and white-label are portaliq's (ADR-108); the contribution has no tenant of its own. |
| `portalAuth#login` | POST | `/portal/api/auth/login` | dropped | Portaliq owns the external sign-in edge (ADR-108); receivers trust its `X-Portal-Subject` assertion. |
| `portalAuth#logout` | POST | `/portal/api/auth/logout` | dropped | As login: sessions are portaliq's. |
| `portalAuth#extendSession` | POST | `/portal/api/auth/extend-session` | dropped | As login: sessions are portaliq's. |
| `portalAuth#passwordResetRequest` | POST | `/portal/api/auth/password-reset-request` | dropped | Credentials are portaliq's. |
| `portalAuth#passwordReset` | POST | `/portal/api/auth/password-reset` | dropped | Credentials are portaliq's. |
| `portalAuth#mfaEnroll` | POST | `/portal/api/auth/mfa-enroll` | dropped | Second factor is part of portaliq's sign-in. |
| `portalAuth#mfaVerify` | POST | `/portal/api/auth/mfa-verify` | dropped | Second factor is part of portaliq's sign-in. |
| `portalAccount#profile` | GET | `/portal/api/accounts/profile` | dropped | The signed-in person's profile is portaliq's account page; the client record shows through `clientOrganisation`. |
| `portalAccount#updateProfile` | PUT | `/portal/api/accounts/profile` | dropped | As profile. |
| `portalAccount#verifyEmail` | POST | `/portal/api/accounts/verify-email` | dropped | E-mail verification belongs to portaliq's account. |
| `portalAccount#requestExport` | POST | `/portal/api/exports` | dropped | Data subject requests are OpenRegister's AVG/DSAR workflow (ADR-047), not a pipelinq screen. |
| `portalAccount#requestClose` | POST | `/portal/api/accounts/close` | dropped | Closing a portal account is portaliq's; pipelinq keeps no portal accounts after #6320. |
| `portalAccount#confirmClose` | POST | `/portal/api/accounts/close/confirm` | dropped | As requestClose. |
| `portalAudit#index` | GET | `/portal/api/audit-events` | dropped | The in-app audit of portal sign-ins goes with the in-app accounts; record changes stay in OpenRegister's audit trail. |
| `portalDelegation#index` | GET | `/portal/api/delegations` | dropped | Who may act for an organisation is resolved by portaliq before it forwards (the subject in `X-Portal-Subject`); the organisation pages (`organisationRequests`, `organisationComplaints`) cover the shared view. |
| `portalDelegation#create` | POST | `/portal/api/delegations` | dropped | As delegation index. |
| `portalDelegation#destroy` | DELETE | `/portal/api/delegations/{id}` | dropped | As delegation index. |
| `portalDocument#sign` | POST | `/portal/api/documents/sign` | contribution | Quote signing: `sign` / `decline` / `document` row actions on `quotes` (`endpointQuoteSigning#*`). Other document signing by link is dropped with the in-app link tokens. |
| `portalDocument#download` | GET | `/portal/api/documents/{token}/download` | contribution | Documents read through `ContractDocuments` on `clientContracts` and the request `attachments` collection. |
| `portalRequest#categories` | GET | `/portal/api/request-categories` | contribution | Request types from `PortalRequestTypes` on the `createRequest` / `createOwnRequest` actions. |
| `portalRequest#index` | GET | `/portal/api/requests` | contribution | Collections `requests`, `ownRequests`, `organisationRequests`, `clientRequests`. |
| `portalRequest#create` | POST | `/portal/api/requests` | contribution | Actions `createRequest` / `createOwnRequest` with the steps of `PortalRequestSteps`. |
| `portalRequest#show` | GET | `/portal/api/requests/{id}` | contribution | Detail of the same collections, with `RequestConversation`. |
| `portalRequest#reply` | POST | `/portal/api/requests/{id}/reply` | contribution | `answerRequest` endpoint action (`endpointMessage#replyToRequest`). |
| `portalRequestAttachment#attach` | POST | `/portal/api/requests/{id}/attachments` | contribution | Endpoint actions carry the files: `answerRequest`, `send`, `reply`. |
| `portalData#invoices` | GET | `/portal/api/invoices` | dropped | No invoice collection in the contribution today; invoices belong to the bookkeeping app's own contribution, not to pipelinq's in-app screen. |
| `portalData#invoice` | GET | `/portal/api/invoices/{id}` | dropped | As invoices. |
| `portalData#contracts` | GET | `/portal/api/contracts` | contribution | `clientContracts` (and `contracts`) collection. |
| `portalData#contract` | GET | `/portal/api/contracts/{id}` | contribution | Detail of `clientContracts`, documents through `ContractDocuments`. |
| `portalData#orders` | GET | `/portal/api/orders` | dropped | POS orders have no contribution collection; the customer pages offer `customerBookings` and `customerLoyalty`. Re-adding orders is a contribution follow-up, not part of this change. |
| `portalData#order` | GET | `/portal/api/orders/{id}` | dropped | As orders. |
| `portalAdmin#getConfig` | GET | `/portal/api/admin/tenant-config` | dropped | Tenant configuration is portaliq's portal settings. |
| `portalAdmin#saveConfig` | POST | `/portal/api/admin/tenant-config` | dropped | As getConfig. |
| `portalAdmin#accounts` | GET | `/portal/api/admin/accounts` | dropped | No in-app portal accounts after #6320. |
| `portalAdmin#tenants` | GET | `/portal/api/admin/tenants` | dropped | No in-app tenants; portaliq lists its portals. |
| `portalAdmin#auditEvents` | GET | `/portal/api/admin/audit-events` | dropped | As `portalAudit#index`. |
| `portalAdmin#getServiceAccount` | GET | `/portal/api/admin/service-account` | dropped | The service account only served in-app portal writes; the endpoint-action receivers write through `MainRegisterReader`, not through this account. |
| `portalAdmin#saveServiceAccount` | PUT | `/portal/api/admin/service-account` | dropped | As getServiceAccount. |
| `portal#services` | GET | `/portal/api/booking/services` | stays | Booking portal (anonymous, signed tokens). Stays. |
| `portal#availability` | GET | `/portal/api/booking/availability` | stays | Booking portal (anonymous, signed tokens). Stays. |
| `portal#book` | POST | `/portal/api/booking/book` | stays | Booking portal (anonymous, signed tokens). Stays. |
| `portal#reschedule` | POST | `/portal/api/booking/reschedule` | stays | Booking portal (anonymous, signed tokens). Stays. |
| `portal#cancel` | POST | `/portal/api/booking/cancel` | stays | Booking portal (anonymous, signed tokens). Stays. |
| `portal#getBooking` | GET | `/portal/api/booking/{bookingId}` | stays | Booking portal (anonymous, signed tokens). Stays. |
| `portalPage#index` | GET | `/portal` | stays | Public page shell, narrowed to booking and the survey form. |
| `portalPage#subpath` | GET | `/portal/{path}` | stays | As index. |
| `endpointQuestion#ask` | POST | `/api/portal/questions` | contribution | Is the receiver of `askAboutDossier` / `askQuestion`. Stays. |
| `endpointQuestion#reply` | POST | `/api/portal/questions/reply` | contribution | Is the receiver of `replyToQuestion`. Stays. |
| `endpointQuote#accept` | POST | `/api/portal/quotes/accept` | contribution | Is the receiver of `acceptQuote`. Stays. |
| `endpointQuoteSigning#sign` | POST | `/api/portal/quotes/sign` | contribution | Is the receiver of quote row action `sign`. Stays. |
| `endpointQuoteSigning#decline` | POST | `/api/portal/quotes/decline` | contribution | Is the receiver of quote row action `decline`. Stays. |
| `endpointQuoteSigning#document` | POST | `/api/portal/quotes/document` | contribution | Is the receiver of quote row action `document`. Stays. |
| `endpointOwnTicket#resolve` | POST | `/api/portal/requests/resolve` | contribution | Is the receiver of request action resolve (`PortalTicketResolve`). Stays. |
| `endpointOwnTicket#approve` | POST | `/api/portal/requests/approve` | contribution | Is the receiver of request action approve (`PortalTicketApprove`). Stays. |
| `endpointMessage#replyToRequest` | POST | `/api/portal/requests/reply` | contribution | Is the receiver of `answerRequest`. Stays. |
| `endpointMessage#reply` | POST | `/api/portal/messages/reply` | contribution | Is the receiver of message `reply`. Stays. |
| `endpointMessage#send` | POST | `/api/portal/messages` | contribution | Is the receiver of message `send`. Stays. |

## The booking portal stays

`src/views/portal/BookingPortal.vue`, `BookingConfirmationPage.vue` and `src/services/bookingPortalApi.js` call `/portal/api/booking/*` (`PortalController`). Those routes are anonymous: a booking is made without signing in, and rescheduling or cancelling needs an HMAC-signed token. The booking portal does not ride on the in-app login. It does ride on the page shell: `portalPage#index` serves `templates/portal.php`, which loads `src/portal.js`, whose router holds `/book/:serviceSlug` and `/booking-confirmation/:bookingId` next to the signed-in pages. The public survey form (`/survey/:token`) is in the same router.

So the shell is kept and narrowed (#6322): the router keeps the booking and survey routes and loses `installPortalGuard`, the session warning and the signed-in pages. Moving booking into Portaliq is a separate decision and not part of this change.

## Related

#1339 (Implement customer-portal) planned more in-app portal work. This retirement supersedes it.
