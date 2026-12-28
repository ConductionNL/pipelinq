---
status: done
---

# Spec: POS Receipt Engine

**OpenSpec changes**: [pos-receipt-engine](../../changes/archive/2026-05-31-pos-receipt-engine/) _(archived 2026-05-31)_

## Purpose

Enable printing and emailing of receipts from POS transactions to thermal printers and customer email addresses. Receipts are generated from customizable templates with optional legal invoice mode for Dutch VAT compliance on high-value transactions (≥ EUR 100).

> **Implementation note**: rendering uses a safe placeholder template engine (no Twig / no expression evaluation), so a malicious template body cannot execute code or trigger SSRF. Tax lines reuse the persisted `invoiceBreakdown` from PosTransactionService (never re-derived). Live thermal-printer spooling and live SMTP delivery are environment-gated; the ESC/POS byte stream and the IMailer send path are implemented and audited.

---

## Requirements

### Requirement: REQ-PRE-001: Print receipt to thermal printer [MVP]

When a user triggers "Print Receipt" on a transaction detail view and selects a template and printer, the system MUST render the receipt using the selected template, generate ESC/POS commands, connect to the configured printer, and return success or failure status.

#### Scenario: Print successful to available printer
@e2e exclude real device: the outcome is on a receipt printer, scanner or other hardware a browser test cannot attach

- GIVEN a transaction with €45.50 total and a "Standard Receipt" template
- WHEN the user clicks "Print Receipt" → selects printer "192.168.1.100:9100" → template "Standaard Bonnetje"
- THEN the system MUST:
  - Render the template with transaction data via Twig
  - Generate valid ESC/POS commands (font selection, bold, cut)
  - Connect to the printer and stream the commands
  - Receive a status byte from the printer
  - Display "Receipt printed successfully"
  - Create a receiptPrintLog entry with status=success and action=print

#### Scenario: Print fails when printer offline

@e2e exclude spec drift, no test can hold: the server opens no connection to the printer. `ReceiptDeliveryService::printReceipt()` returns the ESC/POS bytes (base64) and the configured `host:port` for the browser or a print agent to send, and logs the print (testPrintEmitsEscPosAndLogsThePrinter); there is no 5-second timeout, no offline error and no failed print log row. The scenario needs rewriting to the hand-off, or a print agent that reports back

- GIVEN the same transaction and template, but the printer at 192.168.1.100:9100 is offline
- WHEN the user clicks "Print Receipt" → selects the offline printer
- THEN the system MUST:
  - Attempt connection with 5-second timeout
  - Display "Printer offline" error message
  - Create a receiptPrintLog entry with status=failed and errorMessage="Connection timeout"
  - NOT show a success message

#### Scenario: Print creates audit log entry
@e2e exclude covered by ReceiptScenarioTest::testAPrintIsLoggedWithTransactionTemplateDeviceStatusAndTime (phpunit): a print saves one receiptPrintLog with the transaction and template UUIDs, action print, printerDevice 192.168.1.100:9100, status success and a current printedAt

- GIVEN a successful print
- WHEN the print completes
- THEN a new receiptPrintLog MUST be created with:
  - transaction UUID
  - template UUID
  - action = "print"
  - printerDevice = "192.168.1.100:9100" (or configured device)
  - status = "success"
  - printedAt = current ISO timestamp

---

### Requirement: REQ-PRE-002: Email receipt to customer [MVP]

When a user triggers "Email Receipt" on a transaction and provides a customer email address, the system MUST render the receipt, format it for email delivery, and submit to Pipelinq Mail queue.

#### Scenario: Email receipt successful
@e2e exclude covered by ReceiptDeliveryServiceCoverageTest::testEmailReceiptSendsToTheCustomerAndLogsIt (phpunit): the receipt is rendered and handed to the mailer with the customer as the only recipient, subject, plain and HTML body, and one receiptPrintLog with action email, the recipient, status success and the rendered text; the 'Receipt sent successfully' toast is UI text not asserted here

- GIVEN a transaction with €45.50 total and "Standard Receipt" template
- WHEN the user clicks "Email Receipt" → enters "klant@example.nl" → confirms
- THEN the system MUST:
  - Render the template with transaction data
  - Format as plain text or HTML per template config
  - Submit to Pipelinq MailerService via sendMail() call
  - Display "Receipt sent successfully"
  - Create a receiptPrintLog with action=email, emailRecipient="klant@example.nl", status=success

#### Scenario: Email fails with invalid recipient
@e2e exclude covered by ReceiptDeliveryServiceCoverageTest::testAnInvalidCustomerEmailIsRefused (phpunit): an address the mailer rejects is refused with the invalid-address error, no message is made or sent and no receiptPrintLog entry is saved; the client-side check before submit is not asserted here

- GIVEN a transaction and email form
- WHEN the user enters an invalid email "not-an-email"
- THEN the system MUST:
  - Validate email format client-side before submit
  - Display "Invalid email address" error
  - NOT create a receiptPrintLog entry

#### Scenario: Email creates audit log entry
@e2e exclude covered by ReceiptDeliveryServiceCoverageTest::testEmailReceiptSendsToTheCustomerAndLogsIt (phpunit): a sent mail saves one receiptPrintLog with action email, the recipient, status success, a current printedAt and the rendered body as renderedContent

- GIVEN a successful email submission
- WHEN the email is queued in MailerService
- THEN a new receiptPrintLog MUST be created with:
  - action = "email"
  - emailRecipient = the recipient address
  - status = "success"
  - printedAt = current ISO timestamp
  - renderedContent = (optional) the actual email body for audit

---

### Requirement: REQ-PRE-003: Receipt template management [MVP]

The admin MUST be able to create, read, update, and delete receipt templates with Twig syntax support and live preview.

#### Scenario: Create template with default layout

- GIVEN the admin is on Settings → Receipts → Templates
- WHEN the admin clicks "Create Template" → enters name "My Custom Receipt" → saves
- THEN a new receiptTemplate MUST be created with:
  - name = "My Custom Receipt"
  - status = "draft" (not active in production until explicitly published)
  - layoutWidth = 42 (default)
  - body = blank or starter template
  - organization = current user's organization

#### Scenario: Edit template body with Twig

- GIVEN an existing template "Standaard Bonnetje"
- WHEN the admin opens the template editor → modifies the Twig body → clicks Save
- THEN the system MUST:
  - Validate Twig syntax before saving
  - Display any syntax errors in an error pane
  - Save the template if syntax is valid
  - Update the updatedAt timestamp

#### Scenario: Preview template with sample transaction

- GIVEN a template with Twig body and a sample transaction
- WHEN the admin is editing the template and looks at the Preview pane
- THEN the system MUST:
  - Render the template using a sample transaction
  - Display the rendered receipt in a monospace font preview
  - Update the preview in real-time as the Twig source is edited

#### Scenario: Publish template to active status

- GIVEN a template with status=draft
- WHEN the admin clicks "Publish" / "Activate"
- THEN the template status MUST change to active
- AND the template MUST now appear in the template dropdown on transaction detail views
- AND the previous active template (if any) MAY remain or be archived per admin choice

#### Scenario: Delete / archive template

- GIVEN an active template
- WHEN the admin clicks "Archive" or "Delete"
- THEN the template status MUST change to archived
- AND it MUST NOT appear in the template dropdown for new prints
- AND existing receiptPrintLog entries MUST retain the archived template reference

---

### Requirement: REQ-PRE-004: Invoice mode for high-value transactions [MVP]

When a transaction total is ≥ EUR 100, the receipt MUST automatically render in invoice mode with BTW breakdown, compliance metadata, and formal invoice styling.

#### Scenario: Standard receipt below EUR 100
@e2e exclude covered by ReceiptScenarioTest::testASaleBelowTheThresholdIsASimpleReceipt and ReceiptServiceTest::testRenderTextSimpleReceiptBelowThreshold (phpunit): a EUR 75 sale renders RECEIPT with one aggregate VAT row and the total, without per-rate BTW lines or the VAT-number/invoice-date footer

- GIVEN a transaction with €75.00 total
- WHEN the user selects "Standaard Bonnetje" template (isInvoiceMode=false) and prints
- THEN the rendered receipt MUST:
  - NOT include BTW breakdown
  - NOT include legal compliance footer
  - Display simple transaction summary and total

#### Scenario: Invoice receipt at or above EUR 100
@e2e exclude covered by ReceiptScenarioTest::testASaleAtOrAboveTheThresholdIsAnEightyColumnInvoice (phpunit): a EUR 125 sale renders an 80-column INVOICE with a line per BTW rate and a footer carrying the VAT number, the invoice date and the transaction reference

- GIVEN a transaction with €125.00 total, including €21.84 BTW
- WHEN the user selects "Juridische Factuur" template (isInvoiceMode=true) and prints
- THEN the rendered receipt MUST:
  - Include full BTW breakdown per rate (hoog/laag/nul/vrijgesteld)
  - Display compliance footer with organization VAT number, date, and transaction reference
  - Render with 80-character width for invoice formatting
  - Include barcode or reference number for archival

#### Scenario: Template enforces invoice mode on high-value transactions
@e2e exclude covered by ReceiptServiceTest::testRenderTextLegalInvoiceAtOrAboveThreshold (phpunit): a EUR 125 sale rendered with an isInvoiceMode=false template still comes out as an INVOICE with per-rate BTW and the compliance footer

- GIVEN a transaction with €125.00 total and a simple "Standaard Bonnetje" template (isInvoiceMode=false)
- WHEN the system auto-detects transaction >= EUR 100
- THEN the system MUST:
  - Either auto-switch to an isInvoiceMode=true template, OR
  - Log a warning that the selected template does not meet compliance requirements for this amount
  - (Behavior per business rule — may require manager approval)

---

### Requirement: REQ-PRE-005: Receipt print log audit trail [MVP]

Every print and email action MUST be logged to receiptPrintLog for compliance audit and reprinting.

#### Scenario: Print log records device and status
@e2e exclude covered by ReceiptScenarioTest::testAPrintIsLoggedWithTransactionTemplateDeviceStatusAndTime (phpunit): the print log entry carries printerDevice 192.168.1.100:9100, action print, status success and the printedAt of the print

- GIVEN a successful print to printer "192.168.1.100:9100"
- WHEN the print completes
- THEN the receiptPrintLog entry MUST capture:
  - printerDevice = "192.168.1.100:9100" (for device-specific troubleshooting)
  - action = "print"
  - status = "success"
  - printedAt = ISO timestamp of completion

#### Scenario: Email log records recipient
@e2e exclude covered by ReceiptDeliveryServiceCoverageTest::testEmailReceiptSendsToTheCustomerAndLogsIt (phpunit): the email log entry carries emailRecipient klant@example.nl, action email and status success

- GIVEN a successful email to "klant@example.nl"
- WHEN the email is queued
- THEN the receiptPrintLog entry MUST capture:
  - emailRecipient = "klant@example.nl"
  - action = "email"
  - status = "success"

#### Scenario: Failed log entry preserves error message

@e2e exclude covered for sending by tests/Unit/Service/ReceiptDeliveryServiceCoverageTest.php::testFailedRecipientsAreAFailedSend and ::testATransportErrorIsAFailedSend (phpunit): a failed mail leaves a log row with status failed, a null rendered content and a fixed error message ('Mail delivery failed (no SMTP relay configured).'); the transport's own error goes only to the server log, so the row does not carry the specific cause. Spec drift for the printer wording: a print never fails on the server (see Print fails when printer offline), so the 'Connection timeout after 5s' example cannot occur

- GIVEN a print that fails (printer offline)
- WHEN the print attempt completes with error
- THEN the receiptPrintLog entry MUST:
  - status = "failed"
  - errorMessage = "Connection timeout after 5s" (specific, actionable message)
  - printedAt = timestamp of the failed attempt

---

### Requirement: REQ-PRE-006: ESC/POS printer protocol support [MVP]

The system MUST support standard ESC/POS thermal printers (Star, Epson, AURA) via socket connection and MUST generate valid ESC/POS command sequences.

#### Scenario: Connect to printer and detect status
@e2e exclude real device: the outcome is on a receipt printer, scanner or other hardware a browser test cannot attach

- GIVEN a printer at IP 192.168.1.100, port 9100
- WHEN the system initiates a socket connection
- THEN the system MUST:
  - Connect to the printer within 5 seconds
  - Send an ESC/POS status request command
  - Receive a status byte indicating online/offline/error
  - Return the status to the UI

#### Scenario: Generate ESC/POS commands for text formatting

@e2e exclude covered by tests/Unit/Service/ReceiptServiceTest.php::testRenderEscPosFramingAndCut (phpunit): the stream starts with ESC @ (reset), carries ESC E 1 (bold on) and ESC a 1 (centre), and ends with GS V 0 (full cut); the line-feed count command is not asserted

- GIVEN receipt text with formatting requirements (bold, font size, alignment)
- WHEN the system generates ESC/POS commands
- THEN the system MUST:
  - Emit ESC/@ (reset)
  - Emit ESC/E (bold on/off)
  - Emit ESC/d (linefeed count)
  - Emit GS/V (full cut or partial cut) at the end
  - Result MUST be valid binary compatible with Star/Epson firmware

#### Scenario: Print respects layout width setting

@e2e exclude covered in part by tests/Unit/Service/ReceiptLayoutWidthTest.php::testANarrowerTemplateGivesANarrowerRow (phpunit): a line item row is exactly the template's layoutWidth wide, 42 for 42 and 32 for 32, and the test fails when the width is capped lower. The wrapping half is not built: a row too long for the width keeps one space between label and value and runs wider (tests/Unit/Service/ReceiptLayoutTest.php::testOverlongRowKeepsOneSpace), so a long description is not wrapped to the width (story ConductionNL/pipelinq#6095)

- GIVEN a template with layoutWidth=42
- WHEN the system renders the template and streams to printer
- THEN the system MUST:
  - Wrap text to 42 characters per line
  - Not emit line breaks that exceed the layout width
  - Center or right-align content per Twig template directives

@e2e exclude covered by ReceiptScenarioTest::testALongDescriptionWrapsWithinTheLayoutWidth and ReceiptLayoutTest::testNoWrappedLineExceedsTheWidth (phpunit): at widths 32, 42 and 80 no rendered line, in the text or the ESC/POS stream, is wider than the layout, a long description continues on the next line and the amount stays right-aligned on the first

---

### Requirement: REQ-PRE-007: Admin settings for receipt configuration [MVP]

Administrators MUST be able to configure default printer, email sender, and default template via admin settings.

#### Scenario: Configure printer IP and port

@e2e exclude covered in part by tests/Unit/Service/ReceiptDeliveryServiceCoverageTest.php::testPrintUsesTheConfiguredPort and ::testPrintEmitsEscPosAndLogsThePrinter (phpunit): a print targets the configured host and port, with 9100 as the default port. The saving half (the admin form writing the two settings) is not asserted by a test

- GIVEN the admin is in Settings → POS Receipts
- WHEN the admin sets "Printer IP" = "192.168.1.100" and "Port" = "9100"
- THEN these values MUST be saved to the settings table
- AND all subsequent print requests MUST default to this printer

#### Scenario: Configure email sender
@e2e exclude covered by ReceiptDeliveryServiceCoverageTest::testEmailReceiptSendsToTheCustomerAndLogsIt (phpunit): with receipt_email_sender set, the receipt mail gets that address as From

- GIVEN the admin sets "Email Sender Address" = "receipts@company.nl"
- WHEN a receipt is emailed
- THEN the email MUST have From: "receipts@company.nl"

#### Scenario: Select default template

- GIVEN the admin sets "Default Template" = "Standaard Bonnetje"
- WHEN a user opens the print/email modal without selecting a template
- THEN the system MUST pre-select "Standaard Bonnetje"

---

### Requirement: REQ-PRE-008: Transaction detail print/email buttons [MVP]

The transaction detail view MUST expose "Print Receipt" and "Email Receipt" action buttons with modal dialogs for selecting printer and template.

#### Scenario: Print Receipt modal workflow

- GIVEN a transaction detail view
- WHEN the user clicks "Print Receipt"
- THEN a modal MUST appear with:
  - Template dropdown (pre-filled with default or active template)
  - Printer dropdown (showing configured printer or allow manual entry)
  - "Preview" pane showing the rendered receipt
  - "Print" and "Cancel" buttons

#### Scenario: Email Receipt modal workflow

- GIVEN a transaction detail view
- WHEN the user clicks "Email Receipt"
- THEN a modal MUST appear with:
  - Template dropdown (pre-filled with default)
  - Email recipient input field (with validation)
  - "Preview" pane showing rendered receipt
  - "Send" and "Cancel" buttons

#### Scenario: Modal closes on successful action

- GIVEN a modal open (print or email)
- WHEN the action completes successfully
- THEN the modal MUST close automatically
- AND the transaction detail view MUST show a success message

---

### Requirement: REQ-PRE-009: Twig template rendering with transaction context [MVP]

Receipt templates MUST support Twig template syntax with access to transaction, company, and system variables.

#### Scenario: Template accesses transaction data

- GIVEN a Twig template with {{ transaction.total|number_format(2) }}
- WHEN the template is rendered for a transaction with €125.50
- THEN the output MUST contain "125.50"

#### Scenario: Template accesses line items loop
@e2e exclude covered by ReceiptServiceTail2Test::testEveryLineItemGetsARowWithDescriptionQuantityAndTotal (phpunit): three line items render as three rows, each with its description, its quantity (x2, x1, x3.5) and its line total; the layout is the app's built-in receipt layout, not a Twig loop

- GIVEN a Twig template with:
  ```twig
  {% for line in transaction.lines %}
  {{ line.description }} x{{ line.quantity }} = €{{ line.total|number_format(2) }}
  {% endfor %}
  ```
- WHEN rendered for a transaction with 3 line items
- THEN the output MUST show all 3 lines with description, quantity, and total

#### Scenario: Template accesses company metadata
@e2e exclude covered by ReceiptServiceTail2Test::testAddressPhoneAndDiscountAreRendered (phpunit): the configured receipt_company_name, receipt_company_address and receipt_company_phone values appear in the receipt header; the values come from the app's receipt settings, not Twig placeholders

- GIVEN a Twig template with {{ company.name }}, {{ company.address }}, {{ company.phone }}
- WHEN rendered
- THEN the output MUST contain the organization's configured values

#### Scenario: Template syntax error is caught

@e2e exclude spec drift, no test can hold: receipts render through a safe placeholder engine, not Twig (the implementation note at the top of this spec), so there is no Twig exception to catch and no invalid-filter message. The scenario needs rewriting to the placeholder engine

- GIVEN a template with invalid Twig syntax: {{ transaction.nonexistent|undefined_filter }}
- WHEN the template is rendered
- THEN the system MUST:
  - Catch the Twig exception
  - Log the error
  - Display a user-friendly message "Template rendering failed: invalid filter"
  - NOT stream a broken receipt to the printer

---

### Requirement: REQ-PRE-010: Receipt reprinting for same transaction [MVP]

A user MUST be able to reprint a receipt for a transaction without creating a duplicate entry in the transaction's totals or inventory.

#### Scenario: Reprint same template
@e2e exclude covered by ReceiptScenarioTest::testEveryReprintIsLoggedSeparatelyAndLeavesTheTransactionAlone (phpunit): a second print with the same template yields the identical ESC/POS stream, a new log entry, and no write to the transaction

- GIVEN a transaction that was already printed once
- WHEN the user clicks "Print Receipt" again and selects the same template and printer
- THEN the system MUST:
  - Render and print the exact same receipt
  - Create a NEW receiptPrintLog entry (second print is audited separately)
  - NOT modify the transaction's status or totals

#### Scenario: Print with different template
@e2e exclude covered by ReceiptScenarioTest::testEveryReprintIsLoggedSeparatelyAndLeavesTheTransactionAlone (phpunit): a print with another template adds a third log entry for the same transaction carrying the new template UUID

- GIVEN a transaction printed once with "Standaard Bonnetje"
- WHEN the user prints again with "Horeca Bonnetje Compact"
- THEN the system MUST:
  - Render the receipt with the new template
  - Create a new receiptPrintLog with the new template UUID
  - Both entries appear in the audit log for the transaction

---

### Requirement: REQ-PRE-011: Multi-language support in templates [MVP]

Receipt templates MUST support language variables for multi-language receipts without template duplication.

#### Scenario: Template uses i18n keys
@e2e exclude code-shape rule: asserted by reading source, l10n or manifest files, not by driving a page

- GIVEN a template with {{ t('Thank you for your purchase') }}
- WHEN rendered in Dutch language context
- THEN the output MUST show the Dutch translation "Bedankt voor uw aankoop"

#### Scenario: Template respects system locale

- GIVEN a template with {{ transaction.createdAt|date('d-m-Y H:i') }}
- WHEN the system locale is Dutch
- THEN the output MUST use Dutch date format

---

### Requirement: REQ-PRE-012: Printer device status polling [MVP]

The system MUST be able to check the status of a configured printer without sending a receipt.

#### Scenario: Check printer online status
@e2e exclude real device: the outcome is on a receipt printer, scanner or other hardware a browser test cannot attach

- GIVEN the admin clicks "Test Printer" in Settings
- WHEN the system sends an ESC/POS status request
- THEN the system MUST:
  - Display "Printer online" or "Printer offline" (per status byte)
  - Show device name and firmware if available
  - Indicate any error conditions (no paper, cover open, etc.)

---

### Requirement: REQ-PRE-013: HTML/PDF receipt format for email [MVP]

Email receipts MUST support both plain-text and HTML/PDF formats per template configuration.

#### Scenario: Email plain-text receipt

@e2e exclude covered by tests/Unit/Service/ReceiptDeliveryServiceCoverageTest.php::testEmailReceiptSendsToTheCustomerAndLogsIt (phpunit): the mail goes to the customer's address with the rendered text as the plain body and the HTML as the HTML body, and the log row records action email, status success and the recipient; the test fails when either body or the log field changes

- GIVEN a template configured for plain-text email
- WHEN a receipt is emailed
- THEN the email body MUST be formatted as plain text
- AND the email MUST not have attachments

#### Scenario: Email HTML receipt
@e2e exclude covered by ReceiptServiceTest::testRenderHtmlCarriesItsStylesInline and ReceiptDeliveryServiceCoverageTest::testEmailReceiptSendsToTheCustomerAndLogsIt (phpunit): the emailed receipt always carries an HTML body whose styles are inline (no style block or stylesheet) beside the plain text body

- GIVEN a template configured for HTML email with CSS styling
- WHEN a receipt is emailed
- THEN the email body MUST be formatted as HTML with embedded styles
- AND the email MUST render correctly in common email clients

#### Scenario: Email receipt as PDF attachment

@e2e exclude spec drift, no test can hold: `ReceiptDeliveryService::emailReceipt()` sends the rendered text and HTML bodies and attaches nothing; no PDF is generated (no dompdf in the app). The scenario needs removing or the attachment building

- GIVEN a template configured for PDF attachment
- WHEN a receipt is emailed
- THEN the system MUST:
  - Generate a PDF from the rendered receipt using dompdf or similar
  - Attach the PDF to the email
  - Display the receipt content both in the email body and as attachment

---

### Requirement: REQ-PRE-014: Batch reprint from receipt log [MVP]

Administrators MUST be able to reprint receipts from historical print logs for compliance or customer requests.

#### Scenario: Reprint from log entry

@e2e exclude covered in part by tests/Unit/Service/ReceiptScenarioTest.php::testEveryReprintIsLoggedSeparatelyAndLeavesTheTransactionAlone (phpunit): printing the same transaction and template again gives the same bytes, writes a new log row each time and leaves the transaction unchanged. The Reprint button in the log and the 'reprint' mark with the original timestamp are not asserted by a test

- GIVEN a receiptPrintLog entry from 2026-05-20 for transaction ABC123
- WHEN the admin navigates to Receipts → Print Log → clicks "Reprint" on the entry
- THEN the system MUST:
  - Retrieve the original transaction and template
  - Render and print the same receipt
  - Create a NEW receiptPrintLog entry marked "reprint" with original timestamp reference

---

### Requirement: A transaction page shows its receipt history

The app SHALL answer, for a transaction the caller may access, the newest successful print with its printer, the
number of successful prints, the newest mail that was sent with its recipient, whether the sale prints as a receipt or an
invoice, and the invoice threshold. A failed print or mail SHALL not count.

#### Scenario: Printed twice, one failed mail
@e2e exclude covered by ReceiptLogSummaryTest::testReceiptLogSummarisesPrintsAndMails (phpunit): with prints at 11:40 and 11:43 and a failed mail, the receipt log reports the 11:43 print, a print count of 2 and an empty emailedAt.

- **GIVEN** two prints at 11:40 and 11:43 and a failed mail
- **WHEN** the receipt card reads the log
- **THEN** it shows the 11:43 print, two prints and no mail

### Requirement: The receipt preview shows the text as typed

The print and email dialogs of a sale MUST show the receipt preview as the receipt text exactly as typed, in a fixed-width font, so the columns line up as on paper. While the preview loads they MUST show a spinner. Without a text they MUST say "No preview available".

#### Scenario: The columns line up
@e2e exclude covered by tests/vitest/receiptPreviewPane.spec.js 'hands the receipt text to the text widget as typed, in a fixed-width font' (vitest): the receipt lines '2x Brood      5,90' reach CnTextWidget unchanged with monospace on, so the spacing is kept in a fixed-width font

- GIVEN a sale of 2 loaves at 5,90
- WHEN the cashier opens Print receipt
- THEN the preview MUST show the receipt lines in a fixed-width font with their spacing kept

#### Scenario: No preview yet
@e2e exclude covered by tests/vitest/receiptPreviewPane.spec.js 'says there is no preview when the text is empty' (vitest): an empty preview renders 'No preview available'

- GIVEN the preview endpoint returns no text
- WHEN the cashier opens Email receipt
- THEN the preview MUST read "No preview available"

## Integration Points

- **posTransaction** — receipt templates and logs are scoped to transactions
- **Pipelinq MailerService** — email submissions use the standard mail queue
- **ESC/POS devices** — thermal printers at configured IP:port
- **Twig template engine** — receipt rendering engine
- **Admin Settings** — configuration storage for printer, email, defaults
