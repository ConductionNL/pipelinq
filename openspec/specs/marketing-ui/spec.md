---
status: in-progress
---

# marketing-ui Specification

**OpenSpec changes**: [marketing-segments-ui-repair](../../changes/marketing-segments-ui-repair/) _(in progress)_ — mounts `SegmentBuilder.vue` into a Segments page and adds a Templates page, both reachable from the Marketing menu; removes the `@e2e exclude` on "Segment Builder UI Composes Rule Trees" now that the component is reachable.

## Purpose
Provides the marketing blast user interface: a segment form (manifest config over nc-vue's condition-group editor) for visually composing AND/OR rule trees with live validation and member-size estimates, a BlastForm wizard that walks the marketer through name, segment, template, channel, schedule, and A/B and gates sending on compliance, and a BlastMonitor that polls for real-time send progress, totals, and events and can cancel a sending blast.

## Requirements

### Requirement: Segment Builder UI Composes Rule Trees

The Segments index page's Add action and row Edit action open the built-in form, declared in `src/manifest.d/75-marketing-blasts.json` (segment-form-dialog-as-manifest-config): the rules are nc-vue's `conditionGroup` field over `CnConditionGroupEditor`, with `src/components/SegmentEstimate.vue` under it as the field's hint widget (`SegmentRuleNode.vue`, `SegmentBuilder.vue` and `SegmentFormDialog.vue` are gone). Both scenarios below are exercised end to end by `tests/e2e/spec-coverage/marketing.spec.ts` ("the Segment builder holds save until the rules are complete and valid, then estimates").

The segment form SHALL allow marketers to construct rule trees visually
using AND/OR logic with leaf predicates, validate them, and show a live size
estimate before commit.

#### Scenario: Visual rule tree with live validation

- **GIVEN** a marketer opens the segment form for entityType "contact"
- **WHEN** a predicate is unfinished, or the backend validator rejects it
- **THEN** the form SHALL disable save until resolved, and SHALL display a rejection as an error on the predicate it names

#### Scenario: Live size estimate shown

- **GIVEN** a valid rule tree
- **WHEN** the rules change
- **THEN** the form SHALL show "Estimated members: N" from a debounced backend call

### Requirement: Blast Creation Wizard Gates on Compliance

The new-blast wizard (`BlastWizardDialog`, a modal the Blasts index page's Add
opens) SHALL walk the marketer through basics (name and channel) → audience →
content (template) → delivery (transport, connector source, schedule) → A/B →
review, and SHALL check compliance before send. The channel comes before the
template because the templates offered are the channel's own.

#### Scenario: Missing-consent modal on send

@e2e exclude the modal is raised only when the compliance preflight returns a non-empty missing-contacts list for the chosen segment, and the send it guards dispatches through openconnector, which the CI instance does not install (.github/workflows/code-quality.yml pins `additional-apps` to openregister only) — so the branch cannot be entered in a browser run. The preflight that decides it is asserted by tests/Unit/Service/ComplianceServiceTest.php (testCheckSegmentComplianceMissingContacts, testPreflightBlastReturnsValidWhenAllChecksPass) and tests/Unit/Service/BlastServiceTest.php (testSendBlastQueuesCompliantSkipsNonCompliant).

- **GIVEN** a segment with contacts lacking email consent
- **WHEN** the marketer attempts to send
- **THEN** the wizard SHALL show a modal listing missing contacts with options "Skip and send", "Request consent", "Cancel"

#### Scenario: Email template validated before save

- **GIVEN** an email channel blast
- **WHEN** the selected template is checked
- **THEN** the wizard SHALL call the template validation endpoint and surface errors for missing unsubscribe token or address

### Requirement: Live Send Monitor

The BlastMonitor Vue component SHALL show real-time send progress with live
counts and an event timeline.

#### Scenario: Progress bar and totals update by polling

- **GIVEN** a Blast mid-send
- **WHEN** BlastMonitor is open
- **THEN** it SHALL poll `GET /api/blasts/:id` every 2 seconds, update the progress bar and totals grid, prepend new events to the timeline, and stop polling when status is "sent" or "failed"

#### Scenario: Cancel a sending blast

- **GIVEN** a Blast with status "sending"
- **WHEN** the marketer clicks "Cancel send"
- **THEN** the component SHALL POST `/api/blasts/:id/cancel` and show a cancelling state

### Requirement: Segments and Templates Pages Are Reachable From the Marketing Menu

The Marketing menu group SHALL list Segments and Templates ahead of Blasts
and Blast performance. The Segments page SHALL be a declarative `type:
"index"` page over the `segment` schema whose Add action and row Edit action
both open `SegmentFormDialog`, a modal in the index page's `form-dialog` slot
that mounts SegmentBuilder and saves through `POST` / `PATCH /api/segments`.
The index has no row selection, and a row click opens nothing.
The Templates page SHALL be a declarative `type: "index"` page over the
`campaignTemplate` schema whose Add action and row Edit action both open
`TemplateFormDialog`, a modal in the index page's `form-dialog` slot that
saves through `POST` / `PATCH /api/templates`, and whose fields are
conditional on the selected channel (email adds subject, sender, reply-to and
footer fields; SMS does not). That index likewise has no row selection, and
a row click opens nothing.

#### Scenario: Marketing menu lists Segments and Templates first

- **GIVEN** a user with Pipelinq access opens the Marketing menu group
- **THEN** the menu SHALL list, in order: Segments, Templates, Blasts, Blast performance

#### Scenario: Creating a segment from the Segments page

- **GIVEN** a marketer on the Segments index page
- **WHEN** they choose "New segment"
- **THEN** a `SegmentFormDialog` modal SHALL open in which they choose an audience (contact or customer), compose a rule tree with SegmentBuilder, and SHALL NOT be able to save until the tree is valid

#### Scenario: Template save surfaces a compliance error as a field error

- **GIVEN** a marketer in the new-template modal for an email channel
- **WHEN** they submit a body with no `{{unsubscribe_link}}` token
- **THEN** the modal SHALL call `POST /api/templates`, which rejects the save, SHALL render the returned error against the body field rather than only a banner, and SHALL stay open

### Requirement: The Templates Form Lets a Marketer Pick Articles

The campaign template form SHALL let a marketer choose and order published portaliq articles, each linking to the article in portaliq, and SHALL make the `{{articles}}` marker easy to place. Picking articles for a body without the marker SHALL warn and still save. Without portaliq the picker SHALL say articles are written there and offer no choices.

#### Scenario: A marketer picks two articles for a template

- **GIVEN** two published articles in portaliq
- **WHEN** a marketer opens a campaign template, picks both and saves
- **THEN** the template SHALL be stored with both portaliq article ids in the chosen order

#### Scenario: Picking articles for a body without the marker warns the marketer

- **GIVEN** a campaign template whose body carries no `{{articles}}` marker
- **WHEN** a marketer picks an article
- **THEN** the form SHALL warn that the articles will not appear until the marker is placed
- **AND** saving SHALL still succeed

#### Scenario: The blast preview shows the embedded articles

- **GIVEN** a campaign template naming two portaliq articles and carrying the marker
- **WHEN** a marketer previews a blast built on that template
- **THEN** the preview SHALL show both articles' titles and summaries where the marker stood

### Requirement: The Marketing Menu Reaches Social Publishing

The Marketing group SHALL carry Social accounts, Social posts and Social performance, after the mailing entries and before Search queries, so the section reads in the order the work happens: write, send, post, measure. Every one of the three SHALL be a real page reached by its own path, never a hash route.

#### Scenario: The Marketing group reaches the three social pages

- **WHEN** a marketer opens the Marketing group in the navigation
- **THEN** Social accounts, Social posts and Social performance SHALL be listed
- **AND** opening each SHALL land on its own page without a hard error

#### Scenario: The social posts page lists the seeded posts

- **WHEN** a marketer opens the Social posts page
- **THEN** the seeded posts SHALL be listed with their status
- **AND** a post an agent drafted SHALL be marked as such

### Requirement: A Marketer Composes One Post for Several Networks

The composer SHALL take one body, media, a link, the accounts the post goes to and a moment to send it, and SHALL let a marketer write a variant per network without retyping the rest. It SHALL show, per network, how much of the body fits, and SHALL refuse to submit a variant that does not fit. Submitting SHALL put the post up for approval rather than schedule it, and the approval SHALL be a visible step rather than a checkbox.

#### Scenario: A marketer writes a variant for one network only

- **GIVEN** a post with a body and two accounts on different networks
- **WHEN** the marketer writes a variant for one of the two and saves
- **THEN** the stored post SHALL carry that one variant
- **AND** the other network SHALL still use the post's own body

#### Scenario: The composer says when a variant does not fit

- **WHEN** a marketer types a variant longer than its network accepts
- **THEN** the composer SHALL say so and SHALL NOT let the post be submitted for approval

#### Scenario: The calendar shows what goes out when

- **WHEN** a marketer opens the Social posts page
- **THEN** scheduled posts SHALL be listed by the moment they go out
- **AND** a failed post SHALL show its reason and offer a retry

### Requirement: Events of the same moment keep their order in the send monitor

The send monitor's Recent events MUST list the newest event first, and events with the same timestamp MUST keep the order in which the deliveries are returned.

#### Scenario: Eight deliveries in the same minute
- GIVEN eight deliveries of "Subsidieronde voor buurtinitiatieven" all sent at 10:02, returned a***@ziggo first and r***@sportcentrum last
- WHEN Pieter opens the send monitor
- THEN Recent events lists them in that order

### Requirement: A custom view's page title starts 28px under the content top

The Weekly review, Search insight and Forecast views MUST start their page header 28px under the content top, so the title stands where the Dq page headers stand.

#### Scenario: Opening the weekly review
- GIVEN the board look
- WHEN Pieter opens Weekoverzicht
- THEN its title stands 28px under the top of the content, as on DqProcessAnalysis

### Requirement: A segment groups its rules

The segment editor SHALL let a marketer combine conditions in groups. Every
group SHALL show a radio choice "How the conditions combine" with "Match all
conditions" (AND) and "Match any condition" (OR). The root group SHALL offer
Add condition and Add group; an inner group SHALL offer Add condition and a
written Remove group, and SHALL NOT offer Add group. Each row SHALL show its
connector ("Where", then "and" or "or"), and a row holding an inner group
SHALL show the caption "all of these" or "one of these". Every condition SHALL
have a Remove condition button. The editor SHALL be nc-vue's
`CnConditionGroupEditor` with pipelinq's fields and operators.

#### Scenario: Build a group

- **GIVEN** a privileged marketer creating a segment for the audience Customers
- **AND** one condition "Place equals Zuiddrecht"
- **WHEN** the marketer clicks Add group
- **THEN** an indented group appears after the condition, holding one empty condition
- **AND** the group header shows the combinator choice and Remove group
- **AND** the group offers Add condition but no Add group
- **AND** the estimate note reads "Complete every condition to see the estimate."

#### Scenario: Mix AND and OR

- **GIVEN** the root set to "Match all conditions" with "Place equals Zuiddrecht"
- **AND** an inner group set to "Match any condition" with "Industry equals horeca" and "Industry equals detailhandel"
- **THEN** the root rows read "Where" and "and", with the caption "one of these" before the group
- **AND** the inner rows read "Where" and "or"
- **AND** the preview request carries AND(place, OR(industry, industry))

#### Scenario: Remove a condition or a group

- **GIVEN** the tree of the previous scenario
- **WHEN** the marketer removes "Industry equals detailhandel"
- **THEN** the inner group keeps one condition
- **WHEN** the marketer then clicks Remove group
- **THEN** the group and its condition are gone and the root keeps "Place equals Zuiddrecht"

#### Scenario: The preview counts the whole tree

- **GIVEN** every condition in every group is filled in
- **WHEN** the rules stop changing for 400 ms
- **THEN** one `POST /api/segments/preview` carries the whole tree
- **AND** the note shows "Estimated members: N" with the count the server returns
- **AND** while any condition or group is unfinished, no preview is sent

#### Scenario: Saving keeps the groups

- **GIVEN** a complete, valid tree with an inner group
- **WHEN** the marketer clicks Create segment
- **THEN** `POST /api/segments` stores `rules` as the tree, inner group included
- **AND** reopening the segment shows the same groups, combinators and conditions
- **AND** Create segment stays disabled while an inner group has no conditions

#### Scenario: An existing flat segment reads as one group

- **GIVEN** a stored segment whose `rules` is an AND of three conditions, like every Zuiddrecht example segment
- **WHEN** a marketer opens it
- **THEN** the root group shows the three conditions with "Match all conditions" chosen
- **AND** Add condition and Add group are offered
- **AND** saving without changes stores the same tree

#### Scenario: A segment stored as a bare condition opens as a group

- **GIVEN** a stored segment whose `rules` is one condition object without `type`
- **WHEN** a marketer opens it
- **THEN** the root group shows that one condition, with Add condition and Add group
- **AND** saving stores `{type: AND, children: [the condition]}`

#### Scenario: A deeper tree from the API stays readable

- **GIVEN** a segment written through the API with a group inside an inner group, and a NOT group
- **WHEN** a marketer opens it
- **THEN** every level renders, and Add group shows on the root only
- **AND** the NOT group shows as a locked row "These conditions are kept as written" with Remove

### Requirement: The segment form is declared in the manifest

The Segments page SHALL open a segment form declared in the app manifest,
not an app-owned dialog component. The form's `rules` field SHALL be nc-vue's
condition-group field over pipelinq's fields and operators, and the form SHALL
save through `POST /api/segments` and `PATCH /api/segments/{id}`, so the rule
tree is validated and the privilege is checked exactly as before.

#### Scenario: A segment is created through the declared form

- **GIVEN** a privileged marketer on the Segments page
- **WHEN** the marketer clicks New segment, names it, builds "Place equals Zuiddrecht" and a group, and clicks Create segment
- **THEN** one `POST /api/segments` stores the tree, inner group included
- **AND** no pipelinq-owned dialog component is mounted

#### Scenario: A refused tree shows its reason on the rules field

- **GIVEN** the form open with a tree the endpoint refuses
- **WHEN** the marketer saves
- **THEN** the endpoint's message shows on the rules field and nothing is stored

### Requirement: The send monitor shows each recipient's opens and clicks

The send monitor of a mailing SHALL list its recipients with their latest status, so a marketer sees who opened it and who clicked. Each recipient's delivery record SHALL keep the links that recipient clicked.

#### Scenario: Two recipients, one click
- GIVEN a mailing sent to Anna and Bram
- AND Anna opened it and clicked the link to the pricing page, Bram opened it only
- WHEN the marketer opens the send monitor
- THEN Anna is listed as Clicked and Bram as Opened
- AND Anna's delivery record lists the pricing page link under clicked links
- @e2e exclude tracking events need a live mail provider; covered by PHPUnit `TrackingLinkServiceTest`

### Requirement: The Marketing menu no longer carries Articles

pipelinq SHALL NOT offer an Articles page, an article editor or an Articles card on the Modules page. The addresses `/articles` and `/articles/:id` SHALL redirect to portaliq's Articles page and to the same article there when portaliq is installed.

#### Scenario: An old article link opens the article in portaliq

- **GIVEN** an article that moved to portaliq
- **WHEN** a marketer opens its old pipelinq address
- **THEN** the browser SHALL land on that article in portaliq
