---
status: done
---

# customer-portal Specification

## Purpose
Defines the security posture of the public customer portal API — a set of
`@PublicPage` endpoints authenticated per-request by a portal session token
(not a Nextcloud user), served for one or more tenants resolved from
server-trusted signals. This spec captures the cross-origin embedding boundary
enforced at the single tenant-resolution gate every portal endpoint passes
through.

## Requirements

### Requirement: Widget-mode requests are gated by the tenant's origin allow-list (REQ-PORTAL-ORIGIN)

Every portal API request resolves its tenant through a single server-trusted
gate (`PortalRequestGuard::resolveTenant()`) from the host/subdomain or the
`X-Portal-Tenant` header. When — and only when — the tenant is asserted via the
`X-Portal-Tenant` header (widget mode, the sole cross-origin entry point), the
system MUST enforce the tenant's widget-origin allow-list: the request's
`Origin` MUST appear in the tenant's `widgetAllowedOrigins` (and the tenant MUST
have `widgetEmbedAllowed` enabled), or the request MUST be rejected with HTTP
403 before any portal action (login, data read, request create) runs. First-party
requests (host/subdomain, no `X-Portal-Tenant` header) MUST NOT be subject to
this check. The check MUST fail closed: a tenant that has not enabled widget
embedding rejects every widget-mode request.

@e2e exclude backend cross-origin tenant-resolution gate — covered by PHPUnit, no browser UI (the boundary is an HTTP Origin/header check on the API, not a screen)

#### Scenario: a widget-mode request from a non-allow-listed origin is rejected

- **GIVEN** a request carrying `X-Portal-Tenant: <tenant>` and an `Origin`
  header that is not in that tenant's `widgetAllowedOrigins`
- **WHEN** the portal request guard resolves the tenant
- **THEN** it SHALL throw a 403 and no portal action SHALL run

#### Scenario: a widget-mode request from an allow-listed origin resolves

- **GIVEN** a request carrying `X-Portal-Tenant: <tenant>` and an `Origin`
  header present in that tenant's `widgetAllowedOrigins` (with
  `widgetEmbedAllowed` enabled)
- **WHEN** the portal request guard resolves the tenant
- **THEN** it SHALL return the resolved tenant id and the request proceeds

#### Scenario: a first-party request is not subject to the origin gate

- **GIVEN** a request with no `X-Portal-Tenant` header (host/subdomain mode)
- **WHEN** the portal request guard resolves the tenant
- **THEN** the widget-origin allow-list SHALL NOT be consulted and the tenant
  SHALL resolve from the host signal unchanged

### Requirement: The admin tab lists every portal tenant

The customer portal admin tab MUST list every stored portal tenant with its name, domain, colour, the tabs residents see and its status, and MUST let an administrator open one to edit it or add a new one. Only administrators may read the list.

#### Scenario: Three portals on one install
- GIVEN three `portalTenantConfig` records, two live and one draft
- WHEN an administrator opens the customer portal tab
- THEN the Portalen tab reads 3
- AND each portal is one row with its domain, colour, tabs in words and a Live or Concept pill
- AND the first portal's form is open below the list

#### Scenario: A non-admin asks for the list
@e2e exclude covered by PortalAdminControllerTest::testTenantsRefusesANonAdmin (phpunit): a non-admin's GET of the tenant list answers 403 and the body carries no tenants
- GIVEN a logged-in user who is not an administrator
- WHEN they request `GET /portal/api/admin/tenants`
- THEN the answer is 403 and lists nothing

### Requirement: A portal can be prepared before it goes live

A portal tenant MUST carry a status, `live` or `draft`; a tenant without one is live.

#### Scenario: Saving a draft portal
- GIVEN an administrator adds a portal and sets its status to Concept
- WHEN they save it
- THEN the record stores `status: draft` and the list shows a Concept pill

### Requirement: The admin tab shows the latest portal actions across portals

The admin tab MUST show the latest portal audit events of all tenants, newest first, with the portal each belongs to, and the total count, and MUST offer them as a CSV download.

#### Scenario: Latest actions
- GIVEN audit events in two tenants
- WHEN an administrator opens the customer portal tab
- THEN "Laatste acties in het portaal" lists them newest first with a Portaal column
- AND the Auditlog tab shows the total count
- AND Downloaden saves the shown events as CSV

### Requirement: A request reaches the portal tenant of its host

The portal MUST resolve the tenant of every request from server-trusted signals only: first a tenant whose custom domain equals the request host, then a tenant whose subdomain equals the host's first label, then the widget header, and otherwise the default tenant. It MUST NOT read a tenant id from the request body or query string, so each tenant's residents see only that tenant's branding, tabs and records.

#### Scenario: Two portals on their own domains
- GIVEN tenant `noord` with custom domain `klant.noord.example` and tenant `zuid` with subdomain `zuid`
- WHEN a resident opens `https://klant.noord.example`
- THEN the portal serves tenant `noord` with its colour and tabs
- AND a request to `https://zuid.portal.example` serves tenant `zuid`

#### Scenario: A tenant id in the query string is ignored
@e2e exclude covered by PortalRequestGuardTest::testATenantIdInTheQueryOrBodyIsIgnored (phpunit): the tenant is resolved from the host alone and no query or body parameter is read.
- GIVEN a request to the host of tenant `noord` with `?tenantId=zuid`
- WHEN the portal resolves the tenant
- THEN it serves tenant `noord`

### Requirement: A client logs in to the portal with an account of their own

The portal SHALL authenticate a client with a portal account that is separate from Nextcloud users, and SHALL show a logged-in client only the records of their own contact or organisation.

#### Scenario: A client sees only their own records

- GIVEN a portal account linked to one contact
- WHEN the client logs in with the account's password
- THEN the portal lists the invoices, contracts and requests of that contact only

#### Scenario: A portal session opens nothing in Nextcloud
@e2e exclude covered in part by tests/Unit/Service/Portal/PortalSessionOpensNoNextcloudLoginTest.php::testTheServiceCannotOpenANextcloudLogin (phpunit): the portal's sign-in and session services cannot reach the Nextcloud user session, so a portal session never becomes a Nextcloud login; Nextcloud's own rejection of the request is not tested here

- GIVEN a valid portal session
- WHEN it is used on a Nextcloud route outside the portal API
- THEN Nextcloud rejects the request as unauthenticated

### Requirement: The portal asks for a second factor when the tenant requires it

When a tenant requires a second factor, the portal SHALL make a client enrol a TOTP app and SHALL require a valid code before the login completes.

#### Scenario: A client without a second factor logs in

- GIVEN a tenant that requires a second factor
- AND a portal account without one
- WHEN the client enters the right password
- THEN the portal shows the enrolment code for an authenticator app
- AND the login completes only after a valid code is entered

### Requirement: A client files a request in the portal and follows it

The portal SHALL let a client submit a request with a subject, description, attachments and a category open to clients, and SHALL show the client its status and the notes meant for them.

#### Scenario: A client submits a request

- GIVEN a logged-in client
- WHEN they submit a request in a category open to clients
- THEN a request exists with the client as reporter and the portal as its channel
- AND the portal shows the request with its status
@e2e exclude covered by PortalRequestControllerTest::testCreateStoresTheRequestAndAnswersCreated (phpunit): a submitted request is stored as a request ticket on channel portal with the account as reporterAccountId and is answered 201 with status new

#### Scenario: Internal notes stay internal
@e2e exclude covered by PortalRequestServiceTest::testEveryAnswerToTheClientIsShownAndTheInternalNoteIsNot (phpunit): the portal detail lists exactly the two non-empty answers to the client and not the internal note.

- GIVEN a request with two notes for the client and one internal note
- WHEN the client opens the request in the portal
- THEN only the two notes for the client are shown

### Requirement: A client answers a question on their request in the portal

When a request waits for the client, the portal SHALL show a reply field, and a reply SHALL be stored as a note on the request that the client can see.

#### Scenario: Answering a question

- GIVEN a request with the status awaiting customer
- WHEN the client opens it in the portal, writes a reply and sends it
- THEN the reply is stored as a note on the request
- AND the request leaves the awaiting customer status
@e2e exclude covered by PortalRequestControllerTest::testReplyAppendsTheMessageAndReturnsTheDetail and testReplyUnpausesAnAwaitingCustomerRequest (phpunit): a reply to an awaiting_customer request is appended as a portal reply and the request moves to in_progress

### Requirement: A client downloads their own documents through a short-lived link

The portal SHALL let a client download their own documents through a signed link that expires after five minutes, and SHALL log each download.

#### Scenario: Downloading an invoice

- GIVEN a client with an invoice document
- WHEN they download it from the portal
- THEN the file comes from a signed link that holds no storage path
- AND the download is logged with the client and the document
@e2e exclude covered by PortalDocumentControllerTest::testDownloadAuditsTheAccess (and testSignIssuesALinkForAnAccessibleDocument) (phpunit): the signed link carries only /portal/api/documents/<token>/download, no storage path, and each served download is logged as document-download for the bound account and the invoice id

#### Scenario: An expired link

- GIVEN a download link issued six minutes ago
- WHEN it is opened
- THEN the portal answers that the link has expired and asks the client to download again
@e2e exclude covered by DocumentSigningServiceTest::testExpiredTokenMarked and PortalDocumentControllerTest::testDownloadReturnsGoneForAnExpiredLink (phpunit): a token past its five minute TTL validates as expired and the download answers 410 linkExpired with the message to download again from the portal

### Requirement: A client sees their own invoices, contracts, orders and quotes

The portal SHALL list a client's own invoices, contracts, orders and quotes, newest first, for each of these record types the tenant has switched on.

#### Scenario: Listing invoices

- GIVEN a client with three invoices
- WHEN they open Invoices in the portal
- THEN the three invoices are listed with number, date, amount and status, newest first

#### Scenario: A bookkeeping invoice downloads as its PDF
@e2e exclude covered by PortalDocumentLedgerPdfTest::testABookkeepingInvoiceDownloadsAsItsPdf and ::testAnInvoiceOutsideTheScopeIsRefusedBeforeAnyPdf (phpunit): a ledger invoice downloads as application/pdf named invoice-VF-2026-0042.pdf with the bookkeeping app's PDF body; an invoice outside the account answers 404 and no PDF is made.

- GIVEN a client whose bookkeeping invoice VF-2026-0042 is listed in the portal
- WHEN they download it
- THEN the portal serves the PDF the bookkeeping app makes for that invoice
- AND an invoice of another customer is refused before any PDF is made

#### Scenario: A record type that is switched off

- GIVEN a tenant that has not switched on orders
- WHEN a client asks the portal for orders
- THEN the portal answers that the feature is not available
- AND its menu shows no Orders item

### Requirement: A business client gives another portal account access to part of their records

The portal SHALL let the owner of an organisation account grant another portal account access to named parts of the organisation's records, and SHALL show that account only what was granted.

#### Scenario: A bookkeeper sees the invoices

- GIVEN the owner of an organisation account grants a bookkeeper's portal account access to invoices
- WHEN the bookkeeper opens Invoices
- THEN they see the organisation's invoices, marked as shared with them
- AND they do not see its contracts

### Requirement: A client downloads everything the portal holds about them

The portal SHALL let a client request an export of their data, build it in the background, and send the client a download link by email within 30 days.

#### Scenario: Requesting an export
@e2e exclude covered in part by tests/Unit/Service/Portal/PortalExportServiceTest.php::testBuildExport and ::testRequestExport (phpunit): the export gathers the account, its audit events and its invoices, and requesting it signs a 30-day download link, mails it to the account and audits the request; the collection runs in the request, not in a background job, and documents beyond invoices are not part of it yet

- GIVEN a logged-in client
- WHEN they request a data export
- THEN a background job collects their contact record, activity log and documents into one download
- AND the client receives a link to it by email

### Requirement: A client closes their own portal account

The portal SHALL let a client close their account after confirming by email, SHALL end all its sessions, and SHALL refuse later logins, while the records kept by law stay.

#### Scenario: Closing an account

- GIVEN a logged-in client
- WHEN they ask to close their account and confirm through the email link
- THEN the account is closed and all its sessions end
- AND a later login with that account is refused
@e2e exclude covered by PortalAccountCloseTest::testAValidTokenClosesTheAccount and PortalAuthServiceTest::testClosedAccountRejected (phpunit): a valid close token sets the account closed, revokes its sessions and mails the client, and a later login is refused with accountClosed even with the right password

### Requirement: A client signs a document from a link

The portal SHALL let a client open a document from a link sent to them and sign it, and SHALL store who signed it and when with the document.

#### Scenario: Signing a quote

- GIVEN a client who received a signing link for a quote
- WHEN they open it and confirm their signature
- THEN the quote is marked signed with the signer and the time
- AND the signed copy is stored with the record
@e2e exclude covered by QuoteSigningConcludedListenerTest::testASignatureMarksTheQuoteSigned (phpunit): a signed conclusion marks the quote signed with signedBy, signedAt and stores the signed copy as signedDocument

#### Scenario: Sending a quote for signing
@e2e exclude covered by QuoteSigningRequesterTest::testTheQuoteGoesToTheRecipientToSign (phpunit): the quote's PDF copy (document 42) is raised as one signing request to filinq for the lead's recipient Ahmed Yilmaz, and the quote is saved with signingRequestId, signingStatus requested, signingSigner and signingRequestedAt.

- GIVEN a lead with a sent quote that waits for the client, a contact or client with an email address, and the quote's PDF filed with the quote or the lead
- WHEN the adviser chooses Send for signing on the lead
- THEN filinq is asked to have that PDF signed by the lead's recipient, and mails them the signing link
- AND the quote records the signing request, when it was sent and who was asked to sign

#### Scenario: The client does not sign

- GIVEN a quote sent for signing
- WHEN filinq reports that the client declined, or that the request expired or was cancelled
- THEN the quote records that outcome and is not marked signed
@e2e exclude covered by QuoteSigningConcludedListenerTest::testADeclineRecordsTheOutcomeOnly and testAnExpiredOrCancelledRequestRecordsTheOutcomeOnly (phpunit): a declined, expired or cancelled conclusion stores only the signing status, with no signer, no time and no signed copy
