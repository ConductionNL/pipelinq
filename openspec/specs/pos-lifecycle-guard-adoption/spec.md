---
status: done
---

# POS Lifecycle Guard Adoption

**Status**: done
**Capability**: pos-lifecycle-guard-adoption
**Schema.org mapping**: `schema:Order` (posTransaction, posRefund)

@e2e exclude pure backend lifecycle-guard slice: declarative x-openregister-lifecycle in the register JSON, TransitionEngine routing, LifecycleGuardInterface per-object authorization (403 IDOR), server-side total recomputation, and manager-gated refunds — no UI surface; covered by PHPUnit and Newman.

**OpenSpec changes**:
- [pos-lifecycle-guard-adoption](../../changes/archive/2026-06-01-pos-lifecycle-guard-adoption/) _(archived 2026-06-01)_ — Move the POS transaction + refund lifecycles
  onto OpenRegister's declarative `x-openregister-lifecycle` machinery, route
  every state transition through `TransitionEngine`, and enforce per-object
  authorization in `LifecycleGuardInterface` guards — closing the confirmed
  IDOR and removing the bespoke PHP state machines + hand-rolled `isManager`.

---

## Purpose

Move the POS transaction and refund lifecycles onto OpenRegister's declarative `x-openregister-lifecycle` machinery: route every state transition through `TransitionEngine`, enforce per-object authorization in `LifecycleGuardInterface` guards (closing the confirmed IDOR), and recompute totals server-side — removing the bespoke PHP state machines and the hand-rolled `isManager` check.

## Requirements

### Requirement: REQ-PLG-001: Declarative POS lifecycle

The `posTransaction` and `posRefund` schemas MUST declare their state machine
via `x-openregister-lifecycle` instead of a bespoke PHP state machine.

#### Scenario: posTransaction transitions are declarative

- GIVEN the `pipelinq_register.json` register file
- THEN `posTransaction` MUST declare `x-openregister-lifecycle` with field
  `status` and transitions `confirm` (draft,parked→confirmed), `settle`
  (confirmed→settled), `park` (draft→parked), `resume` (parked→draft),
  `refund` (confirmed,settled→refunded)
- AND each transition MUST name a `requires` guard tag

#### Scenario: posRefund transitions are declarative

- GIVEN the register file
- THEN `posRefund` MUST declare `x-openregister-lifecycle` with field `status`
  and transitions `complete` (pending→completed) and `reject` (pending→rejected),
  each naming a `requires` guard tag

### Requirement: REQ-PLG-002: Transitions route through OpenRegister TransitionEngine

Every POS state transition MUST be applied via
`OCA\OpenRegister\Service\Lifecycle\TransitionEngine::transition()`, not by a
bespoke `setStatus`-style mutation.

#### Scenario: Confirm routes through the engine

- GIVEN a cashier confirms their own draft transaction with a non-empty cart
- WHEN `PosTransactionController::confirm` runs
- THEN the service MUST call `TransitionEngine::transition($id, 'confirm')`
- AND the resulting object MUST have `status = confirmed`
- AND an `ObjectTransitionedEvent` MUST be dispatched by the engine

### Requirement: REQ-PLG-003: IDOR closed by per-object lifecycle guard

A POS state transition MUST be denied for a caller who is neither the
transaction's cashier, nor a member of the POS group, nor a Nextcloud admin.

#### Scenario: Non-owner is denied confirm
@e2e exclude covered by PosTransactionGuardsTest::testConfirmGuardDeniesNonOwner (phpunit): the confirm guard denies a user who is not the cashier, not in the POS group and not an admin; testAccessGuardDeniesNonOwner asserts the same for the settle/park/resume access guard.

- GIVEN transaction T owned by cashier A (`cashier = "A"`)
- AND a different user B who is not in the POS group and not an admin
- WHEN B invokes confirm/settle/park/resume on T
- THEN the `LifecycleGuardInterface` guard MUST return `GuardResult::deny(...)`
- AND the transition MUST NOT be applied (HTTP 403)

#### Scenario: POS-group member is allowed
@e2e exclude covered by PosTransactionAccessRefundGuardTest::testAccessGuardAdmitsCashierAdminAndPosGroup (phpunit): the access guard allows a member of the configured POS group on another cashier's transaction, besides the cashier and an admin.

- GIVEN transaction T owned by cashier A
- AND a user C who is a member of the configured POS group
- WHEN C invokes settle on a confirmed T
- THEN the guard MUST allow the transition

### Requirement: REQ-PLG-004: Manager-gated refund + posRefund completion

`refund` on a posTransaction and `reject` on a posRefund MUST be denied for
any caller who is not a POS manager (member of the configured manager group)
or a Nextcloud admin. `complete` on a posRefund MUST be denied to such a
caller too, unless the refund's gross is at or below the configured refund
limit (REQ-PLG-007); with no limit set it is always denied.

#### Scenario: Non-manager is denied refund
@e2e exclude covered by PosTransactionAccessRefundGuardTest::testRefundGuardRefusesNonManagers (phpunit): the refund guard denies a POS user who is the cashier but not in the manager group, with its refusal message.

- GIVEN a non-manager, non-admin user
- WHEN they invoke refund on a confirmed transaction
- THEN the refund guard MUST deny the transition (HTTP 403)

#### Scenario: Over-refund cap preserved
@e2e exclude covered by PosRefundManagerGuardTest::testRefundsAboveTheOriginalTotalAreDenied (phpunit): a manager completing a refund whose gross plus the earlier completed refunds exceeds the original total is denied ('Retourvolume ... overschrijdt originele totaal').

- GIVEN a posRefund whose gross plus all prior completed refunds for the same
  original transaction would exceed the original total
- WHEN a manager completes the refund
- THEN `PosRefundManagerGuard` MUST deny the completion

### Requirement: REQ-PLG-005: Server-authoritative money preserved

Monetary totals MUST remain server-computed from the persisted line items; the
confirm guard MUST recompute totals before the transition is applied.

#### Scenario: Totals recomputed on confirm

- GIVEN a draft transaction with line items
- WHEN it is confirmed
- THEN `computeTotals` MUST be re-run server-side and persisted, ignoring any
  client-supplied subtotal/tax/total

### Requirement: REQ-PLG-006: Non-transition POS endpoints are object-scoped

Non-transition POS endpoints MUST enforce authorization beyond bare session auth: `PosReceiptController::preview/email/print`, the product price/barcode lookup, and `PosTransactionController::taxReport`.

#### Scenario: Receipt actions require object access

- GIVEN a transaction owned by cashier A
- WHEN a non-owner, non-group, non-admin user requests its receipt
  preview/email/print
- THEN the request MUST be rejected with HTTP 403

#### Scenario: Tax report is manager-only

- GIVEN a non-manager, non-admin user
- WHEN they request the cross-object BTW tax report
- THEN the request MUST be rejected with HTTP 403

### Requirement: The POS header shows one primary action per state

The POS transaction page SHALL show one primary button that follows the transaction's status: Confirm for a draft or
parked transaction that has lines, Resume for a parked one, Check out for a confirmed one. Print receipt, Email receipt
and Register refund SHALL be quick actions while they apply. Edit line items, Park and Reverse SHALL be in the Actions
menu; Reverse SHALL be for admins and ask for a reason. The POS refund page SHALL offer Confirm as the pending refund's
primary button and Reject with a reason, both for admins.

#### Scenario: A confirmed transaction

- GIVEN a confirmed transaction
- WHEN the cashier opens it
- THEN the primary button reads Check out
- AND Print receipt, Email receipt and Register refund are beside it

### Requirement: A refund up to the configured limit SHALL need no manager (REQ-PLG-007)

An administrator SHALL be able to set a refund limit in euros in the POS settings. A refund
whose gross is at or below the limit SHALL be allowed for any till user who may act on the
original transaction. A refund above the limit SHALL need a POS manager or a Nextcloud admin,
as REQ-PLG-004 says. With no limit set, every refund SHALL need a manager. The over-refund cap
SHALL apply in every case. This narrows REQ-PLG-004 to refunds above the limit.

Rows: `pos-refund-guard` (pipelinq matrix).

#### Scenario: A till user refunds below the limit
@e2e exclude a lifecycle-guard decision on who may run a transition, with no screen of its own beyond the refund form's approver line; a browser run would need a seeded non-manager till user and a POS manager group on the CI instance, which it does not have. Asserted by tests/Unit/Lifecycle/PosRefundManagerGuardTest.php (testATillUserRefundsBelowTheLimit, testARefundAtTheLimitNeedsNoManager, testTheCapStillAppliesBelowTheLimit) and tests/vitest/posRefundLimit.spec.js (refundApprover: lets the till user confirm at or below the limit).
- **GIVEN** a refund limit of 25 euros and a till user who is not a manager
- **WHEN** they refund 12 euros on a confirmed transaction they may act on
- **THEN** the refund completes without a manager

#### Scenario: Above the limit a manager approves
@e2e exclude a lifecycle-guard decision on who may run a transition, with no screen of its own beyond the refund form's approver line; a browser run would need a seeded non-manager till user and a POS manager group on the CI instance, which it does not have. Asserted by tests/Unit/Lifecycle/PosRefundManagerGuardTest.php (testAboveTheLimitAManagerApproves, testRejectStaysWithAManager) and tests/vitest/posRefundLimit.spec.js (refundApprover: sends a refund above the limit to a manager).
- **GIVEN** a refund limit of 25 euros and a till user who is not a manager
- **WHEN** they refund 40 euros on a confirmed transaction
- **THEN** the refund waits for a manager and the till user cannot complete it
- **AND** a manager can complete it

#### Scenario: No limit set keeps every refund with a manager
@e2e exclude a lifecycle-guard decision on who may run a transition, with no screen of its own beyond the refund form's approver line; a browser run would need a seeded non-manager till user and a POS manager group on the CI instance, which it does not have. Asserted by tests/Unit/Lifecycle/PosRefundManagerGuardTest.php (testNoUsableLimitKeepsEveryRefundWithAManager, testNonManagerIsDenied) and tests/vitest/posRefundLimit.spec.js (refundApprover: keeps every refund with a manager when no limit is set).
- **GIVEN** no refund limit is set
- **WHEN** a till user who is not a manager refunds 2 euros
- **THEN** the guard denies it and a manager has to complete it
