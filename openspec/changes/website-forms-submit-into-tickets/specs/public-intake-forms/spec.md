# public-intake-forms Delta: website-forms-submit-into-tickets

**Status**: draft
**Scope**: resolves the contradiction between the in-app builder (L24 to L499) and the Forms leaf (L587 to L651) under decision 179. One model: pipelinq builds no forms; a form built elsewhere (an external website, Nextcloud Forms, a fleet form authored in buildiq and hosted by portaliq) names its pipelinq destination, is checked against it when published, and a submit creates that destination in the request. No submission store, no retry queue.

## ADDED Requirements

### Requirement: A public pipelinq form names its destination and is checked when published

A public form that feeds pipelinq SHALL declare its own pipelinq destination (`ticket`, `lead`, `contact`, or a contact plus lead as several writes); there is no fixed default (decision 181). In pipelinq this declaration is a `webForm` object. Saving a `webForm` with status `published` SHALL run OpenRegister's form destination validator over each write, and SHALL be refused on any finding, from the first release (decision 181, Q9). It SHALL also be refused when it names no destination, a destination that does not exist, or a key another published form already uses. A draft MAY be saved incomplete. When the check cannot run, the save SHALL be refused. A submit SHALL create the destination in the request. pipelinq SHALL ship no form builder and no submission store of its own.

Every submit is written by pipelinq's system account, a signed-in subject, so the check asks whether the destination grants create to signed-in users, whatever the form's own audience.

#### Scenario: A form into a lead without a title is refused
- **GIVEN** a form into `lead` that maps no field and no fixed value to the required `title`
- **WHEN** its author publishes it
- **THEN** the publish is refused with `required-unmapped` on `title`

#### Scenario: A draft is saved half made
- **GIVEN** a form with status `draft` and no destination yet
- **WHEN** its author saves it
- **THEN** it is saved, and takes no submits

#### Scenario: Two published forms cannot share a key
- **GIVEN** a published form with key `website-support`
- **WHEN** a second form with that key is published
- **THEN** the publish is refused with `key-taken`

@e2e exclude the admin screen for website forms waits for board PqIntakeFormulier (design-system #194, decision 162). The refusal is asserted by PHPUnit through the real creating and updating events (WebFormBindingListenerTest, WebFormBindingCheckTest)

### Requirement: A Nextcloud Forms form feeds pipelinq only through a checked binding

A Nextcloud Forms form SHALL feed pipelinq only through a published `webForm` that names it (`formsFormId`) and maps its question ids onto the destination's properties (decision 181, Q6). When the binding is saved, each mapped question SHALL be judged with its real type and options as Nextcloud Forms holds them now, not as the binding claims; a question that is not on the form, or a binding on an instance without Nextcloud Forms, SHALL refuse the publish. When Nextcloud Forms reports a submit, pipelinq SHALL create the destination from that submit's answers in the same event, idempotent on the submission id. The answers stay in Nextcloud Forms as that app's own record. A refused submit SHALL be logged with the form id, submission id and finding codes, never the answers.

#### Scenario: A bound answer creates its ticket
- **GIVEN** a published binding of Nextcloud Forms form 5 into `ticket`
- **WHEN** someone submits form 5
- **THEN** a ticket exists, made from the mapped answers

#### Scenario: A binding to a question that is not on the form is refused
- **GIVEN** a binding that maps question 99, which form 5 does not have
- **WHEN** its author publishes it
- **THEN** the publish is refused with `question-unknown`

#### Scenario: An answer on an unbound form creates nothing
- **GIVEN** Nextcloud Forms form 6, which no published binding names
- **WHEN** someone submits it
- **THEN** nothing is created in pipelinq

@e2e exclude needs a Nextcloud Forms install on a live instance; asserted by PHPUnit (FormsSubmissionListenerTest, FormsQuestionReaderTest) and owed in the live pass (decision 139)

### Requirement: The intake forms list shows each form's submits this month and whether it needs a check

The Intake forms list SHALL show, for each published form, how many submits it took in the current calendar month, and SHALL mark a published form that would be refused if it were published now as needing a check (board PqIntakeFormulier, "Gekoppeld, controle nodig"), with the findings the publish check gives. A check that cannot run SHALL read as needing one. A draft SHALL read "not yet published" and an unpublished form "not published", without a count. The count SHALL be a tally per form and month, holding nothing of the answers: pipelinq keeps no submission store. A refused submit SHALL NOT be counted, and a count that fails SHALL NOT refuse a submit that was stored.

#### Scenario: A published form shows its submits this month
- **GIVEN** the published form "Afspraak balie" took 126 submits this month
- **WHEN** an admin opens the Intake forms list
- **THEN** its row reads "126 this month"

#### Scenario: A binding whose question is gone needs a check
- **GIVEN** the published binding "Melding openbare ruimte" maps the question "Kenteken", which is no longer on its Nextcloud Forms form
- **WHEN** an admin opens the Intake forms list
- **THEN** its status reads "Published, needs a check"

#### Scenario: A draft has no count
- **GIVEN** the draft form "Contactformulier website"
- **WHEN** an admin opens the Intake forms list
- **THEN** its submits read "not yet published"

#### Scenario: The first submit of a month starts the count again
- **GIVEN** a form took 41 submits in November
- **WHEN** it takes its first submit on 1 December
- **THEN** its count this month is 1

@e2e exclude the counts and the check need published forms with submits on a live instance; asserted by PHPUnit (WebFormSubmissionCountTest, WebFormOverviewTest, WebFormIntakeServiceTest, WebFormCheckControllerTest) and Vitest (intakeForms.spec.js), and owed in the live pass (decision 139)

### Requirement: An admin publishes a website form from its page after the check

Each website form SHALL have its own page in the admin settings, reached from the Intake forms list. A form that is not published SHALL offer Publish, which SHALL show where its questions live, what a submit becomes, the fields it takes (the required ones marked) and its key, SHALL run the publish check without saving (`POST /api/web-forms/check`) and list each finding, and SHALL keep Publish unavailable while there is a finding (board PqIntakeFormulier, "Publiceren controleert de sleutel en de verplichte velden en weigert bij een fout"). Publishing SHALL save the form with status `published`, so the server checks it again on save; a refusal SHALL be shown and nothing SHALL change.

#### Scenario: A form with findings cannot be published
- **GIVEN** the draft form "Contactformulier website" whose key another published form uses and whose required `title` no field fills
- **WHEN** an admin opens Publish on its page
- **THEN** both findings are listed and Publish is unavailable

#### Scenario: A form without findings is published
- **GIVEN** a draft form the check finds nothing in
- **WHEN** an admin publishes it
- **THEN** the form is saved with status `published`

#### Scenario: The server's refusal is shown
- **GIVEN** a form that passed the check but changed before it was saved
- **WHEN** the save is refused
- **THEN** the refusal is shown and the form stays as it was

@e2e exclude needs a live instance with OpenRegister's form destination validator; asserted by Vitest (webFormPublish.spec.js, mounted) and PHPUnit (WebFormCheckControllerTest, WebFormBindingListenerTest), and owed in the live pass (decision 139)

### Requirement: An admin links each question of a Nextcloud Forms form to a field of the destination

The page of a website form bound to a Nextcloud Forms form SHALL offer a binding screen with one row per question as Nextcloud Forms holds it now (its text, type and whether it is required) and the destination field it fills, chosen from the destination's fields that a submit may set (read-only fields left out, required ones marked). A field the binding links to a question that is no longer on the form SHALL show as an unknown question that the admin can remove (board PqIntakeFormulier, "Onbekende vraag: staat niet meer in het formulier"). Saving SHALL write the links as the form's mapping fields, keeping the fixed values and each field's other settings; the server SHALL check the binding again on save and a refusal SHALL be shown. Without Nextcloud Forms the screen SHALL say so and offer no save.

#### Scenario: The binding shows each question with its field
- **GIVEN** the binding "Melding openbare ruimte" of Nextcloud Forms form 5, whose question "Wat is er aan de hand?" is a required long text linked to `description`
- **WHEN** an admin opens Link questions on its page
- **THEN** the row reads "Wat is er aan de hand?", "long text, required", with Description chosen

#### Scenario: A question that is gone can be removed
- **GIVEN** the binding links the question "Kenteken", which is no longer on form 5
- **WHEN** an admin opens Link questions
- **THEN** that row reads as an unknown question, and removing it and saving drops it from the mapping

#### Scenario: Saving keeps the fixed values
- **GIVEN** a binding whose fixed values set ticket type melding and channel website
- **WHEN** an admin links the question "Foto" to Attachment and saves
- **THEN** the mapping holds the new link and the same fixed values

@e2e exclude needs a Nextcloud Forms install on a live instance; asserted by Vitest (webFormBinding.spec.js, mounted) and PHPUnit (WebFormBindingOptionsTest, WebFormCheckControllerTest), and owed in the live pass (decision 139)

### Requirement: An admin links a form from Nextcloud Forms as a draft website form

The Intake forms list SHALL offer "Link a form from Nextcloud Forms" (board PqIntakeFormulier). It SHALL offer the Nextcloud Forms forms the admin owns or that are shared with them, each once, and what a submit becomes (a request, a report or a complaint). Linking SHALL save a draft website form bound to the chosen form (`formsFormId`), named after it unless the admin typed another name, with a key made from the name (lowercase letters, digits and dashes) and the fixed values ticket type and channel website, and SHALL open its page, where its questions are linked and it is published. A draft SHALL take no submits. The questions SHALL stay in Nextcloud Forms; pipelinq builds no form (decision 179). Without a Forms form to link, the dialog SHALL say so.

#### Scenario: A Forms form is linked as a draft
- **GIVEN** the admin owns the Nextcloud Forms form 5 "Melding openbare ruimte"
- **WHEN** they link it as a report
- **THEN** a draft website form "Melding openbare ruimte" with key `melding-openbare-ruimte`, `formsFormId` 5, ticket type melding and channel website is saved, and its page opens

#### Scenario: No form to link
- **GIVEN** the admin has no Nextcloud Forms form, owned or shared
- **WHEN** they open Link a form from Nextcloud Forms
- **THEN** the dialog says there is no form to link

@e2e exclude needs a Nextcloud Forms install on a live instance; asserted by Vitest (webFormLink.spec.js, mounted), and owed in the live pass (decision 139)

## MODIFIED Requirements

### Requirement: Forms are provided by the Forms leaf, not an in-app builder

Pipelinq SHALL NOT ship an in-app form builder or store form responses. Form authoring and responses SHALL live in the app that builds the form: Nextcloud Forms through the OpenRegister forms leaf (`integration-forms`), or the fleet form (buildiq-authored, portaliq-hosted). A response SHALL reach pipelinq only as the destination object a checked binding creates. Survey responses are their own destination (see `customer-satisfaction`), not a response store of this capability.

#### Scenario: Bespoke form builder and schemas are removed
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
- **GIVEN** a CRM intake form is needed in Nextcloud Forms
- **WHEN** it is bound to pipelinq
- **THEN** a published `webForm` names it and its destination, and each response creates that destination

## REMOVED Requirements

### Requirement: Form Builder

**Reason**: authoring belongs to buildiq (ADR-085) or Nextcloud Forms; a second builder would need its own destination check.
**Migration**: none; the builder was never built.

### Requirement: Form Data Storage

**Reason**: the `formSubmission` log schema is an in-between store (decision 179).
**Migration**: none; never built. Submission history reads destination objects by their source.

### Requirement: Form Success and Error Handling

**Reason**: its retry queue for server errors is an in-between store. Errors follow hydra `form-destination`: 422 per field, 503 with the answers kept in the form.
**Migration**: none; never built.

### Requirement: Submission History and Export

**Reason**: reads a `formSubmission` store that will not exist.
**Migration**: history lists destination objects carrying the form's key as `source`.

### Requirement: Existing response data migration is a documented follow-up

**Reason**: replaced by the drain of `enquiry` in this change; legacy `intakeSubmission` objects are drained by the same command into the destination their form names, or reported.
**Migration**: `occ pipelinq:enquiry:drain --include-intake-submissions`.

### Requirement: Public survey rendering and submission — documented operations

**Reason**: a generated placeholder describing a builder-era survey runner that is not built; surveys belong to `customer-satisfaction`.
**Migration**: none.

### Requirement: Public survey rendering and submission — results derived from current CRM state

**Reason**: a generated placeholder for the same unbuilt survey runner.
**Migration**: none.

### Requirement: Public survey rendering and submission — defensive handling of absent or invalid input

**Reason**: a generated placeholder for the same unbuilt survey runner.
**Migration**: none.

### Requirement: Forms and surveys UI — documented operations

**Reason**: a generated placeholder for the in-app builder screens this change removes.
**Migration**: none.

### Requirement: Forms and surveys UI — results derived from current CRM state

**Reason**: a generated placeholder for the in-app builder screens this change removes.
**Migration**: none.

### Requirement: Forms and surveys UI — defensive handling of absent or invalid input

**Reason**: a generated placeholder for the in-app builder screens this change removes.
**Migration**: none.
