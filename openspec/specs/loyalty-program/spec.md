# loyalty-program Specification

## Purpose

A loyalty programme with points earned on transactions, tiers, redemptions, points expiry with notice, gift cards with partial redemption and a programme dashboard. Synced from the archived change `2026-06-14-loyalty-program`.

## Requirements

### Requirement: Programme Activation (REQ-LOY-001)

A loyalty programme MUST validate its configuration before activation. Status transitions from
concept to actief MUST trigger validation of rules and redemption options for consistency.

**Feature tier**: MVP
**Files**: `pipelinq/app/Service/LoyaltyProgrammeService.php`

#### Scenario: Valid programme activates (REQ-LOY-001-01)

- GIVEN a programme "Premium Rewards" with status "concept"
- AND at least one PointsRule (purchase, 1 point per EUR)
- AND at least one RedemptionOption (€5 discount for 250 points)
- AND all dates are consistent (startdatum < einddatum or einddatum is null)
- WHEN an administrator activates the programme
- THEN the system MUST validate rules (no conflicts, no circular definitions)
- AND MUST validate redemption options (costs are positive, values are realistic)
- AND MUST set status to "actief"
- AND MUST write an audit record with activation timestamp and user ID

#### Scenario: Programme with missing rules rejects activation (REQ-LOY-001-02)
@e2e exclude covered by LoyaltyProgrammeActivationRefusalTest::testAProgrammeWithoutRulesIsRefusedAndStaysDraft (phpunit): activation without points rules throws 'Cannot activate: no points rules configured' and saves nothing

- GIVEN a programme with status "concept"
- AND no PointsRule defined
- WHEN an administrator attempts activation
- THEN the system MUST reject with error "Cannot activate: no points rules configured"
- AND status MUST remain "concept"

#### Scenario: Programme with invalid date range rejects activation (REQ-LOY-001-03)
@e2e exclude covered by LoyaltyProgrammeActivationRefusalTest::testAnEndDateBeforeTheStartDateIsRefused (phpunit): an end date before the start date throws 'Cannot activate: einddatum must be after startdatum' and saves nothing

- GIVEN a programme with startdatum "2026-06-01" and einddatum "2026-01-01"
- WHEN activation is attempted
- THEN the system MUST reject with error "Cannot activate: einddatum must be after startdatum"

### Requirement: Points Credit on Transaction (REQ-LOY-002)

Points MUST be awarded atomically when a POS transaction completes for a registered customer
with an active loyalty account. All matching rules MUST be evaluated in priority order; the
highest-priority match wins (non-cumulative). Credits MUST be immutable ledger entries.

**Feature tier**: MVP
**Files**: `pipelinq/app/Service/PointsLedgerService.php`, `openconnector/pos-transaction-core` trigger

#### Scenario: Standard purchase awards points (REQ-LOY-002-01)
@e2e exclude covered by LoyaltyEngineCreditGoldenTest::testGolden, PointsLedgerServiceTest::testACredit and PointsRuleEngineTest::testCalculatePointsPercentageFormula (phpunit): a POS purchase is credited to the ledger and a loyalty.points.credited event is dispatched; the credit entry raises balance and lifetime points under the account lock; 45.50 EUR gives 45 points

- GIVEN a customer "Anna Jansen" with an active account in programme "Premium Rewards"
- AND the programme has rule "purchase" with formula 1 point per EUR
- AND the customer makes a purchase of EUR 45.50 at POS
- WHEN the transaction completes
- THEN a PointsLedgerEntry MUST be created with type "credit", aantal 45 (rounded), balansNa updated
- AND currentBalance and lifetimePoints on KlantLoyaltyAccount MUST increase atomically
- AND a CloudEvent MUST be emitted for downstream listeners (notifications, reporting)

#### Scenario: Multiple matching rules — highest priority wins (REQ-LOY-002-02)
@e2e exclude covered by LoyaltyEngineRuleSelectionTest::testOnlyTheHighestPriorityMatchingRuleIsCredited (phpunit): on a Tuesday a EUR 50 purchase is credited once, 100 points under the priority-2 rule's id

- GIVEN a programme with two rules:
  - Rule 1: "purchase", priority 1, 1 point per EUR
  - Rule 2: "tuesday bonus", priority 2, 2 points per EUR, condition dayOfWeek="tuesday"
- AND today is Tuesday
- AND customer makes EUR 50 purchase
- THEN only Rule 2 (highest priority) MUST apply → 100 points awarded (not 50+100)
- AND ledger entry regelId MUST reference Rule 2

#### Scenario: Conditional rule filters by category (REQ-LOY-002-03)
@e2e exclude covered by LoyaltyEngineRuleSelectionTest::testAnExcludedCategoryAwardsNoPoints (phpunit): a gift-card purchase under an excludeCategory rule writes no ledger credit

- GIVEN a rule "Purchase exclusion" with trigger "purchase" and conditie `{ "excludeCategory": ["gift-card"] }`
- AND customer buys EUR 30 gift card
- WHEN transaction completes
- THEN points MUST NOT be awarded (rule condition filters out gift cards)

#### Scenario: Max per customer per period enforced (REQ-LOY-002-04)
@e2e exclude covered by LoyaltyEngineCreditGoldenTest::testGolden (phpunit): the case 'period max reached' writes no credit, logs the max-per-period skip and answers reason 'max reached for this customer this period'

- GIVEN a rule "Double points Tuesday" with maxPerKlantPerPeriode 100
- AND the customer has already earned 100 points on Tuesday this week
- AND customer makes another EUR 50 purchase on Tuesday
- WHEN transaction completes
- THEN no additional points MUST be awarded (max reached)
- AND a log entry MUST record "max reached for this customer this period"

#### Scenario: Disabled account blocks points (REQ-LOY-002-05)
@e2e exclude covered by LoyaltyEngineCreditGoldenTest::testGolden (phpunit), case 'account inactive': for an account with status frozen the purchase credits nothing (no ledger write in the trace), answers status blocked with reason 'account frozen' and logs 'Pipelinq: account disabled, points credit skipped' with the account and customer id.

- GIVEN a customer's loyalty account whose status is not `active` (blocked, frozen)
- AND a purchase transaction completes
- THEN NO PointsLedgerEntry MUST be created
- AND transaction MUST succeed (POS flow unaffected): the engine answers `blocked` with reason "account <status>" instead of failing
- AND the skipped credit MUST be logged ("Pipelinq: account disabled, points credit skipped", with the account and customer id)

### Requirement: Tier Reclassification (REQ-LOY-003)

When a customer's lifetimePoints or rolling-window spend crosses a tier threshold, the system
MUST reclassify them automatically. Tier changes MUST emit events for notifications, reporting,
and downstream integrations.

**Feature tier**: MVP
**Files**: `pipelinq/app/Service/TierService.php`

#### Scenario: Immediate upgrade on threshold (REQ-LOY-003-01)
@e2e exclude covered by TierUpdateCharacterisationTest::testScenario (phpunit): the cases 'first tier' and 'upgrade quarter policy' set the new tier with achieved-on now and the policy's valid-to, and dispatch loyalty.tier.changed

- GIVEN a customer "Mario" with lifetimePoints 450 in tier "Zilver" (threshold 0)
- AND a tier "Goud" with threshold 500 lifetimePoints, upgradeBeleid "immediate"
- WHEN customer earns 60 points, reaching lifetimePoints 510
- THEN currentTierId on KlantLoyaltyAccount MUST update to "Goud" immediately
- AND tierBehaaldOp MUST be set to current timestamp
- AND tierGeldigTot MUST be calculated per tier policy
- AND a tier-changed event MUST be emitted (for email/notification triggers)

#### Scenario: End-of-period downgrade (REQ-LOY-003-02)

- GIVEN a customer "Lisa" in tier "Goud" with policy downgradeBeleid "end_of_year"
- AND lifetimePoints drops to 400 (below "Goud" threshold 500) due to expiry deduction
- AND we are in May (not end of year)
- WHEN points expiry batch runs
- THEN currentTierId MUST remain "Goud" until end of year
- AND a scheduled task MUST be queued to demote her on 2026-12-31

#### Scenario: Tier benefits applied correctly (REQ-LOY-003-03)
@e2e exclude covered by LoyaltyEngineRuleSelectionTest::testTheCurrentTiersMultiplierIsApplied (phpunit): with currentTierId gold (pointsMultiplier 1.25) a EUR 100 purchase credits 125 points, and with silver 110

- GIVEN a customer in tier "Goud" with benefits `{ "pointsMultiplier": 1.25 }`
- AND a purchase rule with formula "1 point per EUR"
- AND customer makes EUR 100 purchase
- WHEN points calculation happens
- THEN 125 points MUST be awarded (100 * 1.25)
- AND the multiplier MUST be applied dynamically based on currentTierId at transaction time

#### Scenario: Tier change notification sent (REQ-LOY-003-04)

- GIVEN a customer upgrades from "Zilver" to "Goud"
- WHEN tier-changed event is emitted
- THEN a notification MUST be queued (e.g., email via openconnector)
- AND notification content MUST reference tier name and benefits (exclusive offers, points multiplier)

### Requirement: Redemption with Points Debit (REQ-LOY-004)

A customer MUST be able to redeem points for rewards. The system MUST reserve points
atomically, generate a unique redemption code, and track redemption status through to
completion (used, expired, cancelled).

**Feature tier**: MVP
**Files**: `pipelinq/app/Service/RedemptionService.php`

#### Scenario: Valid redemption reserves points (REQ-LOY-004-01)
@e2e exclude covered by RedemptionServiceCoverageTest::testInitiateSavesReservedRedemptionAndDebits and PointsLedgerServiceTest::testADebit (phpunit): a redemption is saved as reserved with an RDM- code and the option's cost is debited; the debit writes a debit entry and lowers the balance

- GIVEN a customer "Anna" with currentBalance 300 points
- AND a RedemptionOption "€5 Discount" costing 250 points
- WHEN Anna initiates redemption for the option
- THEN a Redemption object MUST be created with status "gereserveerd"
- AND currentBalance MUST decrease to 50 points atomically
- AND a PointsLedgerEntry of type "debit", aantal 250 MUST be recorded
- AND a unique beloningCode MUST be generated and returned to the POS/app

#### Scenario: Insufficient balance rejects redemption (REQ-LOY-004-02)
@e2e exclude covered by RedemptionServiceCoverageTest::testInitiateRefusesInsufficientBalance (phpunit): a balance below the cost throws 'Insufficient balance.' with no redemption saved and no debit

- GIVEN a customer with currentBalance 100 points
- AND a redemption option costing 250 points
- WHEN customer attempts redemption
- THEN the system MUST reject with error "Insufficient balance"
- AND status MUST remain as-is (no debit, no code generation)
- AND currentBalance MUST not change

#### Scenario: Redemption code marks as used on POS transaction (REQ-LOY-004-03)
@e2e exclude covered by tests/Unit/Controller/LoyaltyControllerTest.php::testUseRedemptionCodeMarksTheCodeUsed (phpunit)

- GIVEN a redemption "€5 Discount" with code "RDM-ABC123" and status "gereserveerd"
- WHEN the code is scanned at POS and the transaction completes
- THEN the Redemption MUST be marked with status "gebruikt"
- AND used timestamp MUST be recorded
- AND the discount MUST be applied to the transaction

#### Scenario: Per-customer limit enforced (REQ-LOY-004-04)
@e2e exclude covered by RedemptionServiceCoverageTest::testInitiateRefusesWhenPerCustomerLimitReached (phpunit): a reached per-customer limit throws 'Redemption limit reached for this option.'

- GIVEN a RedemptionOption with perKlantLimiet 1
- AND a customer has already redeemed it once (status "gebruikt")
- WHEN the customer attempts another redemption
- THEN the system MUST reject with error "Redemption limit reached for this option"

#### Scenario: Expired redemption not usable (REQ-LOY-004-05)
@e2e exclude covered by RedemptionServiceCoverageTest::testValidateCodeExpiredMarksLapsed (phpunit): an expired reserved code answers 'Redemption code expired' and is saved with status lapsed

- GIVEN a Redemption with status "gereserveerd" and geldigTot "2026-05-15"
- AND today is 2026-05-20
- WHEN the customer attempts to use the code at POS
- THEN the system MUST reject with error "Redemption code expired"
- AND status MUST change to "vervallen"

### Requirement: Points Expiry with Advance Notice (REQ-LOY-005)

Points MUST expire according to the programme's expiry policy (e.g., 12 months of inactivity).
Customers MUST receive advance notification (30 days) before expiry. Expiry MUST be recorded
as immutable ledger entries, never deletion.

**Feature tier**: MVP
**Files**: `pipelinq/app/Job/PointsExpiryBatchJob.php`, `NotificationService`

#### Scenario: Expiry batch processes eligible accounts (REQ-LOY-005-01)
@e2e exclude covered by PointsExpiryBatchGoldenTest::testEveryProgrammeAndAccountShape and PointsLedgerServiceTest::testExpiryAdjustmentAndRefund (phpunit): an account inactive past the policy has its whole balance expired; the expiry entry is type expiry and references the expiry policy

- GIVEN a programme with expiry policy "12 months inactivity"
- AND an account with lastActivityDate "2024-05-01" (13 months ago)
- AND 500 points in currentBalance
- WHEN the daily expiry batch runs
- THEN a PointsLedgerEntry MUST be created with type "expiry", aantal 500
- AND currentBalance MUST decrease to 0
- AND ledger entry MUST reference the expiry policy (no specific regel)

#### Scenario: 30-day advance notice sent (REQ-LOY-005-02)

- GIVEN an account with points expiring in exactly 30 days
- WHEN the daily batch runs and detects imminent expiry
- THEN a notification MUST be sent to the customer (email, SMS if configured)
- AND notification MUST state "Your X points will expire on YYYY-MM-DD. Use them now!"

#### Scenario: Recent activity extends expiry (REQ-LOY-005-03)
@e2e exclude covered by PointsExpiryBatchGoldenTest::testEveryProgrammeAndAccountShape and PointsLedgerGoldenTest::testCreditStampsLastActivityWithTheEntryTimestamp (phpunit): a recently active account is not expired, and a credit stamps lastActivityDate

- GIVEN an account with expiry "12 months inactivity"
- AND lastActivityDate 12 months ago
- BUT customer makes a purchase today
- WHEN the batch runs
- THEN the expiry window MUST reset
- AND no points MUST be deducted
- AND lastActivityDate MUST be updated to today

#### Scenario: Partial expiry if account has mixed activity (REQ-LOY-005-04)

- GIVEN an account with two separate groups of points:
  - Group A: 200 points from June 2024 (eligible for expiry)
  - Group B: 300 points from June 2025 (not yet eligible)
- WHEN the batch runs
- THEN only Group A (200 points) MUST be marked for expiry
- AND Group B MUST remain in currentBalance
- (Note: Implementation may use ledger timestamps for this determination)

### Requirement: Gift Card Issuance (REQ-LOY-006)

Gift cards MUST be created with a unique serial number and hashed PIN. The card MUST remain
in "issued" status until the issuing POS transaction completes (to prevent fraudulent refund
issuance). PCI-DSS compliance MUST be ensured (no clear card numbers stored, only hashed PIN).

**Feature tier**: MVP
**Files**: `pipelinq/app/Service/GiftCardService.php`

#### Scenario: Gift card issued with unique serial (REQ-LOY-006-01)
@e2e exclude covered by GiftCardServiceCoverageTest::testIssueSavesCardAndLogsIssueTransaction, testIssueAppliesDefaults and testIssueRetriesOnSerialCollision (phpunit): an issued card gets a GC- serial, a hashed PIN, equal initial and current balance, status issued and a one-year expiry; a taken serial is not reused

- GIVEN an administrator issues a gift card for EUR 50 from programme "Premium Rewards"
- WHEN the gift card is created
- THEN a GiftCard object MUST be created with:
  - Unique serial number (e.g., "GC-00000001")
  - Hashed PIN (using bcrypt or similar, never plain text)
  - initialeBalans 50.00
  - currentBalans 50.00
  - status "issued"
  - vervaltOp calculated as 1 year from issuance
- AND the serial MUST NOT be reused

#### Scenario: Gift card status only changes on transaction completion (REQ-LOY-006-02)

- GIVEN a gift card with status "issued" and a POS transaction in progress
- WHEN the customer declines or cancels the transaction
- THEN the gift card MUST remain with status "issued"
- AND NO GiftCardTransaction MUST be created

#### Scenario: Gift card activation on successful transaction (REQ-LOY-006-03)
@e2e exclude partly covered by GiftCardServiceRedeemGoldenTest::testActivationOutcomes (phpunit): activating an issued card saves it as active, an already active card is returned untouched with nothing saved, and a blocked card is refused; the "issue" transaction the scenario lists is not written on activation: GiftCardService::activateGiftCard writes no ledger entry (its comment says the initial issue entry already records the balance) and only logs the POS transaction id, so that line of the scenario disagrees with the code and no test can pass it until the spec or the code changes

- GIVEN a gift card with status "issued"
- AND a POS transaction completes successfully with the gift card payment
- WHEN the transaction is finalized
- THEN the gift card MUST transition to status "active"
- AND a GiftCardTransaction of type "issue" MUST be recorded with:
  - bedrag: 50.00
  - balansNa: 50.00
  - posTransactionId: linked to the POS transaction

#### Scenario: PIN hashing prevents plaintext storage (REQ-LOY-006-04)
@e2e exclude covered by GiftCardLedgerEntryTest::testThePinIsStoredAsABcryptHashOnly and GiftCardServiceRedeemGoldenTest::testWrongPinIsRefused (phpunit): the stored PIN is a $2y$10$ bcrypt hash with no plaintext in the card, and redemption verifies the PIN against it

- GIVEN a gift card with PIN "1234"
- WHEN the card is stored
- THEN the PIN field MUST contain a bcrypt hash (e.g., "$2y$10$...")
- AND NO plaintext "1234" MUST appear in the database
- AND verification MUST use bcrypt::check() at redemption time

### Requirement: Partial Gift Card Redemption (REQ-LOY-007)

Gift cards MUST support partial redemption. If a transaction amount is less than card balance,
the remainder MUST be kept. If greater, the full balance is used and a separate payment method
covers the difference. Balance tracking MUST be immutable (ledger entries only).

**Feature tier**: MVP
**Files**: `pipelinq/app/Service/GiftCardService.php`

#### Scenario: Full balance consumption (REQ-LOY-007-01)
@e2e exclude covered by GiftCardServiceRedeemGoldenTest::testExactRedemptionDepletes (phpunit): a EUR 50 card redeemed for EUR 50 applies 50, answers balanceAfter 0 and status depleted, saves the card at balance 0 and logs a transaction of type redeem; the test does not assert the transaction's own amount and balanceAfter fields

- GIVEN a gift card with currentBalans EUR 50
- AND a POS transaction of EUR 50
- WHEN the gift card is applied
- THEN the full EUR 50 MUST be consumed
- AND currentBalans MUST become 0
- AND a GiftCardTransaction of type "redeem" MUST be recorded with bedrag 50, balansNa 0
- AND status MUST change to "depleted"


#### Scenario: Partial balance consumption with remainder (REQ-LOY-007-02)
@e2e exclude covered by GiftCardServiceRedeemGoldenTest::testPartialRedemption (phpunit): a EUR 50 card redeemed for EUR 20 (the test's amounts, not the 30 and 20 above) applies 20, leaves balance 30 and status active, and logs a partial_redeem transaction with amount 20 and balanceAfter 30; the same rule holds for the amounts named here

- GIVEN a gift card with currentBalans EUR 50
- AND a POS transaction of EUR 30
- WHEN the gift card is applied
- THEN EUR 30 MUST be consumed
- AND currentBalans MUST become EUR 20
- AND a GiftCardTransaction of type "partial_redeem" MUST be recorded with bedrag 30, balansNa 20
- AND status MUST remain "active"


#### Scenario: Full balance not enough — split payment (REQ-LOY-007-03)
@e2e exclude covered by GiftCardServiceRedeemGoldenTest::testSplitPaymentLeavesTheRestOutstanding (phpunit): a EUR 20 card redeemed for EUR 50 applies 20, saves the card at balance 0 with status depleted, records a partial_redeem transaction and answers changeAmount 30 for the POS to collect otherwise

- GIVEN a gift card with currentBalans EUR 20
- AND a POS transaction of EUR 50
- WHEN the gift card is applied
- THEN the full EUR 20 MUST be consumed (towards the EUR 50 total)
- AND currentBalans MUST become 0
- AND the POS system MUST show EUR 30 outstanding to be paid by alternative method (card, cash, points)
- AND a GiftCardTransaction of type "partial_redeem" MUST be recorded
- AND status MUST change to "depleted"

#### Scenario: Refund creates new gift card entry (REQ-LOY-007-04)
@e2e exclude covered by GiftCardServiceCoverageTest::testRefundCreditsBalanceAndLogs and GiftCardServiceCoverageTest::testRefundReactivatesDepletedCard (phpunit): a refund raises the balance and records a refund transaction with its amount; a depleted card becomes active

- GIVEN a transaction that was paid partly with a gift card (bedrag EUR 30 consumed)
- WHEN the transaction is refunded
- THEN a GiftCardTransaction of type "refund" MUST be recorded with bedrag 30
- AND currentBalans MUST increase by 30
- AND status MAY change back to "active" if was "depleted"

### Requirement: Programme Reporting Dashboard (REQ-LOY-008)

The reporting dashboard MUST display key programme economics and customer value metrics.
Data MUST be aggregated from ledger entries and redemptions; no denormalization except for
query performance caching (which is refreshed daily).

**Feature tier**: MVP (core metrics), V1.5 (advanced cohort analysis)
**Files**: `pipelinq/app/Service/LoyaltyReportingService.php`, `launchpad` dashboard widget

#### Scenario: Core KPIs displayed (REQ-LOY-008-01)

- GIVEN a programme with 30+ days of transaction history
- WHEN an administrator opens the reporting dashboard for that programme
- THEN the dashboard MUST display stat tiles for:
  - **Active Accounts**: count of accounts with status "actief"
  - **Points Issued (Period)**: sum of credit ledger entries for the selected period
  - **Points Redeemed (Period)**: sum of debit ledger entries for the selected period
  - **Points Expired (Period)**: sum of expiry ledger entries
  - **Breakage %**: expired points / issued points * 100
  - **Redemption Rate %**: redeemed points / issued points * 100
  - **Programme Cost %**: (estimated cost of redemptions as % of associated sales)
  - **Tier Distribution**: count of active accounts per tier
  - **CLV Comparison**: avg customer value (lifetime spend) with vs. without loyalty account

#### Scenario: Period filtering works (REQ-LOY-008-02)

- GIVEN the dashboard with a default period (last 90 days)
- WHEN an administrator selects "Last 365 days"
- THEN all metrics MUST recalculate for the 365-day window
- AND data MUST be pulled from ledger entries within the date range
- AND charts MUST update without page reload

#### Scenario: Programme cost estimation (REQ-LOY-008-03)

@e2e exclude covered by LoyaltyReportingServiceTest::testAFiveEuroOptionRedeemedHundredTimesAgainstFiveThousandOfSalesCostsTenPercent (phpunit): 100 redemptions of a 5 EUR option against 5,000 of sales give programmeCostPercent 10.0; testProgrammeCostIsCostOverAssociatedSales covers a sale shared by two redemptions counting once.

- GIVEN a programme with:
  - Redemption option "€5 Discount" (cost 5 EUR to business)
  - 100 redemptions in the period
  - Associated sales value EUR 5000
- WHEN cost % is calculated
- THEN cost % MUST be (100 * 5 / 5000) * 100 = 10%, that is the programme cost of EUR 500 over the EUR 5000 of associated sales
- AND a tooltip MUST explain the calculation
- AND the metric MUST be configurable per redemption option (cost basis)

#### Scenario: Tier distribution shows benefits (REQ-LOY-008-04)

- GIVEN a programme with tiers "Zilver" (0 points), "Goud" (500 points), "Platina" (2000 points)
- AND 1000 "Zilver", 200 "Goud", 50 "Platina" active accounts
- WHEN the tier distribution widget renders
- THEN one bar per tier, in tier order, MUST show the tier name and its number of accounts:
  - 1000 in "Zilver"
  - 200 in "Goud"
  - 50 in "Platina"
- AND each bar's length MUST be relative to the largest tier (Zilver full, Goud 20%, Platina 5%)
- AND a table under the bars MUST list the number of accounts per tier

### Requirement: IFRS 15 / RJ 270 Compliance (REQ-LOY-009)

Outstanding loyalty points MUST be tracked as a liability on the balance sheet. The system
MUST provide a liability report quantifying outstanding points-in-circulation that have not
yet been redeemed or expired.

**Feature tier**: MVP (reporting only, no automated GL posting)
**Files**: `financeq` integration / `pipelinq/app/Service/LoyaltyLiabilityService.php`

#### Scenario: Liability snapshot calculated (REQ-LOY-009-01)

- GIVEN a programme with:
  - Total points issued (lifetime): 100,000 points
  - Total points redeemed: 40,000 points
  - Total points expired: 5,000 points
  - Current outstanding balance (sum across all accounts): 55,000 points
- WHEN a liability report is generated
- THEN it MUST show:
  - Outstanding Points: 55,000
  - Estimated Liability (assuming EUR 0.01 per point): EUR 550
  - Calculation Method: (sum of all account currentBalance) * average point value
- AND the report MUST be exportable as CSV/PDF for accounting

#### Scenario: Point valuation configurable (REQ-LOY-009-02)
@e2e exclude covered by LoyaltyReportingControllerTest::testLiabilityReturnsTheSeededOutstandingPointsAndValue (phpunit): with programme pointValue 0.02 the liability of 350 outstanding points is EUR 7.00

- GIVEN a programme manager who wants to track liability at a custom point value
- WHEN the programme settings are edited
- AND point value is set to EUR 0.02 (instead of 0.01)
- THEN the liability MUST recalculate:
  - Outstanding Points: 55,000 (unchanged)
  - Estimated Liability: 55,000 * 0.02 = EUR 1,100

### Requirement: AVG/GDPR Compliance (REQ-LOY-010)

Loyalty accounts MUST require explicit customer opt-in. Customer loyalty data MUST be
linkable to klantbeeld-360 and subject to GDPR data subject access and deletion rights.

**Feature tier**: MVP
**Files**: `pipelinq/app/Service/GdprService.php`, customer opt-in form

#### Scenario: Account creation requires opt-in (REQ-LOY-010-01)

- GIVEN a customer enrolling in a loyalty programme
- WHEN they are presented with the account creation form
- THEN a mandatory checkbox MUST be displayed:
  "I agree to store my loyalty data and contact me with offers"
- AND account creation MUST fail if unchecked
- AND opt-in acceptance timestamp and terms version MUST be recorded

#### Scenario: Data subject access request returns loyalty data (REQ-LOY-010-02)

- GIVEN a customer requesting a data subject access export
- WHEN the request is processed
- THEN the export MUST include:
  - All KlantLoyaltyAccount records linked to their klantId
  - Full PointsLedgerEntry history
  - All Redemption records
  - All GiftCard records (if issued to them)
  - Opt-in records and terms accepted

#### Scenario: Account deletion cascades correctly (REQ-LOY-010-03)

- GIVEN a customer requesting deletion of their loyalty account
- WHEN the deletion request is approved
- THEN the system MUST:
  - Anonymize klantId on all PointsLedgerEntry records (set to null)
  - Anonymize accountId on KlantLoyaltyAccount (mark deleted, retain for audit)
  - Set GiftCard status to "blocked" if owned by customer
  - Retain ledger for audit trail (immutable)
  - NOT delete any records (soft-delete / anonymization only)

### Requirement: A retried movement is written once (REQ-LOY-011)

Every ledger movement MAY carry an operation id. The caller picks it, and it MUST be the same on every retry of that movement. `creditPoints`, `debitPoints`, `refundPoints`, `adjustPoints` and `expirePoints` MUST accept it. The ledger entry MUST store it as `operationId`.

Before it writes, the service MUST look for an entry of the same account with the same operation id. When one exists, the service MUST return that entry and write nothing. The balance, the lifetime total and the tier MUST stay as they are. A debit repeat MUST NOT check the balance again, so a retry after the points were spent still answers with the first entry.

When the stored entry has another type or another amount, the call MUST fail and write nothing. A call without an operation id MUST append a new entry, as before.

Two calls with the same operation id that run at the same moment can both write. This is a known limit, shared with two concurrent debits on one account, and it is out of scope.

**Feature tier**: MVP
**Files**: `pipelinq/lib/Service/PointsLedgerService.php`

#### Scenario: A retried POS credit is credited once (REQ-LOY-011-01)
@e2e exclude covered by PointsLedgerOperationIdTest::testARetriedCreditIsCreditedOnce (phpunit): the retry returns the first entry, one entry exists and the balance stays 145

- GIVEN a customer "Anna" with currentBalance 100 points
- AND a credit of 45 points with operation id "pos:TX-1001" was written
- WHEN the POS sends the same credit again with operation id "pos:TX-1001"
- THEN the service MUST return the first ledger entry
- AND no second entry MUST be written
- AND currentBalance MUST stay 145

#### Scenario: A retried debit after the points were spent returns the first entry (REQ-LOY-011-02)
@e2e exclude covered by PointsLedgerOperationIdTest::testARetriedDebitAfterSpendingReturnsTheFirstEntry (phpunit): the retried debit at balance 0 returns the first entry without an Insufficient balance refusal

- GIVEN a debit of 250 points with operation id "redemption:R-77" was written
- AND Anna spent her remaining points after that
- WHEN the redemption sends the same debit again with operation id "redemption:R-77"
- THEN the service MUST return the first ledger entry
- AND it MUST NOT answer "Insufficient balance"

#### Scenario: A reused operation id with another amount is refused (REQ-LOY-011-03)
@e2e exclude covered by PointsLedgerOperationIdTest::testAReusedIdWithAnotherAmountIsRefused (phpunit): a 60-point credit under the id of a 45-point credit throws and writes no second entry

- GIVEN a credit of 45 points with operation id "pos:TX-1001" was written
- WHEN a credit of 60 points arrives with operation id "pos:TX-1001"
- THEN the call MUST fail
- AND no entry MUST be written

#### Scenario: The same operation id on another account is a new movement (REQ-LOY-011-04)
@e2e exclude covered by PointsLedgerOperationIdTest::testTheSameIdOnAnotherAccountIsANewMovement (phpunit): the same id on Bram writes a second entry for Bram

- GIVEN a credit with operation id "pos:TX-1001" was written for Anna
- WHEN a credit with operation id "pos:TX-1001" arrives for Bram
- THEN a new entry MUST be written for Bram

#### Scenario: A movement without an operation id is always written (REQ-LOY-011-05)
@e2e exclude covered by PointsLedgerOperationIdTest::testAMovementWithoutAnIdIsAlwaysWritten (phpunit): two credits without an id write two entries

- GIVEN a credit of 45 points without an operation id was written
- WHEN the same credit arrives again without an operation id
- THEN a second entry MUST be written
