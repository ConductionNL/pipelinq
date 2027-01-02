# marketing-campaigns Specification

## Purpose
Gives a marketer one campaign record that owns its tracking value, mints its links, creates its landing page in portaliq and turns a landing-page submission into a contact, a lead and a touchpoint. Attribution is computed when the report is read, in three models, and the report says whether it closed on a paid invoice or on a won lead.

## Requirements

### Requirement: A campaign owns its campaign value and its channel vocabulary

A `campaign` object MUST carry a name, a goal, a `utmCampaign` slug, a `utmSource` and a `utmMedium`, the mailings and posts it groups, its landing page and form references, its dates and its budget.

`utmCampaign` MUST be minted from the name on first save and MUST NOT change afterwards, because the value is already written into portaliq's rollups and into links that have left the building. Renaming a campaign MUST leave its slug untouched.

`utmSource` and `utmMedium` MUST be lowercase and MUST be drawn from the vocabularies in the app-config values `campaign.utm_sources` and `campaign.utm_mediums`, which an administrator maintains. A value outside the vocabulary MUST be rejected with the offending value and the allowed list named. `Linkedin` and `linkedin` are two campaigns in every analytics tool, so the case rule is enforced rather than corrected.

#### Scenario: The slug is minted once and survives a rename

@e2e exclude minting is a write-path invariant with no rendered difference: both the original and the renamed campaign show the same slug, so a browser cannot tell a frozen slug from a re-minted one that happened to agree. Asserted by tests/Unit/Service/CampaignServiceTest.php (testMintsTheSlugFromTheNameOnFirstSave, testKeepsTheSlugWhenTheCampaignIsRenamed).
- **WHEN** a campaign named "Webinar AI voor gemeenten" is saved and later renamed
- **THEN** its `utmCampaign` is `webinar-ai-voor-gemeenten` both times

#### Scenario: A source outside the vocabulary is refused
@e2e exclude covered by CampaignServiceTest::testRefusesASourceOutsideTheVocabulary and CampaignControllerTest::testAnUnknownSourceIsRefusedWithTheValueAndTheAllowedList (phpunit): saving utmSource 'Beurs' answers unknown_utm_source with the value and the configured sources and stores no campaign; the endpoint answers 422 carrying error, value and allowed
- **WHEN** a campaign is saved with `utmSource` `Beurs`
- **THEN** the write is refused with `unknown_utm_source`, and the response names `Beurs` and the configured vocabulary
@e2e exclude covered by CampaignServiceTest::testRefusesASourceOutsideTheVocabulary (phpunit): saving utmSource Beurs is refused with unknown_utm_source, names Beurs and the allowed vocabulary, and stores no campaign

#### Scenario: The Campaigns page lists the seeded campaign
- **WHEN** a marketer opens the Campaigns page under Marketing
- **THEN** the seeded campaign is listed with its goal and its campaign value

### Requirement: A tracked link is minted from the campaign when there is one

`CampaignLinkDecorator::utmFor()` MUST accept the campaign a blast belongs to and MUST resolve each of the four parameters separately: `utm_source` and `utm_medium` from the campaign when it sets them and `email` otherwise, `utm_campaign` from the campaign's `utmCampaign` when it is set and the blast's own slug otherwise, and `utm_content` always the blast id.

A blast that belongs to no campaign MUST be decorated exactly as it is today. Resolution is per parameter, so a campaign that names only a source MUST still produce the blast's own campaign value rather than an empty one.

`BlastService` MUST load the campaign named by the blast's `campaignId` and pass it to the decorator before it renders the body.

#### Scenario: The campaign's values win over the per-blast defaults

@e2e exclude decoration happens at send time inside the mail body handed to the transport, which no browser ever sees; the CI instance installs neither openconnector nor a mail sink. Asserted by tests/Unit/Service/CampaignLinkDecoratorTest.php (testCampaignSourceAndMediumWinOverTheEmailDefaults, testCampaignSlugWinsOverTheBlastName).
- **WHEN** a blast belongs to a campaign with `utmSource` `nieuwsbrief`, `utmMedium` `email` and `utmCampaign` `webinar-ai-voor-gemeenten`
- **THEN** its links carry `utm_source=nieuwsbrief`, `utm_medium=email`, `utm_campaign=webinar-ai-voor-gemeenten` and `utm_content=<blast id>`

#### Scenario: A partial campaign falls back per parameter
@e2e exclude covered by CampaignLinkDecoratorTest::testAPartialCampaignFallsBackPerParameter (phpunit): a campaign with only utmSource gives utm_source linkedin while utm_medium email and utm_campaign keep their per-blast values.

- **WHEN** the campaign sets `utmSource` and nothing else
- **THEN** `utm_source` is the campaign's, and `utm_medium` and `utm_campaign` keep their per-blast values
@e2e exclude covered by CampaignLinkDecoratorTest::testAPartialCampaignFallsBackPerParameter (phpunit)

#### Scenario: A blast without a campaign is unchanged
@e2e exclude covered by CampaignLinkDecoratorTest::testABlastWithoutACampaignIsUnchanged and ::testAddsAllFourParametersToABareLink (phpunit): without a campaign the decorated link is the same as before, with utm_source email, utm_medium email, the blast slug as utm_campaign and the blast id as utm_content.

- **WHEN** a blast has no `campaignId`
- **THEN** the four parameters are `email`, `email`, the blast slug and the blast id, as before this change

### Requirement: A campaign creates its landing page in portaliq

A "Create landing page" action MUST dispatch `OCA\Portaliq\Event\LandingPageRequestedEvent` with `sourceApp` `pipelinq`, the campaign's portal and route, its title and locale, an article payload built from the campaign's summary and body, a form definition, the campaign's UTM block, and an `externalReference` of `pipelinq:campaign:<campaign id>`. The FQCN MUST be `class_exists()`-guarded; with portaliq absent the action MUST fail with `portaliq_missing` and MUST NOT be attempted.

On success the campaign MUST record the returned `pageId`, `route`, `publicUrl` and `formId`. On failure the campaign MUST record nothing and the marketer MUST be shown portaliq's own error code, one of `unknown_portal`, `duplicate_route`, `invalid_article`, `invalid_form` and `write_failed`, translated for reading but never renamed or collapsed into a generic message: a duplicate route and an invalid form are fixed in different places.

#### Scenario: A created page is recorded on the campaign

@e2e exclude the CI instance does not install portaliq (`.github/workflows/code-quality.yml` pins `additional-apps` to openregister and planninq), so the listener that answers this event does not exist there and no page can be created. Asserted by tests/Unit/Service/LandingPageProvisioningServiceTest.php (testRecordsThePageRouteFormAndPublicUrlOnTheCampaign).
- **WHEN** the action succeeds for the route `/campagne/webinar-ai-voor-gemeenten`
- **THEN** the campaign's `landingPage` carries that route, the page id, the public URL and the form id

#### Scenario: Portaliq's error reaches the marketer unchanged

- **WHEN** portaliq answers `duplicate_route`
- **THEN** the response's `error` is `duplicate_route` and the campaign is not modified
- @e2e exclude covered by CampaignControllerTest::testPortaliqErrorsReachTheCallerVerbatim (phpunit): the 'duplicate route' case answers 409 with `error` `duplicate_route` and saves nothing

#### Scenario: Portaliq absent is its own answer
- **WHEN** the action runs on an instance without portaliq
- **THEN** the response's `error` is `portaliq_missing` and the campaign is not modified

### Requirement: A landing-page form submits into a lead, with its contact and touchpoint

A campaign's landing-page form SHALL declare `lead` as its destination, checked by OpenRegister's validator when the page is provisioned. The landing-page request SHALL carry that declaration as `form.destination`: the register, the schema, which answer writes which lead property, and the values every submit writes (title, source, campaign). A submit SHALL create the lead in the request. The lead SHALL keep what the visitor typed (`submitterName`, `submitterEmail`, `submitterOrganisation`) and what the page knew (`nonce`, `submittedAt`, `pageId`, `referrer`), so it is answerable before anyone matched a contact. pipelinq's lead-create listener SHALL match a contact by email, case-insensitively, or create one, SHALL match or create a client only when the visitor named an organisation, and SHALL append a `submit` touchpoint with the campaign, channel, UTM block, submission moment and nonce. The listener SHALL be idempotent on the nonce, SHALL act on any lead that carries those properties whichever form made it, and SHALL never block the lead. A submit with no usable email SHALL be refused on the email field.

A form made before forms named a destination SHALL get `lead` as its destination once, by a repair step that writes the same declaration a new form carries. The step SHALL leave a form that already names a destination alone, and SHALL touch only forms pipelinq asked for.

#### Scenario: A first submission creates a contact, a lead and a touchpoint
@e2e exclude covered by SubmittedLeadIntakeTest::testAFirstSubmissionCreatesItsContactAndClient and testTheStoredLeadGetsItsSubmitTouchpoint (phpunit): an unknown email gets a contact, the lead is named after the visitor and its stored row gets one submit touchpoint carrying the first and last touch.
- **WHEN** a landing-page form is submitted for an unknown email address
- **THEN** a lead with `firstTouch` and `lastTouch`, a contact and a `submit` touchpoint exist before the response returns

#### Scenario: A redelivered submission creates nothing twice
@e2e exclude covered by SubmittedLeadIntakeTest::testARedeliveredSubmissionCreatesNothingTwice (phpunit): a second delivery with the same nonce writes no touchpoint and no contact (one touchpoint, zero contacts after both); dropping the nonce guard fails it.
- **WHEN** the same submit arrives a second time with the same nonce as idempotency key
- **THEN** the response repeats the first lead's reference and no object is written

#### Scenario: A known contact gets a lead, not a duplicate contact
@e2e exclude covered by SubmittedLeadIntakeTest::testAKnownContactAndClientAreReused (phpunit): a submission for JANE.DOE@EXAMPLE.COM reuses the contact stored as jane.doe@example.com and the known client, leaving one contact and one client; dropping the lowercase of the address fails it.
- **WHEN** a submission arrives for `JANE.DOE@EXAMPLE.COM` and a contact exists for `jane.doe@example.com`
- **THEN** that contact is reused and only a lead and a touchpoint are written

#### Scenario: A new landing page names its destination
@e2e exclude covered by LandingPageProvisioningServiceTest::testTheRequestNamesTheLeadASubmitCreates (phpunit): the landing-page request's form destination is register pipelinq, schema lead, with the campaign fixed and a destination property for every form field.
- **WHEN** a campaign asks for its landing page
- **THEN** the request's form carries `destination` with register `pipelinq`, schema `lead`, a property for every form field, and the campaign as a fixed value

#### Scenario: An existing form gets its destination once
@e2e exclude covered by FormDestinationBackfillTest::testAFormWithoutADestinationSubmitsIntoItsCampaignsLead and testAFormThatNamesADestinationIsLeftAlone (phpunit): a form without a destination submits into lead with its campaign fixed, a form that names ticket is left alone.
- **GIVEN** a hosted form pipelinq asked for that names no destination, and one an administrator pointed at `ticket`
- **WHEN** the repair step runs, and runs again
- **THEN** the first form submits into `lead` with its campaign fixed, the second still submits into `ticket`, and the second run changes nothing

#### Scenario: A visitor who names no organisation gets no client
@e2e exclude covered by SubmittedLeadIntakeTest::testWithoutAnOrganisationNoClientIsMade (phpunit): the contact is made, no client is, and the client count stays at zero.
- **WHEN** a landing-page form is submitted without an organisation
- **THEN** the lead has a contact and no client, and no client is created

#### Scenario: An administrator is told when the account public forms write as has no addressbook
- **GIVEN** the background service account an anonymous submit writes as is usable but has never signed in, so it owns no addressbook
- **WHEN** an administrator opens the Pipelinq settings or the administration overview
- **THEN** both name the account, say that public forms save leads without their contact, and say to sign in as it once; an account that owns an addressbook, or one whose addressbook cannot be read, shows no such warning

### Requirement: Attribution is computed at report time in three models

`CampaignAttributionService` MUST compute first touch, last touch and linear attribution from the campaign's touchpoints, in one pass, and MUST NOT store the result. First touch gives a lead's whole value to its earliest touchpoint, last touch to its latest, and linear splits it evenly over its distinct touchpoints. Touchpoints of equal `occurredAt` MUST be ordered by their creation order so a report is reproducible.

A lead with exactly one touchpoint MUST report the same value under all three models.

#### Scenario: The three models divide one lead's value differently
@e2e exclude covered by CampaignAttributionServiceTest::testFirstTouchGivesTheEarliestTouchpointTheWholeValue, testLastTouchGivesTheLatestTouchpointTheWholeValue and testLinearSplitsEvenlyOverDistinctTouchpoints (phpunit): a won lead worth 3000 with three touchpoints gives 3000 to the first, 3000 to the last, and 1000 to each under linear.

- **WHEN** a lead worth 3000 has an email click, a site visit and a form submit
- **THEN** first touch gives 3000 to the click, last touch gives 3000 to the submit, and linear gives 1000 to each

#### Scenario: One touchpoint means the models agree
@e2e exclude covered by CampaignAttributionServiceTest::testASingleTouchpointMakesTheThreeModelsAgree (phpunit): with one touchpoint first, last and linear all attribute the lead's whole value to it.

- **WHEN** a lead has one touchpoint
- **THEN** all three models attribute its whole value to that touchpoint

### Requirement: Attribution closes on a paid invoice, or on a won lead, and the report says which

For each lead in a campaign the report MUST resolve a closing basis in this order.

1. The lead's client carries `shillinqOrganisationRef`, shillinq is installed, and that customer has AR invoices in `lifecycleState` `paid` dated inside the report window. Basis `paid_invoice`, value the summed `grossAmount`.
2. Otherwise the lead is won. Basis `won_lead`, value the lead's own `value`.
3. Otherwise the lead contributes nothing and counts as open.

An AR invoice MUST count at most once per report, whichever lead reaches it. Two leads for the same client would otherwise each claim it and the campaign would report double what shillinq booked.

The report MUST name the basis per lead and MUST total per basis, so a reader can see how much of the attributed value is booked money and how much is a forecast. Pipelinq reads shillinq's register through OpenRegister and writes nothing: the ledger is shillinq's (ADR-107).

#### Scenario: A paid invoice closes the lead
@e2e exclude covered by CampaignAttributionServiceTest::testAPaidInvoiceClosesTheLead (phpunit): a lead whose client maps to a shillinq customer with a paid invoice of 4840 gets attributed value 4840 with basis paid_invoice.

- **WHEN** the lead's client maps to a shillinq customer with a paid AR invoice of 4840 in the window
- **THEN** the lead's attributed value is 4840 and its basis is `paid_invoice`

#### Scenario: A won lead closes it when there is no invoice
@e2e exclude covered by CampaignAttributionServiceTest::testAWonLeadClosesWhenThereIsNoInvoice and testShillinqAbsentFallsBackToTheWonLead (phpunit): without a shillinq mapping or without shillinq installed a won lead is attributed its own value with basis won_lead.

- **WHEN** the client has no shillinq mapping, or shillinq is not installed, and the lead is won
- **THEN** the lead's attributed value is the lead's own value and its basis is `won_lead`

#### Scenario: One invoice counts once across two leads
@e2e exclude covered by CampaignAttributionServiceTest::testAnInvoiceCountsOnceAcrossTwoLeadsOfTheSameClient (phpunit): two leads of one client resolving to the same paid invoice count 4840 once in the campaign total.

- **WHEN** two leads of the same client both resolve to the same paid invoice
- **THEN** the campaign's attributed value counts that invoice once

### Requirement: One campaign report page

`GET /api/campaigns/{id}/report` MUST return the whole record in one response: the campaign, the window, reach and clicks per channel, submissions, leads with their closing basis, the three attribution models, the totals per basis, and the known costs. The page MUST render from that one response and MUST NOT issue a request per lead, per blast or per touchpoint before it paints.

The report MUST be reachable as a card on the Reports page and MUST NOT have a navigation entry of its own (ADR-112). Costs the app does not know MUST be reported as absent rather than as zero, because zero reads as free.

#### Scenario: The report page renders from one response
- **WHEN** a marketer opens the campaign report from the Reports page and picks the seeded campaign
- **THEN** reach, clicks, submissions, leads, attributed value and cost are shown, and no request was made per lead

#### Scenario: The model choice changes the split, not the total
@e2e exclude covered by CampaignReportServiceTest::testTheTotalIsTheSameUnderEveryModel (phpunit): first, last and linear all total 3000 and the per-touchpoint split of first differs from linear.

- **WHEN** the model is switched from first touch to linear
- **THEN** the attributed total is unchanged and the per-touchpoint split differs

#### Scenario: An unknown cost is absent, not zero
- **WHEN** the campaign records no spend for a channel
- **THEN** the cost cell reads "Not recorded" rather than "0"

### Requirement: A campaign holds events people register for

pipelinq SHALL keep a `campaignEvent` schema (an event of a campaign with its places) and an `eventRegistration`
schema (one sign-up with its status: confirmed, waiting list or cancelled). The campaign page SHALL list the
campaign's events, each opening its event page.

#### Scenario: The events of a campaign
@e2e exclude covered by tests/vitest/campaignEvents.spec.js "lists a campaign's events on its Overview tab" (vitest): CampaignDetail's Overview tab holds the campaign-events card filtered on this campaign, each row shows the event title with its date and venue, and a row opens CampaignEventDetail

- **GIVEN** the campaign Warmtenet Oost 2026 holds the event Informatieavond warmtenet Oost
- **WHEN** the marketer opens the campaign
- **THEN** its Overview tab lists the event with its date and venue, and a click opens the event page

### Requirement: The event page counts its registrations

The event page SHALL show the confirmed registrations against the places, the waiting list, the registrations from
the newsletter and the registrations that were new in pipelinq, each counted from the event's registrations. It SHALL
show the registrations in a tab, and the sign-up form, the location and the history beside the tabs.

#### Scenario: An event with a waiting list
@e2e exclude covered by tests/vitest/campaignEvents.spec.js ("counts the confirmed registrations against the places and the waiting ones apart" and "reads the places of the event under the registered count", vitest over the event page config): the Registered tile counts this event's confirmed registrations under "of @object.capacity places" and the Waiting list tile counts its waitlisted ones, each counted from the registrations and never kept on the event; counting the wrong status fails it. The library's count rendering stays a browser concern.

- **GIVEN** an event with 80 places, 64 confirmed and 9 waiting registrations
- **WHEN** the marketer opens it
- **THEN** the page reads Registered 64 of 80 places and Waiting list 9

### Requirement: A campaign names how much it holds

The campaign page's "In this campaign" card SHALL list the campaign's newsletters, social posts and leads, each
counted for that campaign and named in its line, and the page's article.

#### Scenario: Two newsletters
@e2e exclude covered by tests/vitest/campaignContentsCounts.spec.js ("is a menu of counted lines, each scoped to the campaign", "links with router paths" and "reads as the board in Dutch", vitest over the campaign page config and the Dutch catalogue): the "In this campaign" card counts the blasts of this campaign, its line reads "{count} nieuwsbrieven" in Dutch, which gives "2 nieuwsbrieven" for two, and links to the newsletters list; counting another schema or changing the Dutch plural fails it. The library's count rendering stays a browser concern.

- **GIVEN** a campaign with two newsletters
- **WHEN** a user opens the campaign in Dutch
- **THEN** the card SHALL read "2 nieuwsbrieven" as a link to the newsletters

### Requirement: The campaign page cards read as the board

On a campaign's page the details card SHALL write the status as a pill in the campaigns list tones, the start and end
dates with day, short month and year, and the budget in whole euros. The landing page SHALL be a titled card whether or
not the campaign has a landing page. The report card SHALL keep its five tiles in one row where they fit, name the
attribution model beside its picker, write its period in short dates with the year once, and frame the channel table
at 8px.

#### Scenario: A running campaign

- **GIVEN** a running campaign from 28 September to 11 October 2026 with a budget of 2500
- **WHEN** the reader opens the campaign
- **THEN** the details card SHALL show a green "Bezig" pill, "28 sep 2026", "11 okt 2026" and "€ 2.500"

#### Scenario: A campaign without a landing page

- **GIVEN** a campaign without a landing page
- **WHEN** the reader opens the campaign
- **THEN** the landing page block SHALL sit in a card titled "Landingspagina"

### Requirement: The campaign page draws its report as a card

On a campaign's page the campaign report SHALL render as a card of its own, with the tiles and the channel table inside
its padding. A tile SHALL widen to fit its figure rather than clip it.

#### Scenario: A campaign without recorded costs
@e2e exclude covered by tests/vitest/campaignReportEmbedded.spec.js 'reads the Cost tile as not recorded, in full, when the campaign records no costs' (vitest): the mounted campaign report's Kosten tile reads 'Niet vastgelegd', never an amount of zero

- **GIVEN** a campaign with no recorded costs
- **WHEN** the reader opens the campaign
- **THEN** the report card SHALL show the Kosten tile reading "Niet vastgelegd" in full
