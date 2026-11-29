# Tasks: website-forms-submit-into-tickets

## 1. Website form into its destination

- [x] 1.1 Each website form names its destination (ticket, lead, contact, ...); the endpoint submits into it through `FormSubmitService`; honeypot, rate limit, allowlist and empty check first; a form without a destination is not published
  - Spec ref: specs/website-enquiry-intake/spec.md
  - Files: lib/Settings/register.d/26-web-form.json (webForm schema, three seed forms, ticket reporter fields), lib/Service/WebForm/WebFormIntakeService.php (replaces EnquiryIntakeService), lib/Service/WebForm/WebFormFinder.php, lib/Controller/WebFormController.php (replaces EnquiryController), appinfo/routes.php
  - Test: tests/Unit/Service/WebForm/WebFormIntakeServiceTest.php (ticket form, lead form, no enquiry, honeypot with its control, refusals, 422 findings, 503), WebFormFinderTest, tests/Unit/Controller/WebFormControllerTest.php
- [x] 1.2 Destination reference and `receivedAt` in the answer; same for `PortalRequestService`
  - Files: lib/Controller/WebFormController.php, lib/Service/Portal/PortalRequestService.php; Test: PortalRequestServiceTest::testSubmitCreatesRequestTicket
- [x] 1.3 Live: submit each seeded website form on an instance and read the ticket back (live pass, decision 139)
  - Live pass 17 Nov 2026: all three seeded forms answered 503 because OpenRegister removed `submitAll()`; fixed in pipelinq#3914. After that fix OpenRegister refuses the ticket create as `pipelinq-system` (403 "You may not send this form", a NotAuthorizedException), although the ticket schema grants `user:pipelinq-system` create. Open: an access-control question for OpenRegister's form submit.
  - Live pass 25 Nov 2026 (sandbox NC 34 + MariaDB + OpenRegister main): the 403 came from OpenRegister asking the create permission of the session user ("User 'Anonymous' does not have permission to 'create' objects in schema 'Ticket'"), not of the submitter's subject. `WebFormIntakeService` now runs the submit with the system account active (`SystemServiceAccount::runAsSystem()`). All three seeded forms (`website-support`, `website-partner`, `website-contact`) answer 201; each ticket reads back with its title, description, reporter name and e-mail, `channel: website`, its `source`, `status: new`, `ticketType: request`, owner `pipelinq-system`. A filled honeypot still answers 400.
  - Files: lib/Service/SystemServiceAccount.php, lib/Service/WebForm/WebFormIntakeService.php; Test: SystemServiceAccountTest::testRunAsSystemReplacesTheSignedInUserAndRestoresThem, WebFormIntakeServiceTest::testSupportFormCreatesATicket

## 2. Landing page into lead

- [x] 2.1 `LandingPageProvisioningService` declares the form with destination `lead`: `LandingPageRequestedEvent` carries `form.destination` (portaliq validates it on provisioning, portaliq#1497)
  - Files: lib/Service/Marketing/CampaignFormDestination.php, lib/Service/LandingPageProvisioningService.php (`formFor`), lib/Settings/register.d/98-lead-submitted-by-form.json (submitter and submission properties on `lead`; `pipeline` and `client` marked server-set)
  - Test: tests/Unit/Service/Marketing/CampaignFormDestinationTest.php (against the composed lead schema as it ships), LandingPageProvisioningServiceTest::testTheRequestNamesTheLeadASubmitCreates
- [x] 2.2 Contact and client matching and the touchpoint run on the lead's own create events, keyed on the nonce
  - Files: lib/Service/Marketing/SubmittedLeadIntake.php, lib/Listener/SubmittedLeadListener.php (registered for ObjectCreatingEvent and ObjectCreatedEvent)
  - Test: tests/Unit/Service/Marketing/SubmittedLeadIntakeTest.php, tests/Unit/Listener/SubmittedLeadListenerTest.php
- [ ] 2.3 Remove `LandingPageFormSubmittedEvent` and its listener once portaliq stops relaying (after portaliq#1497 lands and its landing drain reports zero)
- [x] 2.4 Existing forms get their destination once, by a repair step
  - Files: lib/Service/Marketing/FormDestinationBackfill.php, lib/Repair/NameFormDestinations.php, appinfo/info.xml (post-migration, version bump)
  - Test: tests/Unit/Service/Marketing/FormDestinationBackfillTest.php, tests/Unit/Repair/NameFormDestinationsTest.php
- [ ] 2.5 Live: create a campaign landing page, submit its form, read back the lead with its contact and `submit` touchpoint; run `occ maintenance:repair` on an instance with an older form and submit that form (live pass, decision 139)
  - Looked at 28 Nov 2026 (sandbox NC 34 + MariaDB, OpenRegister main 90e8e364, portaliq development with the Zuiddrecht site, not ticked): `POST /api/campaigns/{id}/landing-page` for "Webinar AI voor gemeenten" with portal zuiddrecht provisions a portaliq page (`/campagne/webinar-ai-voor-gemeenten`) and its form (Name, Email, Organisation). The page is created as `draft` (publicUrl empty; the site answers 404 until it is published) and in the Default Organisation, not the portal's. Published by hand, the page shows the form, but Sign up answers 422 with an empty body from portaliq's anonymous create (`POST /apps/portaliq/portal/api/collections/portaliq/landingPageSubmission?actionId=submit-<form>`), so no lead reaches pipelinq. The refusal is on the portaliq side; 2.5 stays open until it is.
  - Looked at again 29 Nov 2026 (sandbox NC 34.0.6 + MariaDB, OpenRegister main dc43417a, portaliq development with the Zuiddrecht example site, not ticked): the 422 body now reads `refused_by_destination`, "The required properties (pipeline) are missing": OpenRegister validates the lead's required `pipeline` before pipelinq's creating listener could place it, so no campaign form could ever create a lead. FIXED here: the campaign form carries the default lead pipeline as a fixed value (`LeadPipelineDefault`, `CampaignFormDestination`), and a translatable lead title, which arrives as a language map, keeps its languages instead of reading "Array: <name>" (`SubmittedLeadIntake::titleFor`). After the fix an anonymous submit answers 200 and the lead "Inloopavond duurzaam ondernemen: Anna Bakker" sits in pipeline Sales, stage Nieuw, source landing-page, with the submitter fields. Still red, so 2.5 stays open: the contact and client are not made, because `SubmittedLeadIntake` writes them without the required `contactsUid` ("Resolved/created via ContactVcardService; never minted locally"), so the lead keeps no contact and no submit touchpoint; and the page is still created as `draft` (published by hand here).
  - Built 29 Nov 2026 (decision 29 Nov 01:15Z, option (a)): `SubmitterIdentity` resolves the Nextcloud contact through `ContactVcardService` and saves the contact and client with their `contactsUid`; an anonymous submit does both as the background service account, in its own addressbook (Files: lib/Service/Marketing/SubmitterIdentity.php, SubmitterParties.php, SubmittedLeadIntake.php; Test: tests/Unit/Service/Marketing/SubmitterIdentityTest.php, SubmitterPartiesTest.php). Live on NC 34.0.6 + MariaDB + OpenRegister main d822d27a, no session user, service account `svc` assigned: `SubmittedLeadIntake::partiesFor` returned contact and client ids, both rows carry `contacts_uid`, and both vCards sit in svc's own addressbook (principals/users/svc). Not ticked: the portaliq landing-page round trip (submit, `submit` touchpoint read back, `occ maintenance:repair` on an older form) and the page created as `draft` are still open.

## 3. public-intake-forms

- [x] 3.1 Apply the delta: one model, forms built elsewhere with a pipelinq destination; drop the six generic builder requirements (L503 to L585) and the `satisfactionSurvey`/`surveyResponse` retirement contradiction with `customer-satisfaction`, noting survey responses are their own destination
- [x] 3.2 `omnichannel-registratie` "Unified Inbox": add a note that messages without a form are out of decision 179 per Q5
- [x] 3.3 Publishing a form is checked against its destination by OpenRegister's `FormDestinationValidator`, refused on any finding (Q9), on every save path
  - Files: lib/Service/WebForm/WebFormBindingCheck.php, lib/Listener/WebFormBindingListener.php (creating and updating events)
  - Test: WebFormBindingCheckTest, tests/Unit/Listener/WebFormBindingListenerTest.php
- [x] 3.4 Nextcloud Forms through a checked binding (Q6): the binding is judged with the questions' real types; a Forms submit creates the destination in the submit event
  - Files: lib/Service/WebForm/FormsQuestionReader.php, lib/Listener/FormsSubmissionListener.php
  - Test: FormsQuestionReaderTest, tests/Unit/Listener/FormsSubmissionListenerTest.php
- [ ] 3.5 Admin screen for website forms: list, destination, field mapping, publish with findings (UI waits for board PqIntakeFormulier, design-system #194, decision 162)
- [x] 3.6 Live: bind a Nextcloud Forms form, submit it, read the ticket back (live pass, decision 139)
  - Live 29 Nov 2026 (sandbox NC 34.0.6 + MariaDB, OpenRegister main dc43417a, Nextcloud Forms 6.0.0-dev from git): FIX found live, every binding was refused as "could not be checked": `WebFormBindingCheck` called OpenRegister's `FormDestinationValidator::validate()` with `schema:` and `options:`, which OpenRegister replaced by one `FormDestination` value (Error: unknown named parameter `$schema`). The check now passes a `FormDestination` with audience null (an internal form: the submit is written as pipelinq's system account, never as the visitor); `tests/Stubs/Service/Form/FormDestination.php` mirrors OpenRegister's class and the fake validator takes the new signature. After the fix: a binding without `ticketType` is refused with `required-unmapped`; the form "Melding openbare ruimte" (questions Onderwerp, Toelichting, Naam, E-mail) bound with `fixed` ticketType melding, channel website, status new publishes; user fatima submits it through the Forms API (201) and the ticket "Losliggende stoeptegels Dorpsstraat" exists with ticketType melding, channel website, status new, source nextcloud-forms, description, reporterName and reporterEmail from the answers, owned by pipelinq-system.

## 4. Drain and remove

- [x] 4.1 `occ pipelinq:enquiry:drain` (and `--include-intake-submissions`) into the destination of the form for each `source`; report delivered, refused and unmapped
  - Files: lib/Service/WebForm/HeldObjectDrain.php, lib/Command/EnquiryDrainCommand.php, appinfo/register_command.php
  - Test: HeldObjectDrainTest, tests/Unit/Command/EnquiryDrainCommandTest.php
- [x] 4.2a Close `enquiry` to new writes and mark it `staging`; remove the "Enquiry to lead" flow (27-default-sales-pipeline.json keeps the pipeline seed) and the old controller and service
- [ ] 4.2b Run the drain on each instance and remove `enquiry` (26-website-enquiry.json and its `SCHEMA_SLUGS` entry) at zero pending (live pass, decision 139)

## 5. Verification

- [x] 5.1 `composer check:strict`, `npm run lint`, `openspec validate website-forms-submit-into-tickets --strict` (check:strict exit 0 at 925ceb31c; npm run lint not run locally: no JS or Vue file changed, CI runs it)
