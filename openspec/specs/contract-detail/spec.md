# contract-detail Specification

## Purpose

A contract's page (board PqContract) tells the contract's history in words and names its invoicing and renewal actions as the board does.

## Requirements

### Requirement: The contract history says what happened in words

The contract's History cards SHALL name a status change with the new status in the words of the status pill, a renewal
lead link as "Renewal lead created", and an invoice reference as "Sent to invoicing" with the reference. They SHALL draw
stacked, compact rows.

#### Scenario: The renewal job marks a contract as expiring
@e2e exclude covered by tests/vitest/contractHistoryWords.spec.js ("names the events as the board does", vitest over the contract detail config and the Dutch catalogue): the History cards' status rule with the status pill's word for `expiring` reads "Status gewijzigd naar Verloopt binnenkort"; renaming the status word or the rule fails it. Seeing the card on a rendered contract stays a browser concern.

- **GIVEN** a contract whose status changed to `expiring`
- **WHEN** the reader opens the contract
- **THEN** the History card SHALL read "Status gewijzigd naar Verloopt binnenkort"

### Requirement: The contract actions read as the board

The send-to-invoicing action SHALL read "Naar facturering sturen" in Dutch. The renewal lead action SHALL draw no icon.

#### Scenario: An expiring contract
@e2e exclude covered by tests/vitest/contractHistoryWords.spec.js ("draws the renewal lead button without an icon", vitest over the contract detail config and the Dutch catalogue): the open-renewal-lead action shows only when the contract has a renewal lead, reads "Verlengingslead openen" and carries no icon; giving it an icon or another label fails it.

- **GIVEN** an expiring contract with a renewal lead
- **WHEN** the reader opens the contract
- **THEN** the next-step card SHALL offer "Verlengingslead openen" without an icon
