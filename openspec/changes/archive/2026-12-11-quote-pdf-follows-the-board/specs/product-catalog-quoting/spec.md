# product-catalog-quoting Delta: quote-pdf-follows-the-board

**Status**: archived 2026-12-11 (synced into openspec/specs/product-catalog-quoting)
**Scope**: the PDF made on Versturen follows board zuidwaard/DocOfferte: pipelinq hands filinq the data the board prints; layout and prose are the quote template's configuration.

## ADDED Requirements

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
