# Spec: Contract & Renewal Tracking

**Status:** implemented (seed contracts, client Contracts tab, and the pipeline-insights block deferred — see the change tasks)
**Spec refs**: ADR-000 (data model), ADR-022 (apps consume OR abstractions), ADR-031 (x-openregister-notifications dialect), `client-management`, `lead-management`, `pipeline`, `product-service-catalog`, `my-work`, `customer-portal` (consumer)
**Standards**: SaaS metrics conventions (MRR/ARR/churn), Dutch BW 6:236/237 (stilzwijgende verlenging consumer notice rules — copy guidance only), peer practice: HubSpot renewal pipelines, Pipedrive recurring revenue, Salesforce contract/renewal opportunities

## Purpose

Track customer contracts and their renewal lifecycle in Pipelinq: register a `contract` schema linked to existing clients and catalog line items, surface a Contracts tab on the client, and drive renewal pipelines and recurring-revenue metrics (MRR/ARR/churn) without duplicating client identity.

## Requirements

### Requirement: Contract Schema Registration

The system MUST register a `contract` schema in the pipelinq register with contractNumber, clientRef (existing `client` object — client identity is never duplicated into the contract), title, lineItems referencing the existing product/service catalog, billingInterval (`monthly`, `quarterly`, `annual`, `one-off`), valuePerInterval, currency, startDate, endDate, autoRenew, noticePeriodDays, lifecycle status (`draft`, `active`, `expiring`, `renewed`, `churned`, `cancelled`), ownerId, renewalLeadRef, and predecessorContractRef. The field names `contractNumber`, `startDate`, `endDate`, `value`, and `status` MUST be readable by the customer-portal contract reader without mapping. The schema MUST additionally declare that it implements the semantic kind `https://openregister.app/ns#Contract` per the ADR-051 declaration dialect (form governed by the hydra `semantic-object-handoff` contract), so downstream apps can discover pipelinq contracts by kind rather than by app id.

**Feature tier**: MVP

#### Scenario: Schema registration

- WHEN the repair step runs
- THEN the `contract` schema MUST exist in the pipelinq register with all listed properties and status enum
- AND the schema ID mapping and settings config key MUST be registered

#### Scenario: Semantic kind declaration present

- @e2e exclude asserts a STATIC DECLARATION in a register fragment, not a runtime behaviour: `lib/Settings/register.d/96-contract-renewal.json:30` carries `"https://openregister.app/ns#Contract"` in the ADR-051 dialect form (verified). Nothing a user can do in a browser changes what that file declares, and the declaration is imported verbatim — so an e2e test would be re-reading the same JSON through a longer pipe. Enforced mechanically instead by the register import and by hydra gate-54 (`relation-dialect`), both of which run on every PR.
- WHEN the registered `contract` schema is inspected
- THEN it MUST carry the `ns#Contract` implements declaration in the ADR-051 dialect form

### Requirement: Contract Lifecycle Management

Users MUST be able to create, view, edit, and transition contracts through guarded lifecycle states: `renewed` MUST require a won renewal lead, `expiring` MUST only be set by the renewal engine, `cancelled` MUST require a reason, and terminal states (`renewed`, `churned`, `cancelled`) MUST reject further transitions. Contract numbers MUST be auto-generated (`C-{year}-{seq}`) and unique. Contracts MUST be visible in a contracts list view, a contract detail view, and a Contracts tab on the client view.

**Feature tier**: MVP

#### Scenario: Create a contract from the client view

- GIVEN a client detail view
- WHEN a user creates a contract "Support & maintenance" at €750 per month starting 2026-07-01 ending 2027-06-30 with a 60-day notice period
- THEN the contract MUST be saved with status `draft`, an auto-generated unique contractNumber, ownerId defaulting to the client's owner
- AND it MUST appear in the client's Contracts tab and the contracts list

#### Scenario: Guarded transition rejected

- GIVEN an `active` contract with no renewal lead
- WHEN a user attempts to set its status to `renewed`
- THEN the transition MUST be rejected with a validation error

#### Scenario: Terminal state is immutable

- GIVEN a `churned` contract
- WHEN any status transition is attempted
- THEN it MUST be rejected

---

### Requirement: Renewal Window Detection

A nightly background job MUST transition `active` contracts with an endDate to `expiring` when the current date reaches endDate minus the renewal window (the larger of noticePeriodDays and the admin-configured default renewal lead time, fallback 60 days). The job MUST be idempotent: re-running it MUST NOT duplicate transitions, leads, or reminders.

**Feature tier**: MVP

#### Scenario: Contract enters its renewal window
@e2e exclude covered by tests/Unit/Service/RenewalEngineServiceTest.php::testIsInRenewalWindow and ::testProcessCreatesExpiringAndOneLead (phpunit): an active contract ending 2026-09-30 with a 60 day notice is outside the window on 2026-07-15 and inside it on 2026-08-01, and processing it on 2026-08-01 answers 'expiring' and saves the contract as expiring

- GIVEN an `active` contract ending 2026-09-30 with noticePeriodDays 60 and default lead time 60
- WHEN the nightly job runs on 2026-08-01
- THEN the contract status MUST become `expiring`
@e2e exclude covered by RenewalEngineServiceTest::testProcessCreatesExpiringAndOneLead (phpunit): processing an active contract ending 2026-09-30 with a 60 day notice on 2026-08-01 answers expiring and saves the contract with status expiring. The nightly job itself is not run.

#### Scenario: Idempotent re-run
@e2e exclude covered by tests/Unit/Service/RenewalEngineServiceTest.php::testIdempotentReRun (phpunit): an expiring contract that already has a renewalLeadRef is processed as 'noop' and no second lead is saved

- GIVEN an `expiring` contract that already has a renewalLeadRef
- WHEN the nightly job runs again
- THEN no second renewal lead and no duplicate state transition MUST occur
@e2e exclude covered by RenewalEngineServiceTest::testIdempotentReRun (phpunit): an expiring contract that already has a renewalLeadRef, with its notice reminder sent, is processed as a no-op and saves no lead.

---

### Requirement: Renewal Lead Automation

On the `active → expiring` transition the system MUST create exactly one renewal lead through the existing lead-management capability — title "Renewal: {contract title}", value set to the contract's annualized value, linked to the contract's client, assigned to the contract owner, tagged `renewal` — and link it bidirectionally via renewalLeadRef. Winning the renewal lead MUST set the contract to `renewed` and draft a successor contract (startDate = predecessor endDate + 1 day, predecessorContractRef set, status `draft`). Losing the lead, or the endDate passing while `expiring`, MUST set the contract to `churned`.

**Feature tier**: MVP

#### Scenario: Renewal lead created in the existing pipeline
@e2e exclude covered by tests/Unit/Service/RenewalEngineServiceTest.php::testProcessCreatesExpiringAndOneLead (phpunit): processing the contract saves exactly one lead tagged 'renewal' for the contract's client with the annualized value 9000, and the contract is saved with its renewalLeadRef set

- GIVEN a contract entering its renewal window
- WHEN the engine processes it
- THEN one lead MUST exist in the pipeline with the `renewal` tag, the contract's client, owner, and annualized value
- AND the contract's renewalLeadRef MUST point at that lead
@e2e exclude covered by RenewalEngineServiceTest::testProcessCreatesExpiringAndOneLead (phpunit): exactly one lead is saved with the renewal tag, the contract's client and the annualized value (9000 for 750 a month), and the contract is saved with a non-empty renewalLeadRef. The lead's owner and the equality of the ref with the lead's id are not asserted.

#### Scenario: Won renewal drafts the successor
@e2e exclude covered by tests/Unit/Service/RenewalEngineServiceTest.php::testReconcileWonDraftsSuccessor and ::testReconcileWonDoesNotDraftASecondSuccessor (phpunit): a won lead on a contract ending 2027-06-30 saves it as renewed and drafts one successor with status draft, startDate 2027-07-01 and predecessorContractRef k-1

- GIVEN an `expiring` contract ending 2027-06-30 whose renewal lead is moved to won
- WHEN the engine reconciles
- THEN the contract MUST become `renewed`
- AND a successor contract MUST exist with status `draft`, startDate 2027-07-01, and predecessorContractRef pointing at the renewed contract
@e2e exclude covered by RenewalEngineServiceTest::testReconcileWonDraftsSuccessor (phpunit): reconciling an expiring contract ending 2027-06-30 with a won lead answers renewed, saves it as renewed and saves a draft successor starting 2027-07-01 with predecessorContractRef set to the renewed contract.

#### Scenario: Renewing from the action list drafts the successor once

- GIVEN an `expiring` contract whose renewal lead is won
- WHEN a colleague runs the `renew` move from OpenRegister's action list, or the engine reconciles it
- THEN the contract MUST become `renewed`
- AND exactly one successor contract MUST name it as predecessorContractRef, however many of those paths ran
@e2e exclude covered by RenewalEngineServiceTest::testReconcileWonDoesNotDraftASecondSuccessor (phpunit): the engine drafts no second successor when one already names the contract. The `renew` move through OpenRegister's action list is not run, so that path's own drafting is not asserted here.

#### Scenario: Renew and cancel keep their conditions in the lifecycle

- GIVEN a contract whose renewal lead is not won, or a cancel without a cancellationReason
- WHEN the `renew` or `cancel` move is run through OpenRegister
- THEN the move MUST be refused with the lifecycle's message, and nothing MUST be drafted

#### Scenario: Lost renewal churns the contract
@e2e exclude covered by tests/Unit/Service/RenewalEngineServiceTest.php::testReconcileLostChurns (phpunit): reconciling an expiring contract whose lead outcome is lost answers 'churned' and saves it with status churned

- GIVEN an `expiring` contract whose renewal lead is marked lost
- WHEN the engine reconciles
- THEN the contract MUST become `churned`
@e2e exclude covered by RenewalEngineServiceTest::testReconcileLostChurns (phpunit): reconciling an expiring contract whose lead outcome is lost answers churned and saves the contract as churned. churns the contract

#### Scenario: Silent expiry churns the contract
@e2e exclude covered by tests/Unit/Service/RenewalEngineServiceTest.php::testSilentExpiryChurns (phpunit): an expiring contract ending 2026-06-30 with the lead still open is processed on 2026-07-01 as 'churned-silent' and saved with status churned

- GIVEN an `expiring` contract whose endDate has passed with the renewal lead still open
- WHEN the nightly job runs
- THEN the contract MUST become `churned`
@e2e exclude covered by RenewalEngineServiceTest::testSilentExpiryChurns (phpunit): an expiring contract ending 2026-06-30 with no lead outcome, processed on 2026-07-01, answers churned-silent and is saved as churned. The nightly job itself is not run.

---

### Requirement: Renewal Reminders and Notifications

Renewal notifications MUST be declared as schema rules in the x-openregister-notifications dialect (ADR-031) on the `contract` schema — notifying the contract owner on the transition to `expiring` — with no imperative notification dispatch in app code. Additionally, when the notice deadline (endDate − noticePeriodDays) is reached for an `expiring` contract, a My Work entry MUST exist for the owner; for autoRenew contracts the entry MUST state that the contract renews automatically unless cancelled by the deadline.

**Feature tier**: MVP

#### Scenario: Owner notified when the window opens

- GIVEN a contract owned by `maria` entering its renewal window
- WHEN the transition to `expiring` is saved
- THEN `maria` MUST receive a Nextcloud notification produced by the OpenRegister notification engine from the declared schema rule

#### Scenario: Notice deadline lands in My Work
@e2e exclude covered by tests/Unit/Service/RenewalEngineServiceTest.php::testNoticeDeadlineMyWorkEntry (phpunit): an expiring autoRenew contract whose notice deadline is the run day is answered 'noticed' and saves one task for maria saying the contract renews automatically unless cancelled by the notice deadline

- GIVEN an `expiring` autoRenew contract whose notice deadline is today
- WHEN the nightly job runs
- THEN a My Work entry MUST exist for the owner stating the contract auto-renews unless cancelled by the deadline

---

### Requirement: Recurring Revenue Roll-Up

The system MUST compute recurring-revenue metrics from `active` and `expiring` contracts: MRR (monthly = value, quarterly = value/3, annual = value/12, one-off excluded), ARR (MRR × 12), per-client recurring value, and per-period renewal rate (renewed ÷ (renewed + churned) among contracts whose window closed in the period) and churned MRR. Metrics MUST be exposed to the client view and a recurring-revenue block in pipeline insights. The dashboard tile does not use this roll-up: it reads the run-rate from shillinq (see MRR KPI Card; dashboard leg removed by change recurring-revenue-runrate-widget).

**Feature tier**: MVP

#### Scenario: Interval normalization

- GIVEN active contracts of €750 monthly, €3,000 quarterly, and €12,000 annual, plus a €5,000 one-off
- WHEN MRR is computed
- THEN MRR MUST equal €2,750 (750 + 1,000 + 1,000) and ARR €33,000
- AND the one-off contract MUST NOT contribute

#### Scenario: Renewal rate per period

- GIVEN a quarter in which 4 contracts were renewed and 1 churned
- WHEN pipeline insights loads that period
- THEN the renewal rate MUST display 80% and churned MRR MUST equal the churned contract's normalized monthly value

#### Scenario: Per-client recurring value

- GIVEN a client with two active contracts of €750/month and €12,000/year
- WHEN the client's Contracts tab loads
- THEN the recurring value summary MUST show €1,750 MRR for that client

---

### Requirement: MRR KPI Card

The main dashboard MUST include a recurring-revenue KPI tile that shows the recurring **run-rate**
— the point-in-time sum of the monthly-normalized value of every active recurring sales order line
— read directly from OpenRegister as a plain `type: "stat"` aggregation, NOT a local run-rate
roll-up over pipelinq `contract` objects. The tile's `source` MUST be the standard OpenRegister
aggregation shape `{ register: "shillinq", schema: "SalesOrderLine", metric: "sum", field:
"monthValue", filter: { nature: "RECURRING" } }`, where `monthValue` is shillinq's declarative
monthly-normalized recurring amount (0 for one-off lines). The tile MUST keep
`requiresApp: "shillinq"` and show the "Install shillinq" call-to-action when shillinq is absent.
The tile MUST NOT depend on any bespoke pipelinq widget component or on
`src/services/recurringRevenue.js`, and MUST NOT call any custom recognition endpoint — the figure
is a plain cross-app OpenRegister read.

**Feature tier**: MVP

#### Scenario: Tile shows the recurring run-rate from shillinq's order lines
@e2e exclude covered by tests/vitest/recurringRevenueTile.spec.js 'sums monthValue over shillinq's recurring sales order lines' and 'formats the run-rate as currency in the reporting currency (EUR by default)' (vitest): the mrr stat tile requires shillinq and sums monthValue over SalesOrderLine with nature RECURRING in the shillinq register, formatted as currency in the configured reporting currency

- GIVEN shillinq is installed and its register (with recurring `SalesOrderLine` rows) is imported
- WHEN the commercial dashboard loads
- THEN the recurring-revenue tile MUST aggregate `SUM(monthValue)` over `SalesOrderLine` filtered
  to `nature == "RECURRING"` from the `shillinq` OpenRegister register
- AND MUST display that run-rate formatted as EUR currency

#### Scenario: shillinq absent shows the install CTA

- GIVEN shillinq is not installed
- WHEN the dashboard loads
- THEN the recurring-revenue tile MUST show the "Install shillinq" call-to-action
- AND MUST NOT display a locally-computed run-rate number

#### Scenario: No recurring order lines yet shows an empty figure

- GIVEN shillinq is installed but no recurring `SalesOrderLine` rows exist in its register
- WHEN the dashboard loads
- THEN the tile MUST display €0 (the true aggregate)
- AND MUST NOT fall back to a locally-computed `contract`-based number

#### Scenario: MRR card reflects contract changes

- GIVEN the recurring-revenue tile shows a run-rate of €2,000
- WHEN a new recurring contract of €500 per month becomes active as a recurring `SalesOrderLine` in shillinq
- THEN the tile MUST show €2,500 on next load

---

### Requirement: Contract-to-Invoicing Handoff Emit

The system MUST provide a "Send to invoicing" action on a running contract (status `active` or `expiring`) that emits it to whichever installed app implements `https://openregister.app/ns#Invoice`, via OR's `SemanticTypeResolver` and the `x-openregister-handoff` dialect with the declared field mappings. The emit path MUST be kind-addressed, with no hard-coded app id. When no implementer is installed, the action MUST be hidden and the endpoint MUST refuse cleanly. A handoff failure MUST NOT change the contract. A successful handoff MUST record the invoice reference, when the contract was sent (`invoicedAt`) and who sent it (`invoicedBy`).

#### Scenario: Active contract handed to the invoice implementer
- GIVEN an active or expiring contract and an installed invoice implementer
- WHEN the owner triggers "Send to invoicing"
- THEN the invoice is created through OR's handoff engine
- AND the contract records the invoice reference, invoicedAt and invoicedBy

#### Scenario: A draft contract is not sent
@e2e exclude covered by SemanticHandoverCoverageTest::testADraftContractIsNotSent (phpunit): a draft contract answers 409 invalid-status, handoff() is never called and nothing is saved; dropping the status check fails it.
- GIVEN a draft contract
- WHEN "Send to invoicing" is called
- THEN it is refused with invalid-status and nothing is handed off
@e2e exclude covered by SemanticHandoffControllerTest::testSendContractInvalidStatus (phpunit): a draft contract answers 409 invalid-status and handoff() is never called (mutation-checked on the status guard)

#### Scenario: Hidden without an invoice implementer
- GIVEN no installed app implements `ns#Invoice`
- WHEN the user views an `active` contract
- THEN the "Send to invoicing" action MUST NOT be rendered
- AND a direct endpoint call MUST be refused with a not-available error

#### Scenario: Failed handoff leaves the contract untouched
@e2e exclude covered by SemanticHandoverCoverageTest::testInvoiceHandoffFailureIsBadGatewayAndSavesNothing (phpunit): when the invoice implementer's handoff fails, invoice() answers 502 handoff-failed with the reason and saves nothing on the contract.
- GIVEN an implementer whose target creation fails
- WHEN the handoff is triggered
- THEN the contract MUST remain unchanged and the failure MUST be reported to the user

### Requirement: A contract page reads its figures

The app SHALL answer a contract's figures to a user who may access the contract: the monthly and annual value, the notice date and the days to the end date, and for the current year the amount sent to invoicing, the number of sends and the number of billing periods that start within the year and the contract's term. Every send to invoicing SHALL be added to the contract's invoice history.

#### Scenario: PqContract CON-2026-0031
@e2e exclude covered by ContractFiguresServiceTest::testContractFigures (phpunit) and tests/vitest/contractBilling.spec.js 'reads the three tiles from the contract's figures, as the board captions them' (vitest): an annual EUR 42,000 contract 1 Jan-31 Dec 2026 with 60 days' notice, invoiced 2 Jan, read on 7 Oct 2026 gives monthlyValue 3500, annualValue 42000, noticeDate 2026-11-01, daysToEnd 85, invoicedThisYear 42000 and 1 of 1 invoices, and the tiles caption exactly those fields

- **GIVEN** an annual contract of € 42.000 from 1 January to 31 December 2026, 60 days' notice, sent to invoicing on 2 January 2026
- **WHEN** the page is read on 7 October 2026
- **THEN** the tiles read € 3.500 per month from € 42.000 a year, 85 days with notice date 1 November, and € 42.000 invoiced this year, 1 of 1 invoices sent

### Requirement: The contract page shows its billing as drawn

The contract's Overview SHALL show the billing fields (period, value per period, value, currency), the invoice reference with a copy button and the line "On {date} sent to invoicing by {user}", and the line items as a table of product, description, quantity and unit value.

#### Scenario: a contract that went to invoicing
@e2e exclude covered by tests/vitest/contractBilling.spec.js 'shows the invoice reference with a copy button, and when and by whom it went' and 'reads the invoicing line in Dutch, as the spec quotes it' (vitest): the Facturering card shows invoiceReference with copy: true and the line 'Op {invoicedAt:date-long} naar facturering gestuurd door {invoicedBy:user}'
- GIVEN CON-2026-0031 with invoice reference INV-2026-0187, sent on 2 January 2026 by Pieter Jansen
- WHEN its page opens
- THEN Facturering shows INV-2026-0187 with a copy button and "Op 2 januari 2026 naar facturering gestuurd door Pieter Jansen"

### Requirement: A won lead can be turned into a numbered contract

The system SHALL let a user create a contract from a won lead, carrying over the lead's client and value and giving the contract a contract number of its own.

#### Scenario: Creating a contract from a won deal
@e2e exclude covered by ContractControllerTest::testCreateFromAWonLeadFillsTheTermAndNamesTheLead (phpunit): creating from a won lead saves a draft with the lead's clientRef and value, a contract number that is not the existing one, and sourceLeadRef naming the lead

- GIVEN a lead in a won stage
- WHEN a user chooses Create contract on it
- THEN a draft contract exists with the lead's client and value
- AND it has a new unique contract number and refers to the lead

### Requirement: Marking a contract renewed drafts next term's contract

When a user moves a contract to `renewed`, the system SHALL draft the successor contract in the same step. The draft SHALL have the same client, lines, interval and value, start the day after the current contract ends, and point back to it.

#### Scenario: Renewing a yearly contract
@e2e exclude covered by ContractServiceTest::testRenewingAYearlyContractCopiesItsTerms and ContractSuccessorDrafterTest::testTheSuccessorIsSavedOrTheRefusalThrown (phpunit): the successor of C-2026-004 (Acme, ends 2026-12-31) is a draft for Acme from 2027-01-01 with the same lineItems, billingInterval and value and predecessorContractRef C-2026-004, and the drafter saves it
- GIVEN contract C-2026-004 for client Acme ends on 31 December 2026
- WHEN the account manager moves it to Renewed
- THEN a draft contract for Acme exists that starts on 1 January 2027
- AND it has the same lines, interval and value as C-2026-004
- AND it names C-2026-004 as its predecessor
