---
status: done
---

# public-intake-forms Specification

## Purpose

Provide embeddable HTML forms for external websites that create contacts and leads in Pipelinq upon submission. Forms are customizable in styling, support spam protection, and can be embedded via iframe or JavaScript snippet on any website.

## Context
Organizations need to capture leads from their website without requiring visitors to create accounts. Web-to-lead forms are the primary digital intake channel for CRM systems. For government context, this enables embedding contact/request forms on municipality websites that flow directly into Pipelinq pipelines for processing.

**Competitive landscape:** Krayin CRM provides web-to-lead forms with selectable attributes and customizable styling (colors, labels, button text), but lacks CAPTCHA or spam protection. EspoCRM offers Lead Capture forms via its Advanced Pack with webhook-based lead creation. Both competitors provide basic single-page forms. Pipelinq can differentiate with government-specific features: AVG-compliant forms, NL Design System styling, and request creation alongside lead creation.

**Tender relevance:** Formulieren/intake appears in 61% of government tenders (42/69). The combination with klantinteractie (65%) makes public intake a critical entry point for citizen service workflows.

## Requirements

---

### Requirement: Field-to-Entity Mapping
Form submissions MUST be mappable to Pipelinq entity properties via configurable field mapping.

**Feature tier**: MVP

#### Scenario: Map form fields to contact properties
- GIVEN a form with fields naam, email, telefoon, bedrijf
- WHEN configuring the form's submission mapping
- THEN the user MUST be able to map each field to a contact property:
  - naam -> contact.name
  - email -> contact.email
  - telefoon -> contact.phone
  - bedrijf -> client.name (creates or matches client)
- AND the mapping UI MUST show all available properties from the contact and client schemas in OpenRegister

#### Scenario: Map form fields to lead properties
- GIVEN a form configured to create leads
- WHEN configuring the lead mapping
- THEN the user MUST be able to map fields to lead properties:
  - onderwerp -> lead.title
  - budget -> lead.value
  - urgentie -> lead.priority
- AND the user MUST select the target pipeline and initial stage for created leads

#### Scenario: Map form fields to request properties
- GIVEN a form configured to create requests (government use case)
- WHEN configuring the request mapping
- THEN the user MUST be able to map fields to request properties:
  - onderwerp -> request.title
  - toelichting -> request.description
  - categorie -> request.category
- AND the channel on the created request MUST be auto-set to "website"
- AND the request status MUST be auto-set to the first status (e.g., "new")

#### Scenario: Unmapped fields stored as notes
- GIVEN a form with fields naam, email, vraag, opmerkingen
- AND only naam and email are mapped to contact properties
- WHEN a submission is received
- THEN the unmapped fields (vraag, opmerkingen) MUST be stored as a formatted note on the created entity
- AND the note MUST include field labels and values: "Vraag: Hoe vraag ik een vergunning aan?\nOpmerkingen: Graag spoedbehandeling"

---

### Requirement: Form Submission Creates CRM Entities
Form submissions MUST create contacts and/or leads/requests in Pipelinq via the OpenRegister API.

**Feature tier**: MVP

#### Scenario: Submission creates contact + lead
- GIVEN a form configured to create both a contact and a lead
- WHEN a visitor submits the form with naam "Jan Bakker", email "jan@example.nl", bericht "Interesse in dienstverlening"
- THEN a Contact MUST be created (or matched to existing by email) via OpenRegister
- AND a Lead MUST be created with title derived from the form name, linked to the contact
- AND the lead MUST be placed on the configured default pipeline and first stage
- AND the lead source MUST be auto-set to "website"

#### Scenario: Submission creates contact + request
- GIVEN a form configured to create both a contact and a request (government use case)
- WHEN a visitor submits the form with naam "Fatima Yilmaz", email "fatima@example.nl", onderwerp "Parkeervergunning aanvragen"
- THEN a Contact MUST be created (or matched to existing by email) via OpenRegister
- AND a Request MUST be created with title from the onderwerp field, linked to the contact
- AND the request channel MUST be auto-set to "website"

#### Scenario: Duplicate contact handling by email
@e2e exclude covered by SubmittedLeadIntakeTest::testAKnownContactAndClientAreReused (phpunit): a submission with a known email links the lead to the existing contact, makes no second contact and leaves the contact's details as they were.
- GIVEN an existing contact with email "jan@example.nl"
- WHEN a form submission arrives with the same email
- THEN the system MUST match to the existing contact (not create a duplicate)
- AND a new lead/request MUST be created linked to the existing contact
- AND the existing contact's details MUST NOT be overwritten (unless the form is configured to update)

#### Scenario: Duplicate contact handling by phone
- GIVEN an existing contact with phone "+31612345678"
- AND no contact with email "new@example.nl"
- WHEN a form submission arrives with email "new@example.nl" and phone "+31612345678"
- THEN the system MUST create a new contact (email is the primary dedup key)
- AND a warning MUST be logged that a potential duplicate exists based on phone number

#### Scenario: Submission notification to assigned user
- GIVEN a form with notification configured to user "maria"
- WHEN a submission is received
- THEN maria MUST receive a Nextcloud notification: "Nieuw formulierinzending: [form name] - [contact name]"
- AND the notification MUST link to the created lead/request detail page
- AND optionally, if email notification is enabled, maria MUST also receive an email with submission details

#### Scenario: Submission triggers automation
- GIVEN a form configured to create leads
- AND an active automation with trigger "Lead created" and condition "source = website"
- WHEN a form submission creates a new lead
- THEN the lead creation MUST trigger the CRM automation system (per crm-workflow-automation spec)
- AND the automation actions MUST execute (e.g., auto-assign, send welcome email)

---

### Requirement: Spam Protection
Public forms MUST include multiple layers of spam protection.

**Feature tier**: MVP

#### Scenario: Honeypot field
@e2e exclude real device: the outcome is on a receipt printer, scanner or other hardware a browser test cannot attach
- GIVEN a published form
- THEN a hidden honeypot field MUST be included (hidden via CSS, not `type="hidden"`)
- AND the honeypot field MUST have a realistic name (e.g., "website" or "company_url")
- AND submissions with the honeypot field filled MUST be silently discarded (200 response, no entity created)
- AND discarded submissions MUST be logged for monitoring

#### Scenario: Time-based bot detection
@e2e exclude real device: the outcome is on a receipt printer, scanner or other hardware a browser test cannot attach
- GIVEN a published form
- THEN a hidden timestamp field MUST record when the form was loaded
- AND submissions completed in less than 3 seconds MUST be flagged as suspicious
- AND flagged submissions MUST be logged but still processed (soft detection, not rejection)

#### Scenario: Rate limiting per IP
@e2e exclude HTTP contract: the scenario is an API call and response with no page in between; asserted in Newman, not in a browser
- GIVEN a public form endpoint
- WHEN more than 10 submissions arrive from the same IP within 5 minutes
- THEN subsequent submissions MUST be rejected with HTTP 429 (Too Many Requests)
- AND the response MUST include a `Retry-After` header
- AND the rate limit MUST be configurable per form (default: 10 per 5 minutes)
- AND rate limiting MUST use APCu for storage (consistent with OpenRegister's rate limiting)

#### Scenario: Optional CAPTCHA integration
- GIVEN a form with CAPTCHA enabled
- THEN the form MUST support one of the following CAPTCHA providers:
  - **hCaptcha** (privacy-focused, GDPR-compliant)
  - **Cloudflare Turnstile** (invisible, user-friendly)
- AND the CAPTCHA widget MUST be rendered in the form before the submit button
- AND the CAPTCHA token MUST be verified server-side before processing the submission
- AND the CAPTCHA site key and secret key MUST be configurable in form settings

#### Scenario: CAPTCHA fallback for accessibility
- GIVEN a form with CAPTCHA enabled
- AND a visitor using a screen reader or assistive technology
- THEN the CAPTCHA provider MUST support an accessible alternative (audio challenge or accessible checkbox)
- AND the form MUST remain functional with CAPTCHA enabled (WCAG AA compliance)

---

### Requirement: Public Form API Routes
The system MUST provide public (non-authenticated) API routes for form rendering and submission.

**Feature tier**: MVP

#### Scenario: Public form rendering endpoint
- GIVEN a published form with slug "contact-formulier"
- WHEN a GET request is made to `/apps/pipelinq/public/forms/contact-formulier`
- THEN the response MUST be a complete HTML page with the rendered form
- AND the response MUST NOT require Nextcloud authentication (using `#[PublicPage]` attribute)
- AND the response MUST include appropriate security headers (X-Frame-Options: ALLOWALL for embedding, CSP with form-action self)

#### Scenario: Public form submission endpoint
@e2e exclude HTTP contract: the scenario is an API call and response with no page in between; asserted in Newman, not in a browser
- GIVEN a published form with slug "contact-formulier"
- WHEN a POST request is made to `/apps/pipelinq/public/forms/contact-formulier/submit`
- THEN the endpoint MUST accept multipart/form-data (for file uploads) or application/json
- AND the endpoint MUST NOT require Nextcloud authentication
- AND the endpoint MUST validate all fields against the form's configuration
- AND on success, the endpoint MUST return JSON: `{"success": true, "message": "Bedankt voor uw bericht."}`
- AND on validation error, MUST return JSON: `{"success": false, "errors": {"email": "Voer een geldig e-mailadres in"}}`

#### Scenario: Public embed JavaScript endpoint
- GIVEN a published form with slug "contact-formulier"
- WHEN a GET request is made to `/apps/pipelinq/public/forms/contact-formulier/embed.js`
- THEN the response MUST be a JavaScript file that renders the form in the target element
- AND the script MUST use Shadow DOM to isolate form styles from the host page
- AND the response MUST have `Content-Type: application/javascript` and be cacheable (1 hour)

#### Scenario: File upload endpoint for public forms
- GIVEN a form with a file upload field
- WHEN a visitor uploads a file via the public form
- THEN the file MUST be stored in Nextcloud Files under a configurable folder (default: `/Pipelinq/Formulieren/[form-slug]/`)
- AND the file MUST be owned by the configured service account (not the anonymous visitor)
- AND file size MUST be validated against the field's max size configuration
- AND file type MUST be validated against the field's allowed types list
- AND the file path MUST be stored as a reference on the created entity

---

### Requirement: Forms are provided by the Forms leaf, not an in-app builder

Pipelinq SHALL NOT ship an in-app form builder or store form responses. Form authoring and responses SHALL live in the app that builds the form: Nextcloud Forms through the OpenRegister forms leaf (`integration-forms`), or the fleet form (buildiq-authored, portaliq-hosted). A response SHALL reach pipelinq only as the destination object a checked binding creates. Survey responses are their own destination (see `customer-satisfaction`), not a response store of this capability.

#### Scenario: Bespoke form builder and schemas are removed
@e2e exclude repair step / migration: runs on install or upgrade, not from a page; no browser surface
- **GIVEN** the migrate-forms-to-forms-leaf change is applied
- **THEN** `src/views/forms/FormBuilder.vue`, the `CnFormBuilder` usage, and the public-submit controller and route of the builder SHALL be removed
- **AND** the `intakeForm` and `intakeSubmission` schemas SHALL be retired
- **AND** form authoring SHALL live in the app that builds the form

#### Scenario: Intake and surveys become NC Forms forms
- **GIVEN** a CRM intake form or survey is needed
- **WHEN** it is created
- **THEN** it SHALL be a Nextcloud Forms form (or a fleet form), never a pipelinq-built one
- **AND** public submission SHALL use that app's public link or embed, which reaches pipelinq only through a checked binding

#### Scenario: A Nextcloud Forms response creates its destination
@e2e exclude covered by FormsSubmissionListenerTest::testBoundAnswerCreatesItsDestination (phpunit): a submit of a form a published webForm names is submitted into that binding's destination.
- **GIVEN** a CRM intake form is needed in Nextcloud Forms
- **WHEN** it is bound to pipelinq
- **THEN** a published `webForm` names it and its destination, and each response creates that destination

### Requirement: CRM objects expose the forms leaf

The `lead`, `request`, and `client` schemas SHALL declare `forms` in
`linkedTypes` so the leaf's tab and widget appear on those objects.

#### Scenario: Forms tab and widget appear on CRM objects

- **GIVEN** the NC `forms` app is installed and the forms leaf is registered
- **WHEN** a user opens a `lead`, `request`, or `client` detail page
- **THEN** the leaf's `CnFormsTab` SHALL be available (link existing response /
  configure form-for-future / inline read-only viewer)
- **AND** the `CnFormsCard` widget SHALL show the linked response count and
  most-recent response.

### Requirement: Forms leaf is placed via the app manifest

The forms leaf's tab and widget SHALL be surfaced through `src/manifest.json`
(ADR-024), and `forms` SHALL be declared as a dependency.

#### Scenario: Manifest places tab/widget and declares dependency

- **GIVEN** Pipelinq's `src/manifest.json`
- **THEN** the lead/request/client detail pages' `sidebar` config SHALL include
  the forms leaf tab
- **AND** detail pages (and optionally the dashboard) MAY include the
  `CnFormsCard` widget
- **AND** `dependencies[]` SHALL include `forms`.

### Requirement: A public pipelinq form names its destination and is checked when published

A public form that feeds pipelinq SHALL declare its own pipelinq destination (`ticket`, `lead`, `contact`, or a contact plus lead as several writes); there is no fixed default (decision 181). In pipelinq this declaration is a `webForm` object. Saving a `webForm` with status `published` SHALL run OpenRegister's form destination validator over each write, and SHALL be refused on any finding, from the first release (decision 181, Q9). It SHALL also be refused when it names no destination, a destination that does not exist, or a key another published form already uses. A draft MAY be saved incomplete. When the check cannot run, the save SHALL be refused. A submit SHALL create the destination in the request. pipelinq SHALL ship no form builder and no submission store of its own.

Every submit is written by pipelinq's system account, a signed-in subject, so the check asks whether the destination grants create to signed-in users, whatever the form's own audience.

#### Scenario: A form into a lead without a title is refused
@e2e exclude covered by WebFormBindingListenerTest::testCreatingAPublishedFormWithFindingsIsRefused (phpunit): saving a published lead form stops with the required-unmapped finding on title.
- **GIVEN** a form into `lead` that maps no field and no fixed value to the required `title`
- **WHEN** its author publishes it
- **THEN** the publish is refused with `required-unmapped` on `title`

#### Scenario: A draft is saved half made
@e2e exclude covered by WebFormBindingListenerTest::testDraftsAndOtherSchemasPass (phpunit): a draft form with findings is saved unchecked.
- **GIVEN** a form with status `draft` and no destination yet
- **WHEN** its author saves it
- **THEN** it is saved, and takes no submits

#### Scenario: Two published forms cannot share a key
@e2e exclude covered by WebFormBindingCheckTest::testKeyTakenByAnotherPublishedForm (phpunit): a published form on a key another published form uses gets the key-taken finding.
- **GIVEN** a published form with key `website-support`
- **WHEN** a second form with that key is published
- **THEN** the publish is refused with `key-taken`

@e2e exclude the admin screen for website forms waits for board PqIntakeForm (design-system #194, decision 162). The refusal is asserted by PHPUnit through the real creating and updating events (WebFormBindingListenerTest, WebFormBindingCheckTest)

### Requirement: A Nextcloud Forms form feeds pipelinq only through a checked binding

A Nextcloud Forms form SHALL feed pipelinq only through a published `webForm` that names it (`formsFormId`) and maps its question ids onto the destination's properties (decision 181, Q6). When the binding is saved, each mapped question SHALL be judged with its real type and options as Nextcloud Forms holds them now, not as the binding claims; a question that is not on the form, or a binding on an instance without Nextcloud Forms, SHALL refuse the publish. When Nextcloud Forms reports a submit, pipelinq SHALL create the destination from that submit's answers in the same event, idempotent on the submission id. The answers stay in Nextcloud Forms as that app's own record. A refused submit SHALL be logged with the form id, submission id and finding codes, never the answers.

#### Scenario: A bound answer creates its ticket
@e2e exclude covered by FormsSubmissionListenerTest::testBoundAnswerCreatesItsDestination (phpunit): a submit of form 5 is written into ticket with the answers keyed by question id.
- **GIVEN** a published binding of Nextcloud Forms form 5 into `ticket`
- **WHEN** someone submits form 5
- **THEN** a ticket exists, made from the mapped answers

#### Scenario: A binding to a question that is not on the form is refused
@e2e exclude covered by WebFormBindingCheckTest::testFormsBindingTakesTypesFromTheQuestions (phpunit): a mapping on question 99 that form 5 lacks gives the question-unknown finding.
- **GIVEN** a binding that maps question 99, which form 5 does not have
- **WHEN** its author publishes it
- **THEN** the publish is refused with `question-unknown`

#### Scenario: An answer on an unbound form creates nothing
@e2e exclude covered by FormsSubmissionListenerTest::testUnboundFormCreatesNothing (phpunit): a submit of form 6, which no binding names, submits nothing.
- **GIVEN** Nextcloud Forms form 6, which no published binding names
- **WHEN** someone submits it
- **THEN** nothing is created in pipelinq


### Requirement: The intake forms list shows each form's submits this month and whether it needs a check

The Intake forms list SHALL show, for each published form, how many submits it took in the current calendar month, and SHALL mark a published form that would be refused if it were published now as needing a check (board PqIntakeForm, "Gekoppeld, controle nodig"), with the findings the publish check gives. A check that cannot run SHALL read as needing one. A draft SHALL read "not yet published" and an unpublished form "not published", without a count. The count SHALL be a tally per form and month, holding nothing of the answers: pipelinq keeps no submission store. A refused submit SHALL NOT be counted, and a count that fails SHALL NOT refuse a submit that was stored.

#### Scenario: A published form shows its submits this month
@e2e exclude covered by intakeForms.spec.js::shows each published form's submits this month, and "Published, needs a check" for a form that would be refused now (vitest): with the overview answering 126 submits this month for the published form f-afspraak, its submissions cell reads '126 this month' and its status 'Published'.
- **GIVEN** the published form "Afspraak balie" took 126 submits this month
- **WHEN** an admin opens the Intake forms list
- **THEN** its row reads "126 this month"

#### Scenario: A binding whose question is gone needs a check
@e2e exclude covered by tests/vitest/intakeForms.spec.js 'shows each published form's submits this month, and "Published, needs a check" for a form that would be refused now' (vitest): a published binding the overview flags needsCheck reads 'Published, needs a check'
- **GIVEN** the published binding "Melding openbare ruimte" maps the question "Kenteken", which is no longer on its Nextcloud Forms form
- **WHEN** an admin opens the Intake forms list
- **THEN** its status reads "Published, needs a check"

#### Scenario: A draft has no count
@e2e exclude covered by tests/vitest/intakeForms.spec.js 'says a draft is not yet published and an unpublished form is not published, without a count' (vitest): a draft form's submits read 'not yet published'
- **GIVEN** the draft form "Contactformulier website"
- **WHEN** an admin opens the Intake forms list
- **THEN** its submits read "not yet published"

#### Scenario: The first submit of a month starts the count again
@e2e exclude covered by WebFormSubmissionCountTest::testANewMonthStartsAgain (phpunit): after November's submits the count on 1 December reads 0, then 1 after one submit.
- **GIVEN** a form took 41 submits in November
- **WHEN** it takes its first submit on 1 December
- **THEN** its count this month is 1


### Requirement: An admin publishes a website form from its page after the check

Each website form SHALL have its own page in the admin settings, reached from the Intake forms list. A form that is not published SHALL offer Publish, which SHALL show where its questions live, what a submit becomes, the fields it takes (the required ones marked) and its key, SHALL run the publish check without saving (`POST /api/web-forms/check`) and list each finding, and SHALL keep Publish unavailable while there is a finding (board PqIntakeForm, "Publiceren controleert de sleutel en de verplichte velden en weigert bij een fout"). Publishing SHALL save the form with status `published`, so the server checks it again on save; a refusal SHALL be shown and nothing SHALL change.

#### Scenario: A form with findings cannot be published
@e2e exclude covered by WebFormBindingCheckTest::testAKeyConflictAndAnUnmappedRequiredPropertyAreBothListed (phpunit): a form whose key another published form uses and whose required title no field fills gets both findings (key-taken and required-unmapped) from one check; the Publish button state is the UI of that list.
- **GIVEN** the draft form "Contactformulier website" whose key another published form uses and whose required `title` no field fills
- **WHEN** an admin opens Publish on its page
- **THEN** both findings are listed and Publish is unavailable

#### Scenario: A form without findings is published
@e2e exclude covered by WebFormCheckControllerTest::testAFormWithoutFindingsIsPublishable (phpunit) and tests/vitest/webFormPublish.spec.js 'publishes a form without findings' and 'publishes by saving status published on the form' (vitest): a form the check finds nothing in answers publishable true, and the panel then saves status published on the form; flipping the publishable flag or the saved status fails them.
- **GIVEN** a draft form the check finds nothing in
- **WHEN** an admin publishes it
- **THEN** the form is saved with status `published`

#### Scenario: The server's refusal is shown
- **GIVEN** a form that passed the check but changed before it was saved
- **WHEN** the save is refused
- **THEN** the refusal is shown and the form stays as it was
@e2e exclude covered by tests/vitest/webFormBinding.spec.js "shows the server's refusal and stays open" (vitest): a refused PATCH puts the server's message on the dialog and the dialog does not close


### Requirement: An admin links each question of a Nextcloud Forms form to a field of the destination

The page of a website form bound to a Nextcloud Forms form SHALL offer a binding screen with one row per question as Nextcloud Forms holds it now (its text, type and whether it is required) and the destination field it fills, chosen from the destination's fields that a submit may set (read-only fields left out, required ones marked). A field the binding links to a question that is no longer on the form SHALL show as an unknown question that the admin can remove (board PqIntakeForm, "Onbekende vraag: staat niet meer in het formulier"). Saving SHALL write the links as the form's mapping fields, keeping the fixed values and each field's other settings; the server SHALL check the binding again on save and a refusal SHALL be shown. Without Nextcloud Forms the screen SHALL say so and offer no save.

#### Scenario: The binding shows each question with its field
- **GIVEN** the binding "Melding openbare ruimte" of Nextcloud Forms form 5, whose question "Wat is er aan de hand?" is a required long text linked to `description`
- **WHEN** an admin opens Link questions on its page
- **THEN** the row reads "Wat is er aan de hand?", "long text, required", with Description chosen

#### Scenario: A question that is gone can be removed
- **GIVEN** the binding links the question "Kenteken", which is no longer on form 5
- **WHEN** an admin opens Link questions
- **THEN** that row reads as an unknown question, and removing it and saving drops it from the mapping
@e2e exclude covered by tests/vitest/webFormBinding.spec.js 'has one row per question with the field it fills, then the linked question that is gone' and 'removes the unknown line and saves the binding with the picked field' (vitest): Kenteken (question 99, no longer on the form) reads as an unknown row; removing it and saving leaves only fields 11-14 in the mapping

#### Scenario: Saving keeps the fixed values
- **GIVEN** a binding whose fixed values set ticket type melding and channel website
- **WHEN** an admin links the question "Foto" to Attachment and saves
- **THEN** the mapping holds the new link and the same fixed values
@e2e exclude covered by tests/vitest/webFormBinding.spec.js 'removes the unknown line and saves the binding with the picked field' (vitest): linking question 14 to Attachment and saving PATCHes a mapping whose fixed values equal the binding's (ticketType melding, channel website)


### Requirement: An admin links a form from Nextcloud Forms as a draft website form

The Intake forms list SHALL offer "Link a form from Nextcloud Forms" (board PqIntakeForm). It SHALL offer the Nextcloud Forms forms the admin owns or that are shared with them, each once, and what a submit becomes (a request, a report or a complaint). Linking SHALL save a draft website form bound to the chosen form (`formsFormId`), named after it unless the admin typed another name, with a key made from the name (lowercase letters, digits and dashes) and the fixed values ticket type and channel website, and SHALL open its page, where its questions are linked and it is published. A draft SHALL take no submits. The questions SHALL stay in Nextcloud Forms; pipelinq builds no form (decision 179). Without a Forms form to link, the dialog SHALL say so.

#### Scenario: A Forms form is linked as a draft
- **GIVEN** the admin owns the Nextcloud Forms form 5 "Melding openbare ruimte"
- **WHEN** they link it as a report
- **THEN** a draft website form "Melding openbare ruimte" with key `melding-openbare-ruimte`, `formsFormId` 5, ticket type melding and channel website is saved, and its page opens
@e2e exclude covered by tests/vitest/webFormLink.spec.js 'is a draft bound to the Forms form, into a ticket of the chosen type on channel website' and 'names the website form after the picked Forms form and saves the draft, then opens its page' (vitest): Forms form 5 'Melding openbare ruimte' becomes a draft with key melding-openbare-ruimte, formsFormId 5 and fixed ticketType melding and channel website, which is saved and its page opened

#### Scenario: No form to link
@e2e exclude covered by tests/vitest/webFormLink.spec.js 'says so when there is no Forms form to link' (vitest): with no Forms form owned or shared the Link a form dialog says there is no Nextcloud Forms form to link
- **GIVEN** the admin has no Nextcloud Forms form, owned or shared
- **WHEN** they open Link a form from Nextcloud Forms
- **THEN** the dialog says there is no form to link


## Dependencies
- Pipelinq contact, lead, and request entities (OpenRegister schemas)
- Pipeline configuration (for default lead placement)
- Nextcloud notification system (OCP\Notification\IManager)
- Nextcloud Files (OCP\Files\IRootFolder) for file uploads
- CORS configuration for cross-origin form submissions
- Nextcloud public route system (`#[PublicPage]` attribute on controllers)
- SystemTag lead sources (for auto-setting source to "website")
- CRM workflow automation spec (for triggering automations on form-created entities)

---

### Current Implementation Status

**Implemented:**
- Nothing from this spec is implemented. There are no form builder components, public form endpoints, or embed code generation.

**Not yet implemented:**
- **Form builder UI:** No form builder component or form entity/schema.
- **Form field types:** No configurable field type system.
- **Field-to-entity mapping:** No mechanism to map form fields to contact/lead/request properties.
- **Form submission creates CRM entities:** No public submission endpoint. No contact deduplication by email.
- **Form embedding:** No iframe or JavaScript embed snippet generation. No public controller routes.
- **Custom styling:** No form style configuration.
- **Spam protection:** No honeypot field, rate limiting, or CAPTCHA integration.
- **Form management:** No form list, submission history, or CSV export.
- **Public API routes:** No public (non-authenticated) controller endpoints for form rendering or submission.
- **CORS configuration:** No cross-origin headers for external form submissions.
- **Form analytics:** No submission statistics or conversion tracking.
- **File upload for public forms:** No public file upload endpoint.
- **NL Design System styling:** No design token integration for government forms.

**Partial implementations:**
- `#[PublicPage]` attribute is available in Nextcloud for creating public routes (used by other apps).
- OpenRegister API provides the entity creation backend (contacts, leads, requests).
- SystemTag-based lead sources include "website" (initialized in `InitializeSettings.php`).
- NotificationService exists and can be reused for form submission notifications.
- Nextcloud Files integration (IRootFolder) is available for file uploads.

### Standards & References
- **CORS (Cross-Origin Resource Sharing):** Required for forms embedded on external websites.
- **hCaptcha / Cloudflare Turnstile:** CAPTCHA providers mentioned in the spec. hCaptcha preferred for GDPR compliance.
- **HTTPS:** All public form endpoints must be served over HTTPS.
- **GDPR/AVG:** Public forms collecting personal data must comply with privacy regulations. IP address hashing, data retention policies, and right-to-deletion support are required.
- **Nextcloud public routes:** Nextcloud supports public (non-authenticated) controller routes via `#[PublicPage]` attribute.
- **NL Design System:** CSS custom properties (design tokens) for government website integration.
- **WCAG AA:** All forms must be accessible, including CAPTCHA alternatives.
- **Shadow DOM:** Used for style isolation in JavaScript embed mode.
- **Krayin web-forms:** Competitive reference for web-to-lead form patterns (attribute selection, color customization, embed snippet).
- **EspoCRM Lead Capture:** Competitive reference for webhook-based lead creation from external forms.

### Specificity Assessment
- The spec now defines 12 requirements with 3-5 scenarios each, covering the form builder, field mapping, entity creation, embedding, styling, spam protection, success/error handling, form management, submission history, public API routes, data storage, and analytics.
- **Implementable incrementally:** MVP covers the form builder, field mapping, entity creation, embedding (iframe + JS), spam protection (honeypot + rate limiting), success/error handling, form management, public routes, and data storage. V1 adds custom styling (NL Design System), submission history/export, field conditional visibility, and analytics. Enterprise features are not defined (this is a complete feature at V1).
- **Resolved:** Forms are stored as OpenRegister objects with a form schema.
- **Resolved:** Public URL structure is `/apps/pipelinq/public/forms/{slug}`.
- **Resolved:** File uploads use Nextcloud Files with service account ownership.
- **Resolved:** CORS is configurable per form with default allow-all.
- **Resolved:** AVG compliance addressed via IP hashing, data retention, and deletion support.
- **Design decision:** Forms support single-page layout only (no multi-step wizards in MVP/V1). Multi-step forms may be added as Enterprise feature.
- **Design decision:** Duplicate contact handling uses email as primary dedup key, with phone as secondary soft match (logged but not blocked).
