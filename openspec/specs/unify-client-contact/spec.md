---
status: done
---

# unify-client-contact Specification

## Purpose
Keys the `client` and `contact` records to a Nextcloud Contact via a required `contactsUid`, demoting their identity fields to denormalised read-only mirrors while keeping CRM and governance fields authoritative, and links `contactmoment` interactions to the party by `contactsUid`. Refreshes the mirrors through the existing contact-sync flow with the Nextcloud Contact as the source of truth, and provides an idempotent, non-destructive repair that resolves or creates contacts and re-keys existing objects while preserving all three people-surface nav entries and routes.

## Requirements

### Requirement: REQ-PUCC-001 — The system SHALL key the `client` relationship record by a Nextcloud Contact and demote its identity fields to denormalised mirrors

The system SHALL make `contactsUid` a REQUIRED property on the existing `client` schema (identity = the linked Nextcloud Contact) and SHALL flag `name`, `email`, `phone`, `address`, `website` as denormalised read-only mirrors sourced from that contact, via the override fragment `lib/Settings/register.d/15-unify-client-contact.json` targeting the existing `client` slug. It MUST keep the CRM-specific fields (`type`, `industry`, `notes`) authoritative, add the relationship fields (`lifecycleStage`, `segment`, `accountOwner`, `accountStatus`), and MUST NOT create a second register or a new party/customer schema.

@e2e exclude schema-fragment + identity-source change; register.d metadata and mirror flags. Covered by PHPUnit: tests/Unit/Repair/UnifyClientContactIdentityTest.php::testThePassLinksSkipsAndRekeys (identity link and re-key).

#### Scenario: Client identity is sourced from the Nextcloud Contact
@e2e exclude covered by UnifyClientContactIdentityTest::testClientAndContactRequireTheContactsUidAndFlagTheirMirrors (phpunit): in the composed register client requires contactsUid, name, email, phone, address and website carry the denormalised flag, type, industry and notes carry none, and no party, customer or person schema exists; removing a flag fails it. The 'read-only' wording no longer holds for name, email and phone, which a later scenario makes writable and writes back; the test asserts the flag, not readOnly.
- GIVEN the existing `client` schema with `name`, `email`, `phone`, `address`, `website`, `industry`, `contactsUid`
- WHEN the `15-unify-client-contact.json` fragment is loaded
- THEN `contactsUid` MUST be required and reference a Nextcloud addressbook contact
- AND `name`, `email`, `phone`, `address`, `website` MUST carry the `x-pipelinq-denormalised` flag (the contact is authoritative)
- AND `name`, `email` and `phone` MUST be writable, because an edit on the client page is written back to the Nextcloud Contact (`98-party-identity-editable.json` lifts `readOnly` on those three), while `address` and `website` MUST stay read-only mirrors
- AND `type`, `industry`, `notes` MUST remain authoritative CRM fields
- AND no second `client` register and no new party/customer schema MUST exist

#### Scenario: Client gains CRM relationship attributes
@e2e exclude covered by UnifyClientContactIdentityTest::testClientExposesTheAccountRelationshipAttributes (phpunit): the composed client schema exposes lifecycleStage, segment, accountOwner (a user) and accountStatus with active, inactive and blocked. That the relationship schema is unchanged is not asserted here.
- GIVEN a `client` object
- WHEN it is saved after the fragment loads
- THEN it MUST expose `lifecycleStage`, `segment`, `accountOwner`, `accountStatus` as the account/relationship attributes
- AND the pre-existing `relationship` schema (linking `fromContact`/`toContact` by UUID) MUST remain unchanged

### Requirement: REQ-PUCC-002 — The system SHALL key the `contact` person-role record by a Nextcloud Contact and demote its identity fields to denormalised mirrors

The system SHALL make `contactsUid` a REQUIRED property on the existing `contact` schema and SHALL flag `name`, `email`, `phone` as denormalised read-only mirrors sourced from the linked Nextcloud Contact, via the same fragment. It MUST keep `role`, the parent-account link `client`, and the domain flags (`marketingConsent`, `doNotContact`, `verifiedBSN`, `brpPersoonId`, `geheimhouding`) authoritative on `contact`.

@e2e exclude schema-fragment + identity-source change; register.d metadata. Covered by PHPUnit: tests/Unit/Repair/UnifyClientContactIdentityTest.php::testThePassLinksSkipsAndRekeys.

#### Scenario: Contact identity is sourced from the Nextcloud Contact, governance flags stay local
@e2e exclude covered by UnifyClientContactIdentityTest::testClientAndContactRequireTheContactsUidAndFlagTheirMirrors (phpunit): contact requires contactsUid, name, email and phone are flagged as mirrors, and role, client, marketingConsent, doNotContact and verifiedBSN stay unflagged on the contact. brpPersoonId and geheimhouding are not on the contact schema today and are not asserted.
- GIVEN the existing `contact` schema with `name`, `email`, `phone`, `role`, `client`, `marketingConsent`, `verifiedBSN`
- WHEN the fragment is loaded
- THEN `contactsUid` MUST be required and reference a Nextcloud addressbook contact
- AND `name`, `email`, `phone` MUST carry the `x-pipelinq-denormalised` flag and MUST be writable, written back to the Nextcloud Contact (`98-party-identity-editable.json`)
- AND `role`, `client`, `marketingConsent`, `doNotContact` and `verifiedBSN` MUST remain authoritative on `contact`; `brpPersoonId` and `geheimhouding` are not properties of the schema today and are named here only when they are added

### Requirement: REQ-PUCC-003 — The system SHALL link `contactmoment` interactions to the party by `contactsUid`

The system SHALL add a `contactsUid` property to the existing `contactmoment` schema as the canonical party link, while keeping the existing `client` UUID reference as a soft back-reference. It MUST NOT add any person/organisation identity field to `contactmoment` (it remains a pure interaction log of channel/outcome/agent/contactedAt).

@e2e exclude schema-fragment, additive link metadata on the ticket schema. Covered by PHPUnit: tests/Unit/Repair/UnifyClientContactIdentityTest.php::testThePassLinksSkipsAndRekeys (the re-key step).

#### Scenario: Interaction references the party by contactsUid
- GIVEN a `ticket` of type contactmoment (the ticket supertype folds the former `contactmoment` schema in) with `subject`, `channel`, `agent`, `contactedAt`, and a `client` UUID link
- WHEN the fragment is loaded
- THEN `ticket` MUST expose `contactsUid` as the canonical party link
- AND the existing `client` UUID reference MUST remain as a soft back-reference
- AND no `name`/`email`/`phone` identity field MUST be added to `ticket`

### Requirement: REQ-PUCC-004 — The system SHALL reuse the existing contact-sync pattern and keep the Nextcloud Contact authoritative

The system SHALL keep the Nextcloud Contact authoritative for `name`/`email`/`phone`/`address`/`org` and SHALL refresh the pipelinq denormalised mirror fields from it using the EXISTING `ContactVcardService`/`ContactSyncService::syncToContacts()` flow — without adding a new sync service or a new identity key. A user MAY edit `name`, `email` and `phone` on the client or contact edit form; the system SHALL then write the change back to the linked Nextcloud Contact through the same `syncToContacts()` flow (`POST /api/contacts-sync/write-back`), so the contact stays authoritative and the next refresh does not undo the edit. It SHALL resolve/match an existing Nextcloud Contact through the OpenRegister `contacts-actions` integration provider (ADR-019) before creating one, and MUST NOT hard-code a cross-app HTTP call (ADR-022).


#### Scenario: Mirror fields refresh from the authoritative contact
- GIVEN a `client` linked to a Nextcloud Contact by `contactsUid`
- WHEN the contact's name or email changes and the object is synced
- THEN the pipelinq `client.name`/`client.email` mirror MUST be refreshed from the contact via the existing `ContactVcardService`
- AND no new sync service and no new identity key MUST be introduced

#### Scenario: Identity edited on the client page is written back
- GIVEN a `client` linked to a Nextcloud Contact by `contactsUid`
- WHEN a user changes the client's name, email or phone in the edit form and saves
- THEN the client SHALL carry the new value
- AND the system SHALL write it back to the linked Nextcloud Contact

#### Scenario: An existing contact is matched, not duplicated, via the registry
@e2e exclude covered in part by ContactVcardReuseTest::testAMatchingContactIsReusedAndNoDuplicateIsWritten (phpunit): a form whose email matches an addressbook contact reuses its uid and writes no second vCard; the code resolves the match through the contacts manager and not the `contacts-actions` provider, which is not asserted
- GIVEN a `client`/`contact` whose email already matches a Nextcloud addressbook contact
- WHEN the sync resolves its identity
- THEN it MUST resolve that existing contact through the `contacts-actions` integration provider and reuse its `contactsUid`
- AND it MUST NOT create a duplicate contact and MUST NOT issue a hard-coded HTTP call

@e2e exclude covered by IdentityResolverTest::testAnExistingContactIsMatchedAndNeverDuplicated (phpunit): a client whose email matches an addressbook contact takes that contact's UID from the Contacts manager, stores it on the client with its email kept, and the vCard sync that would make a contact is never called; skipping the match makes it fail. The 'no hard-coded HTTP call' clause is not asserted.

### Requirement: REQ-PUCC-005 — The system SHALL migrate existing `client`/`contact` objects to Nextcloud Contacts idempotently and non-destructively

The system SHALL provide an idempotent repair `lib/Repair/UnifyClientContactIdentity.php` that, for each existing `client`/`contact` object, resolves an existing Nextcloud Contact (matching `email` first, then KvK/ORG for `type==organization`) or creates one from the object's existing identity fields, then stores the resulting `contactsUid` on the object. It MUST keep the existing identity fields in place as the initial mirror value (never delete them), MUST NOT overwrite a non-empty `contactsUid`, MUST write one MDM `sourceRecord` (`sourceSystem: pipelinq-identity-unify`) per resolved object, and MUST be safe to re-run and to resume after a partial run.

@e2e exclude data-migration repair — verified by PHPUnit on the repair (idempotency, match-then-create, non-destructive, resumable).

#### Scenario: Migration resolves an existing client to a Nextcloud Contact by email
- GIVEN a `client` with `email` matching a Nextcloud addressbook contact and no `contactsUid`
- WHEN `UnifyClientContactIdentity` runs
- THEN the matched contact's `contactsUid` MUST be stored on the `client`
- AND the existing `name`/`email`/`phone`/`address` fields MUST be preserved as the mirror (nothing deleted)
- AND a `sourceRecord` with `sourceSystem: pipelinq-identity-unify` MUST be written

#### Scenario: Migration matches an organisation client by KvK/ORG when email is absent
- GIVEN a `client` with `type: organization`, no `email`, and a name matching a contact's ORG
- WHEN the repair runs
- THEN it MUST resolve that contact by KvK/ORG and store its `contactsUid`
- AND if no contact matches it MUST create one from the existing identity fields and store the new `contactsUid`

#### Scenario: Migration is idempotent and non-destructive
- GIVEN a `client`/`contact` that already has a `contactsUid`
- WHEN the repair runs again
- THEN it MUST be a no-op for that object (existing `contactsUid` not overwritten)
- AND no identity field MUST be deleted
- AND a partial earlier run MUST be safely resumable

### Requirement: REQ-PUCC-006 — The system SHALL re-key existing `contactmoment` interactions to `contactsUid`

The migration SHALL, for each existing `contactmoment` linked to a `client` by UUID, resolve the `contactsUid` from that client's freshly-set `contactsUid` and store it on `contactmoment.contactsUid`, while leaving `contactmoment.client` untouched.

@e2e exclude data-migration repair — verified by PHPUnit on the re-key step.

#### Scenario: Interaction is re-keyed to the party's contactsUid
- GIVEN a `contactmoment` whose `client` UUID points at a `client` that now has a `contactsUid`
- WHEN the migration runs
- THEN `contactmoment.contactsUid` MUST be set to that client's `contactsUid`
- AND `contactmoment.client` MUST be left untouched as the soft back-reference

### Requirement: REQ-PUCC-007 — The system SHALL keep all three people-surfaces in the navigation with their routes intact

The system SHALL keep the three top-level nav entries `Clients` (order 20), `Contacts` (order 30), and `Contactmomenten` (order 70) in `src/manifest.json`, with routes `/clients`, `/contacts`, `/contactmomenten` unchanged. They are distinct surfaces (relationship/account, contact-person role, interaction log); only the duplicate identity STORAGE is removed, not any nav entry or route.


#### Scenario: No nav entry or route is removed
- GIVEN the pipelinq nav with `Clients`, `Contacts`, `Contactmomenten`
- WHEN this change is applied
- THEN all three nav entries MUST remain present with routes `/clients`, `/contacts`, `/contactmomenten`
- AND each detail page (`/clients/:id`, `/contacts/:id`, `/contactmomenten/:id`) MUST remain routable for deep links

### Requirement: REQ-PUCC-008 — Every client SHALL name the colleague who owns it

The `client` schema SHALL carry `accountOwner`, a Nextcloud user id (`format: user`, declared facetable) holding the colleague responsible for the client (`lib/Settings/register.d/15-unify-client-contact.json`, presented as "The colleague responsible for this client." at form position 8 by `lib/Settings/register.d/99-zz-form-presentation.json`). The create dialog the Clients page opens (`src/manifest.json` page `Clients`, `createModal: ClientCreateDialog`) SHALL offer an "Account owner" user search (`src/views/clients/ClientForm.vue:88-103`) and SHALL default it to the user creating the client (`ClientForm.vue:255`). The client detail page SHALL show the owner with the client's other fields. Ownership is a label for colleagues; it SHALL NOT restrict who may read or edit the client (that is the `crm-access-groups` spec).

#### Scenario: A new client is owned by the person who creates it
- WHEN a user opens Clients, chooses to add a client and saves without touching "Account owner"
- THEN the saved client's `accountOwner` MUST be that user's Nextcloud user id

#### Scenario: A client is handed to a colleague
- WHEN a user picks a colleague in the "Account owner" search of the client form and saves
- THEN the client's `accountOwner` MUST hold that colleague's user id
- AND the client detail page MUST show that colleague as the account owner

#### Scenario: Owning a client does not hide it
- WHEN a client is owned by one colleague and another authenticated user opens the Clients list
- THEN the client MUST still be listed for the other user

### Requirement: Contact and client help text is English source text with a Dutch translation
Every description a contact or client form shows MUST be English source text, with a Dutch translation in `l10n/nl.json`. Engineering rationale MUST live in `x-notes`, which forms do not show. A description the form shows MUST fit inline (120 characters, in both languages), so the form does not cut it at the first sentence.

#### Scenario: The contact create dialog in English
- **GIVEN** a user whose Nextcloud runs in English
- **WHEN** the user opens the contact create dialog
- **THEN** the "BSN verified" and "Confidentiality" fields MUST show English help text in full
- **AND** a user whose Nextcloud runs in Dutch MUST see the Dutch translation
