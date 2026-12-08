# product-catalog-quoting Delta: quote-settings-admin

**Status**: archived 2026-12-07
**Scope**: the quote settings board PqAdmin draws on the Algemeen tab (section Offertes) become configuration the quote path reads.

## ADDED Requirements

### Requirement: An admin sets how quotes are numbered, how long they hold, their default VAT rate and where the PDF goes (REQ-QSET-001)
The admin page's Algemeen tab SHALL carry an **Offertes** section (board PqAdmin) with four settings saved together: the number format (`quote_number_format`, default `OFF-{jaar}-{volgnummer:4}`; tokens `{jaar}`/`{year}` and `{volgnummer}`/`{number}`, padded with `{volgnummer:N}`), how many days a quote holds (`quote_valid_days`, default 30), the default VAT rate as a VAT class (`quote_default_vat_class`: `high`, `low` or `exempt`, labelled with the rates set under BTW-tarieven; default `high`) and the PDF folder in the sender's Files (`quote_pdf_folder`, may hold `{jaar}`; empty = filinq's own folder). Under the number format the section SHALL show the number the next quote gets.

#### Scenario: The defaults keep today's quotes
- GIVEN no quote setting is stored
- WHEN a quote is sent
- THEN its number reads `OFF-<year>-<4 digits>`, it holds thirty days, a line without a rate or product class is taxed at the high rate, and filinq files the PDF in its own folder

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
