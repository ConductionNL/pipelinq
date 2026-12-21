---
status: done
---

# product-catalog-quoting Specification

## Purpose

The smallest working quote is built (products-quote-from-lead, archived 2026-11-25): lines from the catalogue priced by the resolver, a PDF rendered through filinq, mailed and logged (REQ-QSLICE-001 to 004, `tests/e2e/quote-from-lead.spec.ts`). The requirements marked [Enterprise] (quote entity lifecycle, versions, acceptance, conversion to an order) are not built.

Extend the existing product catalog with quote generation capabilities: line items with quantities and discounts, quote lifecycle management, and PDF proposal generation. For government context, maps to "producten en diensten" offerings with formal pricing.

## Context
The existing product-catalog spec covers product entities and categories. This spec adds the quoting layer: assembling products into formal quotes/proposals linked to leads, with discount handling, tax calculation, and PDF export. For municipalities, this enables pricing proposals for services, leges calculations for permits, and formal offers for consulting/IT services.

**Relation to existing specs:** Builds on the `product-catalog` spec (Product and ProductCategory entities). Does NOT duplicate product CRUD -- focuses exclusively on the quoting/proposal workflow.

**Feature tier:** Enterprise

**Competitor context:** Krayin CRM provides a full Quote module with QuoteItems, billing/shipping addresses, and person/user linkage. EspoCRM's Advanced Pack adds quote generation with PDF templates. Twenty CRM does not have native quoting. This spec positions Pipelinq as competitive with Krayin while leveraging Nextcloud's Docudesk for PDF generation and NL Design tokens for government-branded output.

---

## Requirements

### Requirement: Quote entity [Enterprise]
The system MUST provide a Quote entity stored as an OpenRegister object in the `pipelinq` register, using the `schema:Offer` type annotation. Each Quote is linked to a lead and contains metadata for the proposal lifecycle.

| Property | Type | Required | Description |
|----------|------|----------|-------------|
| `quoteNumber` | string | computed | Auto-generated sequential number (e.g., "OFF-2026-0042") |
| `lead` | string (uuid) | YES | UUID reference to the parent Lead |
| `client` | string (uuid) | YES | UUID reference to the Client (inherited from Lead) |
| `contact` | string (uuid) | no | UUID reference to the Contact person |
| `status` | string | YES | Lifecycle status: concept, verzonden, geaccepteerd, afgewezen, verlopen |
| `title` | string | YES | Quote title/subject line |
| `sentDate` | date | no | Date the quote was sent to the client |
| `expiryDate` | date | no | Date the quote expires (default: 30 days from sentDate) |
| `subtotal` | number | computed | Sum of all line item totals (excl. BTW) |
| `taxRate` | number | no | Tax rate as percentage. Default: 21 (Dutch BTW standard rate) |
| `taxAmount` | number | computed | subtotal * (taxRate / 100) |
| `total` | number | computed | subtotal + taxAmount |
| `paymentTerms` | string | no | Free-text payment terms and conditions |
| `notes` | string | no | Internal notes (not shown on PDF) |
| `version` | number | no | Version number for revised quotes. Default: 1 |
| `assignee` | string | no | Nextcloud user ID of the quote owner |

#### Scenario: Create a quote from a lead
- GIVEN a lead "Gemeente ABC digital transformation" with value EUR 25,000
- WHEN the case worker clicks "Offerte maken" on the lead detail view
- THEN a new Quote MUST be created linked to the lead
- AND the quote MUST have status "concept" and a generated quote number (e.g., "OFF-2026-0042")
- AND the quote MUST inherit the lead's client and contact references
- AND the quote MUST inherit the lead's title as a default quote title

#### Scenario: Quote number generation
- GIVEN the most recent quote has number "OFF-2026-0041"
- WHEN a new quote is created
- THEN the system MUST generate the next sequential number "OFF-2026-0042"
- AND the prefix "OFF" MUST be configurable via admin settings
- AND the year component MUST reflect the current calendar year
- AND the sequence MUST reset to 0001 at the start of each calendar year

#### Scenario: Create quote without a lead
- GIVEN a user navigates to the Quotes section
- WHEN the user clicks "Nieuwe offerte"
- THEN a blank quote MUST be created with status "concept"
- AND the user MUST be able to manually select a client and contact
- AND the lead field MUST be optional

#### Scenario: Quote inherits lead products
- GIVEN a lead with 3 existing LeadProduct line items
- WHEN the user creates a quote from this lead
- THEN the system SHOULD offer to copy the lead's products as quote line items
- AND the user MUST be able to accept or skip the copy

#### Scenario: Duplicate quote as new version
- GIVEN a quote "OFF-2026-0042" in status "afgewezen"
- WHEN the user clicks "Nieuwe versie"
- THEN a new Quote MUST be created with the same lead, client, contact, and line items
- AND the new quote MUST have version = original version + 1
- AND the new quote MUST have status "concept"
- AND a new quote number MUST be generated

---

### Requirement: Quote line items [Enterprise]
The system MUST provide QuoteLineItem entities that compose the financial content of a quote, with support for quantities, unit pricing, percentage-based discounts, and tax calculation.

| Property | Type | Required | Description |
|----------|------|----------|-------------|
| `quote` | string (uuid) | YES | UUID reference to the parent Quote |
| `product` | string (uuid) | no | UUID reference to a Product (optional for custom items) |
| `description` | string | YES | Line item description (pre-populated from Product.name if linked) |
| `quantity` | number | YES | Number of units. Default: 1. Minimum: 0.01 |
| `unitPrice` | number | YES | Price per unit in EUR |
| `discount` | number | no | Discount as percentage (0-100). Default: 0 |
| `total` | number | computed | `quantity * unitPrice * (1 - discount/100)` |
| `sortOrder` | number | no | Display order within the quote |
| `notes` | string | no | Line item notes (shown on PDF) |

#### Scenario: Add product-based line item
- GIVEN an open quote in "concept" status
- WHEN the user clicks "Regel toevoegen" and selects a product from the catalog
- THEN a QuoteLineItem MUST be created with:
  - `product`: the selected product's UUID
  - `description`: pre-populated from the product's name
  - `unitPrice`: pre-populated from the product's unitPrice
  - `quantity`: defaulted to 1
  - `discount`: defaulted to 0
- AND the line item MUST appear in the quote's line items table

#### Scenario: Add custom line item without product
- GIVEN an open quote in "concept" status
- WHEN the user clicks "Vrije regel" and enters a description and price
- THEN a QuoteLineItem MUST be created without a product reference
- AND the description and unitPrice MUST be entered manually

#### Scenario: Line item discount calculation
- GIVEN a quote line item "Implementatie OpenRegister" at EUR 15,000 with quantity 1
- WHEN the user applies a 10% discount
- THEN the line total MUST be calculated as: 1 * 15,000 * (1 - 10/100) = EUR 13,500
- AND the discount percentage MUST be shown on the line item
- AND the original unit price MUST remain visible

#### Scenario: Quote totals recalculation
- GIVEN a quote with line items:
  - "Implementatie OpenRegister" x 1 at EUR 15,000 (10% discount) = EUR 13,500
  - "Training beheerders" x 2 at EUR 2,500 = EUR 5,000
  - "Support pakket" x 12 at EUR 500 = EUR 6,000
- THEN the quote subtotal MUST be EUR 24,500
- AND BTW (21%) MUST be calculated as EUR 5,145
- AND the quote total MUST be EUR 29,645

#### Scenario: Reorder line items
- GIVEN a quote with 4 line items
- WHEN the user drags line item 3 to position 1
- THEN the sortOrder of all affected items MUST update
- AND the PDF MUST render items in the new order

#### Scenario: Editing locked for non-concept quotes
- GIVEN a quote in status "verzonden"
- WHEN the user views the quote
- THEN line items MUST be displayed in read-only mode
- AND the "Regel toevoegen" button MUST be hidden
- AND an info banner MUST explain "This quote is sent and cannot be edited. Create a new version to make changes."

---

### Requirement: Quote lifecycle management [Enterprise]
The system MUST support a quote lifecycle with clearly defined status transitions, validation rules, and side-effects on related entities.

#### Scenario: Valid status transitions
- GIVEN the quote lifecycle
- THEN the following status transitions MUST be supported:
  - concept -> verzonden (send to client)
  - verzonden -> geaccepteerd (client accepted)
  - verzonden -> afgewezen (client declined)
  - verzonden -> verlopen (past expiry date)
  - verzonden -> concept (recall to edit)
  - afgewezen -> concept (revise)
  - verlopen -> concept (revise)
- AND the following transitions MUST be rejected:
  - geaccepteerd -> any other status (accepted is final)
  - concept -> geaccepteerd (cannot accept without sending first)

#### Scenario: Send quote to client
- GIVEN a quote in status "concept" with at least one line item
- WHEN the user clicks "Verzenden"
- THEN the quote MUST transition to "verzonden"
- AND the sentDate MUST be set to the current date
- AND the expiryDate MUST be set to sentDate + 30 days (configurable default)
- AND a notification MUST be sent to the lead's assignee (if different from sender)
- AND an activity event MUST be published: "Quote {quoteNumber} sent for {leadTitle}"

#### Scenario: Cannot send empty quote
- GIVEN a quote in status "concept" with zero line items
- WHEN the user clicks "Verzenden"
- THEN the system MUST show a validation error: "Cannot send a quote without line items"
- AND the status MUST remain "concept"

#### Scenario: Accept quote updates lead
- GIVEN a quote linked to lead "Gemeente ABC deal" with total EUR 29,645 (excl. BTW: EUR 24,500)
- WHEN the quote is accepted (status -> "geaccepteerd")
- THEN the lead's value MUST be updated to the quote subtotal (EUR 24,500, excl. BTW)
- AND the lead SHOULD be moved to the next pipeline stage (configurable via admin setting)
- AND an activity event MUST be published: "Quote {quoteNumber} accepted for {leadTitle}"
- AND a notification MUST be sent to the lead's assignee

#### Scenario: Decline quote
- GIVEN a quote in status "verzonden"
- WHEN the client declines and the user clicks "Afwijzen"
- THEN the status MUST change to "afgewezen"
- AND the user SHOULD be prompted with a reason field (optional free text)
- AND an activity event MUST be published

#### Scenario: Auto-expire overdue quotes
- GIVEN a quote in status "verzonden" with expiryDate in the past
- WHEN the system runs its periodic maintenance (or the quote list is loaded)
- THEN the quote status MUST be updated to "verlopen"
- AND a notification MUST be sent to the quote's assignee: "Quote {quoteNumber} has expired"

#### Scenario: Recall quote for editing
- GIVEN a quote in status "verzonden"
- WHEN the user clicks "Terugtrekken"
- THEN the status MUST revert to "concept"
- AND the sentDate and expiryDate MUST be cleared
- AND line items MUST become editable again

---

### Requirement: PDF proposal generation [Enterprise]
The system MUST generate professional PDF proposals from quotes using Docudesk integration, with NL Design System tokens for government-branded output.

#### Scenario: Generate PDF proposal
- GIVEN a quote with line items, client details, and payment terms
- WHEN the user clicks "PDF genereren"
- THEN a PDF MUST be generated via Docudesk containing:
  - Organization header (name, logo, address from admin settings)
  - Client name and address
  - Contact person name
  - Quote number, date, and expiry date
  - Line items table: description, quantity, unit price, discount %, line total
  - Subtotal, BTW rate and amount, and grand total
  - Payment terms and conditions
  - Quote version number (if > 1)
- AND the PDF MUST be stored in Nextcloud Files under a configurable path (default: `/Pipelinq/Offertes/{year}/`)
- AND the PDF filename MUST follow the pattern: `{quoteNumber}-{clientName}.pdf`

#### Scenario: PDF uses NL Design tokens
- GIVEN the organization has NL Design System tokens configured in nldesign
- WHEN a PDF is generated
- THEN the PDF MUST apply the configured NL Design tokens for:
  - Primary color (headers, borders)
  - Font family
  - Logo placement
- AND the PDF MUST comply with WCAG AA contrast requirements for readability

#### Scenario: Customizable PDF template
- GIVEN the admin settings
- WHEN the admin configures PDF template options:
  - Organization name, address, contact details
  - Logo file (uploaded to Nextcloud Files)
  - Default payment terms text
  - Footer text
- THEN generated PDFs MUST use the configured values
- AND missing optional fields MUST be gracefully omitted (no blank placeholders)

#### Scenario: Regenerate PDF after changes
- GIVEN a quote that was recalled to "concept" and line items were edited
- WHEN the user generates a new PDF
- THEN the new PDF MUST replace the previous version in Nextcloud Files
- AND a file version MUST be preserved by Nextcloud's versioning system

#### Scenario: Download and share PDF
- GIVEN a generated PDF stored in Nextcloud Files
- WHEN the user clicks "Downloaden" or "Delen"
- THEN the standard Nextcloud share dialog MUST open for the PDF file
- AND the user MUST be able to create a public share link for the client

---

### Requirement: Quote list and overview views [Enterprise]
The system MUST provide dedicated list and detail views for managing quotes, accessible from both the main navigation and from lead detail views.

#### Scenario: Quote list view
- WHEN the user navigates to the Quotes section via main navigation
- THEN the system MUST display a table with columns: quote number, title, client, subtotal, total, status, sent date, expiry date
- AND the list MUST support filtering by status (concept, verzonden, geaccepteerd, afgewezen, verlopen)
- AND the list MUST support sorting by any column
- AND the list MUST support search by quote number and title

#### Scenario: Quote detail view
- GIVEN a quote with line items
- WHEN the user opens the quote detail
- THEN the system MUST display:
  - Quote header: number, title, status badge, client name, contact name
  - Line items table with inline editing (if status is "concept")
  - Financial summary: subtotal, BTW, total
  - Timeline of status changes
  - Action buttons appropriate for the current status
  - Link to the associated lead (if any)

#### Scenario: Multiple quotes per lead
- GIVEN a lead with 3 quotes (v1 afgewezen, v2 afgewezen, v3 geaccepteerd)
- WHEN the user views the lead detail
- THEN an "Offertes" section MUST be displayed listing all quotes
- AND each quote MUST show: quote number, version, status, total
- AND the accepted quote MUST be visually distinguished (green badge or highlight)
- AND a "Nieuwe offerte" button MUST be available to create another quote

#### Scenario: Quote navigation from lead
- GIVEN a lead detail view showing the "Offertes" section
- WHEN the user clicks on a quote entry
- THEN the user MUST be navigated to the quote detail view

#### Scenario: Dashboard integration
- GIVEN the Pipelinq dashboard
- THEN a "Quotes Awaiting Response" count widget SHOULD be available
- AND it MUST show the count of quotes in "verzonden" status that are within 7 days of expiry

---

### Requirement: Quote-to-order conversion [Enterprise]
The system MUST support converting accepted quotes into actionable records for order fulfillment or case creation.

#### Scenario: Convert accepted quote to a request
- GIVEN a quote in status "geaccepteerd"
- WHEN the user clicks "Omzetten naar verzoek"
- THEN the system MUST create a new request (verzoek) in Pipelinq
- AND the request MUST contain: client reference, contact reference, quote reference, and description composed from the quote title and line items
- AND the request MUST be linked to the original lead
- AND the quote detail MUST show a link to the created request

#### Scenario: Convert to Procest case
- GIVEN Procest is installed alongside Pipelinq
- WHEN the user converts an accepted quote
- THEN the system SHOULD offer the option to create a Procest case instead of a Pipelinq request
- AND the case MUST carry the quote reference and financial details

#### Scenario: Prevent duplicate conversion
- GIVEN a quote that has already been converted to a request or case
- WHEN the user attempts to convert it again
- THEN the system MUST show a warning: "This quote has already been converted"
- AND the system MUST display a link to the existing request/case
- AND the user MUST confirm before creating a duplicate

---

### Requirement: Quote permissions and audit [Enterprise]
The system MUST enforce appropriate access controls and maintain an audit trail for quotes.

#### Scenario: Quote visibility
- GIVEN a user who is not the quote's assignee
- WHEN the user views the quote list
- THEN the user MUST see all quotes (no ownership-based filtering by default)
- AND admin-configurable visibility rules SHOULD be available (all, team, own)

#### Scenario: Quote edit permissions
- GIVEN a quote in status "concept"
- WHEN any authenticated Pipelinq user attempts to edit the quote
- THEN the edit MUST be allowed (no role-based edit restrictions in V1)
- AND the system MUST record who made each change in the activity stream

#### Scenario: Audit trail for status changes
- GIVEN a quote that transitions through multiple statuses
- THEN the activity stream MUST record each transition with:
  - Timestamp
  - User who triggered the change
  - Previous and new status
  - Optional reason (for rejections)

#### Scenario: Quote deletion
- GIVEN a quote in any status
- WHEN the user clicks "Verwijderen"
- THEN a confirmation dialog MUST appear
- AND quotes in status "geaccepteerd" MUST show an additional warning: "This quote has been accepted. Deleting it will not affect the linked lead value."
- AND the delete MUST cascade to all associated QuoteLineItem objects

---

### Requirement: Quote notifications and activity [Enterprise]
The system MUST publish CRM notifications and activity events for all significant quote lifecycle events, following the same patterns as lead and request notifications.

#### Scenario: Quote sent notification
@e2e exclude covered by QuoteNotificationListenerTest::testASentQuoteNotifiesTheLeadsAssignee (phpunit): draft -> sent notifies the lead's assignee with quote_sent (quote number and lead title) and publishes the quote_sent activity; testTheAssigneeWhoSendsIsNotNotified asserts the sender who is the assignee gets no notification.
- GIVEN a quote is sent (status -> "verzonden")
- WHEN the sending user is different from the lead's assignee
- THEN the lead's assignee MUST receive a notification: "Quote {quoteNumber} sent for {leadTitle}"
- AND an activity event MUST be published visible to all CRM users

#### Scenario: Quote accepted notification
@e2e exclude covered by QuoteNotificationListenerTest::testAnAcceptedQuoteNotifiesTheQuotesAndTheLeadsAssignee (phpunit): sent -> accepted notifies the quote's assignee and the lead's assignee with quote_accepted and publishes a quote_accepted activity event.
- GIVEN a quote is accepted (status -> "geaccepteerd")
- THEN the quote's assignee (and lead's assignee if different) MUST receive a notification
- AND an activity event MUST be published

#### Scenario: Quote expiry warning
- GIVEN a quote in status "verzonden" with expiryDate within 3 days
- WHEN the system checks for upcoming expirations (daily cron or on-load)
- THEN the quote's assignee MUST receive a warning notification: "Quote {quoteNumber} expires in {days} days"

#### Scenario: Activity setting for quotes
- GIVEN the user's Activity settings
- THEN a "Quotes" toggle MUST be available alongside existing Pipelinq notification categories
- AND it MUST support independent stream and email toggles
- AND it MUST be enabled for stream by default

---

### Requirement: Admin settings for quoting [Enterprise]
The system MUST provide admin-configurable settings for the quoting module.

#### Scenario: Quote default settings
- GIVEN the Pipelinq admin settings page
- THEN the following quote settings MUST be configurable:
  - Quote number prefix (default: "OFF")
  - Default expiry days (default: 30)
  - Default tax rate (default: 21%)
  - Default payment terms text
  - Organization name, address, and contact details for PDF header
  - Logo file path in Nextcloud Files
  - PDF output directory (default: `/Pipelinq/Offertes/{year}/`)
  - Whether quote acceptance auto-advances lead stage (default: false)
  - Target pipeline stage on acceptance (dropdown of available stages)

#### Scenario: Tax rate flexibility
- GIVEN different Dutch BTW rates apply to different services
- THEN the admin MUST be able to configure the default tax rate
- AND individual quote line items SHOULD support per-item tax rate overrides for mixed-rate quotes (e.g., 21% for services, 9% for goods)

#### Scenario: Multi-currency support consideration
- GIVEN the current implementation uses EUR exclusively
- THEN the spec MUST NOT hardcode EUR into the data model
- AND a `currency` field (default: "EUR") SHOULD be present on the Quote entity for future extensibility
- AND the system MAY display the currency symbol based on the quote's currency field

---

### Requirement: Quote search and integration [Enterprise]
The system MUST support searching and cross-referencing quotes across the CRM.

#### Scenario: Search by quote number
- GIVEN Nextcloud's unified search; pipelinq has no quote list of its own, and a lead lists its quotes on its Offertes tab (board `PqLead`)
- WHEN the user searches for "OFF-2026-004"
- THEN all quotes matching the partial number MUST be returned

#### Scenario: Client quote history
- GIVEN a client detail view
- THEN a "Offertes" section SHOULD display all quotes linked to this client
- AND the section MUST show: quote number, lead title, status, total

#### Scenario: Quote-product analytics
- GIVEN the ProductRevenue dashboard component
- THEN quote line items SHOULD be included in product revenue calculations alongside lead product line items
- AND the component SHOULD distinguish between "quoted" and "accepted" revenue

---

### Requirement: Quote semantic kind declaration and invoicing emit [Enterprise]

When the `quote` schema is registered (per the Quote entity requirement of this capability), it MUST declare that it implements the semantic kind `https://openregister.app/ns#Quote` per the ADR-051 declaration dialect, and the quote lifecycle MUST offer a "Send to invoicing" emit from status `geaccepteerd` to whichever installed app implements `https://openregister.app/ns#Invoice`, via OR's `SemanticTypeResolver` + the `x-openregister-handoff` dialect with field mappings per the hydra contract (line items→lines, total→amount, currency, client→customer, quoteNumber + uuid→provenance). The emit MUST be kind-addressed (no hard-coded app id), the action MUST be hidden when no implementer is installed, and a failed handoff MUST NOT mutate the quote.

**Feature tier**: Enterprise

#### Scenario: Registered quote schema carries the declaration

- WHEN the `quote` schema is registered by the quoting implementation
- THEN it MUST carry the `ns#Quote` implements declaration in the ADR-051 dialect form
- `@e2e exclude` Enterprise-tier spec-binding on an unbuilt schema — no runtime UI surface ships in this change; verified when the quoting capability is built.

#### Scenario: Accepted quote handed to the invoice implementer

- GIVEN an installed app implementing `ns#Invoice`
- AND a quote in status `geaccepteerd`
- WHEN the user triggers "Send to invoicing"
- THEN the target invoice object MUST be created through OR's handoff engine with the mapped fields
- AND the quote MUST record the handoff provenance link
- `@e2e exclude` Enterprise-tier, unbuilt quote schema — no runtime surface until the quoting capability is built (mirrors the contract→invoice emit, which this change ships and covers).

#### Scenario: Hidden without an implementer

- GIVEN no installed app implements `ns#Invoice`
- WHEN the user views an accepted quote
- THEN the "Send to invoicing" action MUST NOT be rendered
- AND a direct endpoint call MUST be refused with a not-available error
- `@e2e exclude` Enterprise-tier, unbuilt quote schema — no runtime surface in this change.

### Requirement: The quote page shows every field of the quote card and a history in words

The quote detail page MUST show all eight fields of the Offerte card without a "Show all fields" fold, and its History card MUST describe each entry in words on compact rows.

#### Scenario: a draft quote


- GIVEN a draft quote made from a lead
- WHEN the user opens the quote
- THEN the Offerte card shows Lead, Klant, Contact, Titel, Verzenddatum, Vervaldatum, Toegewezen aan and Betalingstermijn
- AND the History card lists "Aangemaakt door" with the author for the creation and "Bijgewerkt" for a change
- AND a status change to sent, accepted, rejected or ordered reads as that status

### Requirement: The quote form edits the lines as a table

The quote form MUST show the quote's lines as a table in the form, where a line is added from a product search, its description, quantity, unit price and discount are changed in place, and the line total and the subtotal excl. VAT are shown as they change. The lines MUST be saved as their own quote line objects after the quote, and a line's total MUST be stored on the line.

#### Scenario: A discounted line

- GIVEN a quote in its form
- WHEN the salesperson adds Adviesuur at 100, quantity 2, discount 10%
- THEN the line total MUST read 180,00
- AND after saving, the quote line MUST be stored with total 180 and the quote as its quote

#### Scenario: The subtotal

- GIVEN the lines 180,00 and 45,00
- THEN the table MUST show "Subtotal excl. VAT" 225,00

### Requirement: The server keeps the quote totals with its lines

When a quote line is created, changed or deleted, the system MUST write the quote's subtotal (per line quantity times unit price, less the discount in percent), its VAT at the quote's VAT rate (21% when the quote names none) and its total, rounded to cents. A quote without lines MUST have 0 for all three.

#### Scenario: A line is added

- GIVEN a quote at 9% VAT with a line of 2 x 100 less 10%
- WHEN a line of 1 x 20 is added
- THEN the quote MUST read subtotal 200,00, VAT 18,00 and total 218,00

#### Scenario: The last line is removed

- GIVEN a quote with one line
- WHEN that line is deleted
- THEN the quote MUST read subtotal, VAT and total 0,00

### Requirement: A line is filled from the catalogue (REQ-QSLICE-001)

Adding a line to a lead MUST let the user pick a product and MUST fill the unit price, unit and VAT rate from the price resolver for the entered quantity. The user MUST be able to overwrite the unit price.

#### Scenario: Tier price

- **GIVEN** the product "Advies" has a tier of 10 euro per hour from 20 hours and 12 euro below that
- **WHEN** Sanne adds 25 hours of "Advies" to the lead
- **THEN** the line shows unit price 10 euro and the tier label

#### Scenario: Negotiated price

- **GIVEN** the same line
- **WHEN** Sanne changes the unit price to 9 euro
- **THEN** the line keeps 9 euro and shows no tier label

### Requirement: A quote is sent as a PDF and logged (REQ-QSLICE-002)

"Send quote" on a lead MUST render the lead's lines to a PDF through filinq, store the PDF in the sender's Files, mail it to the lead's contact or, without a contact email, the client, and log an outbound contact moment carrying the quote number, the total and a link to the file. When filinq is not installed the action MUST NOT be shown.

#### Scenario: Send to the contact

- **GIVEN** the lead "Nieuw kantoor" has two lines and a contact with an email address
- **WHEN** Sanne chooses "Send quote", picks the quote template and a valid-until date
- **THEN** the contact receives a mail with the PDF attached, and the lead's timeline shows an outbound contact moment "Offerte OFF-2026-0042"

#### Scenario: No recipient

- **GIVEN** the lead has no contact and the client has no email
- **WHEN** Sanne chooses "Send quote"
- **THEN** a message asks her to add an email address and nothing is sent or logged

#### Scenario: filinq absent

- **GIVEN** filinq is not installed
- **WHEN** Sanne opens the lead
- **THEN** no "Send quote" action is shown

### Requirement: The quote shows VAT per rate (REQ-QSLICE-003)

The quote MUST show, for each VAT rate present on the lines, the net amount, the VAT and the gross amount, and the totals excluding and including VAT.

#### Scenario: Two rates
@e2e exclude covered by LineTotalMathTest::testTheVatIsBrokenDownPerRateLowestFirst (phpunit): 1000 at 21% and 500 at 9% break down to VAT 45.00 and 210.00 with subtotal 1500.00 and total 1755.00, the figures LineRollUp writes on the quote for its rendering.

- **GIVEN** a lead has one line of 1000 euro at 21 percent and one of 500 euro at 9 percent
- **WHEN** the quote is rendered
- **THEN** it shows VAT 210.00 and 45.00, total excluding VAT 1500.00 and total including VAT 1755.00

### Requirement: A sent quote does not change afterwards (REQ-QSLICE-004)

Editing a line after sending MUST NOT alter the stored PDF, and sending again MUST create a new quote number.

#### Scenario: Second send

- **GIVEN** Sanne sent OFF-2026-0042 and then changed a quantity
- **WHEN** she sends the quote again
- **THEN** a new PDF is created as OFF-2026-0043 and OFF-2026-0042 is unchanged

### Requirement: A reminder about a sent quote is mailed and logged (REQ-QSLICE-005)

"Send reminder" on a lead (board zuidwaard/PqLead, "Herinnering sturen") MUST mail the lead's contact or, without a contact email, the client, a reminder naming the lead's newest quote that is sent and not accepted, when it was sent and until when it holds, and log an outbound contact moment "Reminder for quote {number}" on the lead on the email channel. It MUST NOT change the quote or use up a quote number. A quote that is not this lead's, not sent, or already accepted MUST be refused.

#### Scenario: Remind the client

- **GIVEN** Ahmed's lead has quote OFF-2026-0141, sent and not accepted, and Ahmed has an email address
- **WHEN** Joost chooses "Send reminder" and confirms
- **THEN** Ahmed receives a mail "Reminder: quote OFF-2026-0141" and the lead's contact moments show an outbound "Reminder for quote OFF-2026-0141"

#### Scenario: Nothing waits

- **GIVEN** the lead's only quote is accepted
- **WHEN** Joost chooses "Send reminder"
- **THEN** the dialog says no sent quote waits for the client and nothing is sent or logged

### Requirement: An admin sets how quotes are numbered, how long they hold, their default VAT rate and where the PDF goes (REQ-QSET-001)
The admin page's Algemeen tab SHALL carry an **Offertes** section (board PqAdmin) with four settings saved together: the number format (`quote_number_format`, default `OFF-{jaar}-{volgnummer:4}`; tokens `{jaar}`/`{year}` and `{volgnummer}`/`{number}`, padded with `{volgnummer:N}`), how many days a quote holds (`quote_valid_days`, default 30), the default VAT rate as a VAT class (`quote_default_vat_class`: `high`, `low` or `exempt`, labelled with the rates set under BTW-tarieven; default `high`) and the PDF folder in the sender's Files (`quote_pdf_folder`, may hold `{jaar}`; empty = filinq's own folder). Under the number format the section SHALL show the number the next quote gets.

#### Scenario: The defaults keep today's quotes
- GIVEN no quote setting is stored
- WHEN a quote is sent
- THEN its number reads `OFF-<year>-<4 digits>`, it holds thirty days, a line without a rate or product class is taxed at the high rate, and filinq files the PDF in its own folder
@e2e exclude covered by QuoteSettingsTest::testTheDefaultsKeepTodaysQuotes (phpunit): with nothing stored the number format renders OFF-2026-0042, quotes hold 30 days, the default VAT class is high and no folder is set, so filinq files the PDF in its own folder

#### Scenario: The admin's settings apply to the next quote
- GIVEN the admin saved `Q-{jaar}-{volgnummer:6}`, 14 days, 9% and `/Pipelinq/Offertes/{jaar}`
- WHEN a quote is sent in 2026 without a date and the counter stands at 141
- THEN its number is `Q-2026-000142`, it holds until fourteen days from today (the send dialog proposes the same date), a line without a rate or product class is taxed at the low rate, and the PDF is filed in `Pipelinq/Offertes/2026`

#### Scenario: The next number is previewed
- GIVEN the counter of this year stands at 141
- WHEN the admin opens Algemeen
- THEN the number format reads "Volgende: OFF-2026-0142", and follows the format as the admin types it

### Requirement: A setting that would break quotes is refused (REQ-QSET-002)
A number format without `{jaar}` and `{volgnummer}` exactly once each (the counter starts at 1 every year, so a format without the year repeats numbers) or with other `{...}` tokens, slashes or backslashes, a number of days outside 1 to 365, an unknown VAT class, and a folder that is not a relative folder in Files (empty segments, `.` or `..`, or characters other than letters, digits, space, `_`, `.`, `-`) SHALL be refused on save, and nothing of that save SHALL be stored. The page SHALL name the problem under the field and not save. A broken value stored around the settings endpoint SHALL fall back to its default instead of breaking a quote.

#### Scenario: A format without the year is refused
- WHEN the admin saves `OFF-{volgnummer}`
- THEN the page names "Het nummerformaat bevat {jaar} en {volgnummer} elk één keer" and does not save, and the server answers 400 with the same reason when the value reaches it

#### Scenario: A folder outside Files is refused
- WHEN the admin saves `Pipelinq/../elders`
- THEN the page names "De PDF-map is een map in Bestanden, zoals /Pipelinq/Offertes/{jaar}" and does not save

### Requirement: The quote PDF carries what board DocOfferte prints (REQ-QPDF-001)
When a quote is sent from a lead, the data pipelinq hands the quote template SHALL include, beside the number, date, validity, recipient, totals and lines: the quote's title and version (from the lead's open salesQuote, else the lead's title and version 1), the adviser (the salesQuote's or the lead's assignee, by display name), the recipient's salutation name and postal address, each line's description under its name, and a label per VAT rate. Layout, salutation, opening, the steps after acceptance and the warranty and conditions SHALL come from the chosen quote template, not from code.

#### Scenario: Ahmed's quote reads like the board
- GIVEN the zuidwaard set, Ahmed Benali's lead with three lines totalling EUR 4.750 at 0% VAT and an open salesQuote version 1 assigned to Joost Hermans
- WHEN Joost sends the quote with the zuidwaard quote template
- THEN the PDF shows "Offertenummer", "Versie 1", the date, "Geldig tot", "Je adviseur Joost Hermans", "Beste Ahmed", the three lines with their descriptions, Subtotaal EUR 4.750,00, a 0% btw line and Totaal EUR 4.750,00, on two pages

### Requirement: A payment term in percentages is printed as instalments (REQ-QPDF-002)
A payment term of the form "N% <moment>, M% <moment>" whose percentages add up to 100 SHALL be passed to the template as instalments with their amounts, rounded to the cent, the last one taking the remainder so they add up to the total. Any other term SHALL be passed as text only; no amount SHALL be invented.

#### Scenario: Thirty, seventy
- GIVEN a total of EUR 4.750,00 and the term "30% bij opdracht, 70% na oplevering"
- WHEN the quote is sent
- THEN the template gets two instalments: 30% bij opdracht EUR 1.425,00 and 70% na oplevering EUR 3.325,00

#### Scenario: A term in words stays words
- GIVEN the term "binnen 14 dagen na oplevering"
- WHEN the quote is sent
- THEN the template gets no instalments and the term as text

### Requirement: The sender comes from the administration's settings (REQ-QPDF-003)
The sender block and footer of the quote PDF SHALL be filled from the organisation settings (name, address, phone, email, website, KVK number, VAT number and IBAN). A setting that is empty SHALL be left out with its label. An IBAN that fails the mod-97 check SHALL be refused on save.

#### Scenario: Footer from the settings
- GIVEN the organisation settings hold KVK 90614233, btw-nummer NL000000000B01 and an IBAN
- WHEN a quote is sent
- THEN the footer reads the name, "KVK 90614233", "btw-nummer NL000000000B01" and "IBAN" with the number

#### Scenario: No IBAN, no label
- GIVEN no IBAN is set
- WHEN a quote is sent
- THEN the footer has no "IBAN" label

---

## Dependencies
- Product catalog spec (Product and ProductCategory entities)
- Lead management spec (lead entity and detail view)
- Docudesk for PDF generation
- Admin settings for organization details and payment terms
- NL Design System for PDF styling tokens
- Nextcloud Files for PDF storage
- Activity and Notification services (existing in `lib/Service/`)
- Procest (optional, for case conversion)

---

### Current Implementation Status

**Implemented:**
- Nothing from this spec is implemented. The product catalog exists (products, categories, line items), but the quoting/proposal layer does not.

**Not yet implemented:**
- **Quote entity:** No `quote` schema in `pipelinq_register.json`. No Quote CRUD.
- **Quote line items:** While `leadProduct` line items exist (with working percentage discount calculation in `LeadProducts.vue`), there is no separate quote-scoped line item concept with BTW calculation and quote-level totals.
- **Quote lifecycle:** No status transitions (concept -> verzonden -> geaccepteerd/afgewezen/verlopen).
- **Quote numbering:** No auto-generated quote numbers.
- **PDF proposal generation:** No PDF generation capability. No Docudesk integration.
- **Customizable PDF template:** No template management in admin settings.
- **Quote list and detail views:** No routes, components, or views for quotes.
- **Multiple quotes per lead:** No "Offertes" section in `LeadDetail.vue`.
- **BTW calculation:** The `taxRate` field exists on products but is not used in any totaling logic.
- **Quote acceptance updating lead value:** No integration between quote acceptance and lead value.
- **Send quote to client:** No email/notification workflow for sending quotes.
- **Expiry date management:** No auto-expiry logic.
- **Quote-to-order conversion:** No conversion workflow.

**Partial implementations:**
- The `LeadProducts.vue` component (at `src/components/LeadProducts.vue`) provides working line item functionality with percentage-based discount calculation (`calculateTotal` uses `(qty * price) * (1 - discount / 100)`) that can serve as a foundation for QuoteLineItem UI.
- The `NotificationService.php` and `ActivityService.php` already handle 5 notification types and 6 activity subjects -- quote events should follow the same pattern.
- The `ProductRevenue.vue` component aggregates product value data that could incorporate quote revenue.

### Standards & References
- **Dutch tax law:** BTW at 21% standard rate, 9% reduced rate. Quotes must show subtotal, BTW, and total separately.
- **Schema.org:** `Offer` type for quotes, `Invoice` type for accepted quotes.
- **Docudesk:** Nextcloud ExApp for PDF generation. Listed as a dependency.
- **NL Design System:** PDF styling should use design tokens for consistent government branding.
- **Krayin CRM Quote module:** Reference implementation for quote line items, billing addresses, and PDF generation.

### Specificity Assessment
- The spec is comprehensive with 10 requirements, clear lifecycle states, calculation rules, and integration points.
- **Implementable** but requires significant new infrastructure: new schema, new views, Docudesk integration, PDF generation.
- **Resolved questions from previous version:**
  - Quotes have their own route/navigation AND are accessible from lead detail views.
  - Quote number uses configurable prefix + year + sequential counter via IAppConfig.
  - EUR is the default currency with a field for future extensibility.
  - Reverting to "concept" clears sentDate/expiryDate and unlocks editing.
  - Payment terms are free text with admin-configurable defaults.
