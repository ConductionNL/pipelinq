## REMOVED Requirements

### Requirement: Widget-mode requests are gated by the tenant's origin allow-list (REQ-PORTAL-ORIGIN)

**Reason**: The widget embedded the in-app login and dashboard on another site. Both go with the in-app portal, so there is no widget-mode request left to gate.

**Migration**: None in pipelinq. Embedding and its origin rules belong to Portaliq. The widget view is removed in #6322.

### Requirement: The admin tab lists every portal tenant

**Reason**: In-app portal tenants are removed; Portaliq lists and configures its own portals (ADR-108).

**Migration**: Admins manage portals in Portaliq. A client names its Portaliq portal in `client.portal` (`46-client-portal.json`), which stays. Removed in #6321.

### Requirement: A portal can be prepared before it goes live

**Reason**: The tenant status belonged to the in-app tenant configuration, which is removed.

**Migration**: Portaliq's own portal settings decide when a portal is live. Removed in #6321.

### Requirement: The admin tab shows the latest portal actions across portals

**Reason**: The audit of in-app sign-ins and actions goes with the in-app accounts.

**Migration**: Changes to records stay in OpenRegister's audit trail. Sign-in events are Portaliq's. Removed in #6321.

### Requirement: A request reaches the portal tenant of its host

**Reason**: Host-based tenant resolution served the in-app portal only.

**Migration**: Portaliq resolves the portal from its host and forwards a verified subject (`X-Portal-Subject`). Removed in #6322.

### Requirement: A client logs in to the portal with an account of their own

**Reason**: Portaliq owns the external sign-in edge (ADR-108); pipelinq keeps no portal accounts.

**Migration**: Clients sign in to their Portaliq portal. Removed in #6320.

### Requirement: The portal asks for a second factor when the tenant requires it

**Reason**: The second factor was part of the in-app login.

**Migration**: Portaliq's sign-in carries the second factor. Removed in #6320.

### Requirement: A client files a request in the portal and follows it

**Reason**: The in-app request screens are replaced by the contribution.

**Migration**: `portal-contribution`: the `createRequest` and `createOwnRequest` actions with `PortalRequestSteps`, and the `requests`, `ownRequests`, `organisationRequests` and `clientRequests` collections. Removed in #6322.

### Requirement: A client answers a question on their request in the portal

**Reason**: The in-app reply route is replaced by the contribution's endpoint action.

**Migration**: `portal-contribution`: the `answerRequest` endpoint action, received by `portalMessage#replyToRequest`, which carries files too. Removed in #6322.

### Requirement: A client downloads their own documents through a short-lived link

**Reason**: The download tokens belonged to the in-app portal.

**Migration**: `portal-contribution`: documents read through `ContractDocuments` on `clientContracts` and the request `attachments` collection. Removed in #6322.

### Requirement: A client sees their own invoices, contracts, orders and quotes

**Reason**: The in-app data screens are removed. Contracts and quotes are in the contribution; invoices and POS orders are not and are dropped.

**Migration**: `portal-contribution`: `clientContracts` and `quotes`. Invoices and orders get a contribution collection only through a new story. Removed in #6322.

### Requirement: A business client gives another portal account access to part of their records

**Reason**: In-app delegation between portal accounts goes with the accounts.

**Migration**: Portaliq decides who acts for an organisation before it forwards; the organisation pages (`organisationRequests`, `organisationComplaints`) cover the shared view. Removed in #6321.

### Requirement: A client downloads everything the portal holds about them

**Reason**: The in-app export is removed.

**Migration**: Data subject requests go through OpenRegister's AVG/DSAR workflow (ADR-047). Removed in #6321.

### Requirement: A client closes their own portal account

**Reason**: There are no in-app portal accounts left to close.

**Migration**: Closing a portal account is done in Portaliq. Removed in #6320.

### Requirement: A client signs a document from a link

**Reason**: Signing by in-app link tokens is removed.

**Migration**: `portal-contribution`: quotes are signed or declined with the `sign`, `decline` and `document` row actions, received by `portalQuoteSigning#*`. Removed in #6322.
