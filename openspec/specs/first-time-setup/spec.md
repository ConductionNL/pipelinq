# first-time-setup Specification

## Purpose
The first-time setup wizard gets a fresh pipelinq install usable in a few steps. Only the reporting currency is required; example data and organisation details are optional choices the administrator can change later. Provisioning the register is a repair action on the admin settings page, integrations are detected from the instance rather than asked for, and the wizard refuses to continue while a required app is missing.

## Requirements

### Requirement: REQ-SETUP-PIP-004 — Optional Provisioning Action

pipelinq SHALL expose a `provision-register` setup action (`POST /apps/pipelinq/api/setup/action/provision-register`, admin-only) that imports the pipelinq register and schemas and (re)creates the default pipelines and skills. The action SHALL be idempotent and SHALL fail with a precondition error when OpenRegister is not installed. The setup wizard SHALL NOT offer it as a step. The pipelinq admin settings page SHALL offer it as a "Provision data" action card.

#### Scenario: Provision on demand after enabling OpenRegister later

- GIVEN an administrator who enabled OpenRegister after pipelinq, on the pipelinq admin settings page
- WHEN the administrator clicks Provision data
- THEN the `provision-register` action SHALL run and its message SHALL show on the card
- AND the pipelinq register, default pipelines and skills SHALL exist
- AND running it again SHALL create no duplicates


#### Scenario: Provision blocked without OpenRegister
@e2e exclude covered by SetupControllerProvisionTest::testProvisioningWithoutOpenRegisterIsAPreconditionFailure (phpunit): without OpenRegister the action answers 412 with the install message and runs no import.


- GIVEN OpenRegister is not installed
- WHEN an administrator runs the `provision-register` action
- THEN the action SHALL return a failure with a message to install OpenRegister first
- AND the app SHALL remain usable, because provisioning gates nothing

#### Scenario: The wizard does not offer provisioning
@e2e exclude covered by setupWizardGating.spec.js::the setup wizard gating offers no step that runs provision-register (vitest): no setup step or setup key names provision-register.

- GIVEN the pipelinq manifest
- WHEN the setup wizard lists its steps
- THEN no step SHALL run `provision-register`


### Requirement: REQ-SETUP-PIP-005 — Optional Organisation Details

pipelinq SHALL offer an optional `organisation` setup step (`config-fields`) that asks, in this order: organisation name, Chamber of Commerce (KvK) number, VAT number, street and number, postcode, city, country, email address, phone number and website. The values SHALL persist as the app-config keys `receipt_company_name`, `receipt_company_kvk`, `receipt_company_vat`, `receipt_company_street`, `receipt_company_postcode`, `receipt_company_city`, `receipt_company_country`, `receipt_company_email`, `receipt_company_phone` and `receipt_company_website`. A receipt SHALL print `receipt_company_address` when it is set, and otherwise the address composed from the street, postcode, city and country. The step SHALL be skippable and SHALL NOT gate the app.

#### Scenario: The organisation step asks for the name first

- GIVEN the organisation step
- WHEN the wizard renders its fields
- THEN the order SHALL be name, KvK number, VAT number, then the address fields, then the contact fields

@e2e exclude the order is the `order` value on each field of the manifest step; the rendering is nextcloud-vue's.

#### Scenario: The receipt address follows the organisation step
@e2e exclude covered by ReceiptCompanyAddressTest::testTheOrganisationStepFieldsComposeTheAddress (phpunit): street, postcode, city and country compose the receipt header address 'Lauriergracht 14h, 1016 RL Amsterdam, Netherlands'.

- GIVEN the administrator filled in street, postcode, city and country and no one-line address
- WHEN a receipt is printed
- THEN its header SHALL show "street, postcode city, country"


#### Scenario: Organisation details persist

- GIVEN an administrator enters an organisation name and VAT number in the `organisation` step
- WHEN the step is advanced
- THEN the `receipt_company_name` and `receipt_company_vat` app-config keys SHALL hold the entered values

### Requirement: REQ-SETUP-PIP-007 — Per-Step Status Reporting

`GET /apps/pipelinq/api/setup/status` SHALL report a `done` flag for exactly the step ids the manifest declares: `welcome`, `demo-data`, `currency`, `organisation` and `done`. Only the `currency` step SHALL determine `completed` and the writing of `setup_completed_version`.

#### Scenario: Status and manifest agree
@e2e exclude covered by SetupControllerStatusContractTest::testStatusReportsExactlyTheManifestSteps (phpunit): the step ids SetupController::status reports equal src/manifest.json's setup step ids

- GIVEN the pipelinq manifest
- WHEN status is requested
- THEN the reported step ids SHALL equal the manifest's step ids


#### Scenario: Optional steps report done without gating

- GIVEN `currency` is set and the optional steps are unset
- WHEN the wizard queries status
- THEN `completed` SHALL be true
- AND the `demo-data` and `organisation` steps' `done` flags SHALL reflect their individual config state

### Requirement: REQ-SETUP-PIP-008 — Optional Demo-Data Seed

The system SHALL provide an idempotent demo-data seed invocable two ways from one write path: an occ command `pipelinq:demo:seed` and the setup wizard's example data step. The seed SHALL create a coherent linked dataset (clients, contacts, leads across pipeline stages, tickets, products, point of sale, bookings and marketing records) such that lists, dashboards and the 360° client view render populated. Seeded objects SHALL be identifiable as demo data, re-running SHALL create no duplicates, and a removal mode SHALL delete exactly the seeded objects.

The setup wizard SHALL offer the example datasets as one choice step of cards. The step SHALL declare `loadAction: load-demo-data`, so each card carries its own Load button. The `load-demo-data` action SHALL accept `{ dataset }` in its body, SHALL refuse a dataset id that is not offered, and SHALL store the pick only after the load succeeded. Without a body it SHALL load the stored pick. Picking a card, "None" included, SHALL answer the step.

The register descriptor (`pipelinq_register.json` and `register.d/*.json`) SHALL carry reference data only. Example records SHALL ship in an on-demand descriptor of type `mock`, imported under the configuration identity `pipelinq.demo`, and never by install, upgrade or the provisioning action.

**Feature tier**: MVP

#### Scenario: A card loads its own dataset

- GIVEN the example data step
- WHEN the administrator clicks Load on the Example data card
- THEN the wizard SHALL post `{ "dataset": "demo" }` to the `load-demo-data` action
- AND the example data SHALL be seeded and the step SHALL report done


#### Scenario: A failed load leaves the step open
@e2e exclude covered by SetupControllerDemoDataTest::testAFailedCardLoadLeavesTheStepOpen (phpunit): when the seed fails the response reports success false with the reason and no configuration value is written; ignoring the failure fails it.

- GIVEN the seed fails
- WHEN the administrator clicks Load
- THEN the failure SHALL be reported and no pick SHALL be stored


#### Scenario: Declining example data means no example data
@e2e exclude covered by RegisterCarriesNoExampleDataTest::testTheRegisterSeedsReferenceDataOnly and testTheExampleDescriptorIsOnDemand (phpunit): every record the register imports belongs to a reference schema, and the example descriptor is a mock OpenRegister never imports by itself.

- GIVEN a clean install
- WHEN the administrator picks "None" at the example data step and completes setup
- AND the register is provisioned, upgraded or re-provisioned
- THEN no example record MUST exist
- AND only the reference records of the register descriptor MUST have been imported


#### Scenario: Seed on a clean install

- GIVEN a clean install with provisioned registers
- WHEN `occ pipelinq:demo:seed` runs, or the administrator loads the example data card in the wizard
- THEN clients, leads, tickets, products, point of sale, booking and marketing records MUST exist, linked so customer-360 and the dashboards render populated
- AND every seeded object MUST be identifiable as demo data

#### Scenario: Idempotent re-run

- GIVEN a completed seed
- WHEN the command runs again
- THEN no duplicate objects MUST be created

#### Scenario: Offered as an optional wizard step

- GIVEN an administrator in the first-time setup wizard
- WHEN the example data step is presented
- THEN its cards' Load buttons MUST invoke the same seeding service as the occ command
- AND picking "None" or leaving the step unanswered MUST NOT block setup completion, which only the currency step decides

#### Scenario: Removal deletes exactly the seed

@e2e exclude removal is an `occ pipelinq:demo:seed --remove` CLI invocation with no HTTP or UI entry point, and running it inside the browser suite would delete the fixture the rest of the run depends on. Asserted by tests/Unit/Service/DemoSeedServiceTest.php and tests/Unit/Service/Demo/DemoRegisterImporterTest.php.

- GIVEN a seeded install with additional real data
- WHEN the removal mode runs
- THEN all seeded objects MUST be deleted and no real object MUST be touched

#### Scenario: Removal also clears what an old register seeded

@e2e exclude same CLI-only reason as above. Asserted by tests/Unit/Service/Demo/DemoRegisterImporterTest.php (testRemoveDeletesOnlyUnchangedExampleRecords).

- GIVEN an install that received example records from an earlier register descriptor
- WHEN `occ pipelinq:demo:seed --remove` runs
- THEN every such record whose schema, slug and name still match the example descriptor MUST be deleted
- AND a record whose name was changed since MUST be kept

### Requirement: REQ-SETUP-PIP-006 — Detected Integrations

pipelinq SHALL NOT ask for a Shillinq or XWiki base URL. It SHALL detect Shillinq as an installed app and SHALL link to it on this server. It SHALL detect XWiki through the XWiki Nextcloud app, or through OpenRegister's `xwiki` integration when OpenRegister and integriq are installed. The admin settings page SHALL show both detections read only. The billing deep link SHALL use the detected Shillinq URL and SHALL be empty when Shillinq is not installed.

#### Scenario: Shillinq is detected
@e2e exclude covered by IntegrationDetectorTest::testAnInstalledShillinqLinksToThisServer and BillingHandoffControllerTest::testAvailabilityDescribesTheCaller (phpunit): an installed Shillinq links to https://<this server>/index.php/apps/shillinq/, and the billing availability answers that link as deepLinkUrl.

- GIVEN Shillinq is installed
- WHEN the billing availability is requested
- THEN `deepLinkUrl` SHALL be this server's `/index.php/apps/shillinq/`


#### Scenario: XWiki through OpenRegister

- GIVEN OpenRegister and integriq are installed and the XWiki app is not
- WHEN the admin settings page loads
- THEN it SHALL say XWiki is connected through OpenRegister and integriq


### Requirement: REQ-SETUP-PIP-009 — Required Apps Gate The Wizard

The manifest `dependencies` SHALL list `openregister` as the only required app; every other entry SHALL be `required: false`. The setup wizard SHALL read that list to refuse to continue while a required app is missing.

#### Scenario: OpenRegister missing

- GIVEN OpenRegister is not installed
- WHEN the setup wizard opens
- THEN it SHALL name OpenRegister as missing and SHALL NOT offer the steps

@e2e exclude the gate is rendered by nextcloud-vue; OpenRegister is always installed on the CI instance.

### Requirement: REQ-SETUP-PIP-010 — A Closed Wizard Stays Closed In Every Browser

The manifest SHALL declare `setup.dismissAction: dismiss-setup`. The `dismiss-setup` setup action (admin-only) SHALL store the current setup version in the app-config key `setup_dismissed_version` and SHALL write no other key. `GET /apps/pipelinq/api/setup/status` SHALL return `dismissed`: the stored version as a number, or `false` when none is stored or the stored value is not a number. The admin settings card "Run the setup wizard again" SHALL open the wizard whatever the status or the browser reports about a close.

#### Scenario: Closing the wizard is recorded on the server
@e2e exclude covered by SetupControllerDismissTest::testTheManifestDismissActionIsAnActionTheControllerAnswers and ::testClosingTheWizardIsRecordedAndReportedAtTheSetupVersion (phpunit): the manifest's setup.dismissAction is answered 200 by the controller, and after dismiss-setup the status reports dismissed equal to version.

- GIVEN an administrator with an open optional setup step
- WHEN they close or finish the setup wizard
- THEN CnAppRoot SHALL post `dismiss-setup`
- AND the status SHALL report `dismissed` equal to `version`


#### Scenario: A fresh browser does not open the wizard again

- GIVEN the wizard was closed in one browser
- WHEN the administrator opens pipelinq in a browser with empty storage
- THEN the setup wizard SHALL NOT open by itself


#### Scenario: Closing overwrites no choice
@e2e exclude covered by SetupControllerDismissTest::testClosingTheWizardOverwritesNoChoice (phpunit): dismiss-setup writes only setup_dismissed_version, leaves the stored dataset and currency as they were and the organisation step still reports done false.

- GIVEN a dataset and a currency are stored and the organisation step is open
- WHEN `dismiss-setup` runs
- THEN only `setup_dismissed_version` SHALL be written
- AND the organisation step SHALL still report `done: false`

@e2e exclude covered by SetupControllerDismissTest::testClosingTheWizardOverwritesNoChoice (phpunit)

#### Scenario: The admin card still opens the wizard

- GIVEN the wizard was closed on the server
- WHEN an administrator clicks "Run the setup wizard again" on the admin page
- THEN the setup wizard SHALL open with the manifest's steps


### Requirement: The setup wizard has the board's seven steps

The first-time setup SHALL run Welcome, Example data, Currency, Organisation, Till, Integrations and Done. The Organisation, Till and Integrations steps SHALL be skippable, mark their fields optional and say that each field is saved as the admin continues.

#### Scenario: PqSetup step 4

- **GIVEN** the admin runs the setup wizard and reaches Organisatie
- **THEN** the stepper reads "stap 4 van 7", every field reads "(optioneel)", and "Deze stap overslaan" moves on to Kassa without saving

### Requirement: REQ-SETUP-PIP-001 — Currency Is The Single Required Setup Choice

pipelinq SHALL declare a `setup` block whose `currency` step is `required: true` and writes an ISO-4217 `currency` app-config key (default `EUR`); all other steps (`register-mapping`, optional actions) SHALL be optional and non-gating.

#### Scenario: App is gated only on currency
@e2e exclude covered by setupWizardGating.spec.js::the setup wizard gating requires the currency step and no other (vitest): currency is the only required step; the other steps are optional.

- **GIVEN** pipelinq is enabled with no `currency` configured
- **WHEN** an admin opens the app
- **THEN** `CnSetupWizard` SHALL gate the shell on the `currency` step only
- **AND** once `currency` is set the app SHALL be usable without further required steps

### Requirement: REQ-SETUP-PIP-002 — Configured Currency Drives Reporting

pipelinq SHALL source the dashboard/report currency from the `currency` app-config value (exposed via initial-state) instead of a hard-coded literal, so commercial `stat`/`chart` widgets format amounts in the chosen currency.

#### Scenario: Dashboard formats amounts in the chosen currency
@e2e exclude covered by tests/vitest/dashboardCurrencyFromConfig.spec.js (vitest, over the manifest the dashboards render from) and tests/vitest/reportingCurrency.spec.js: the setup step stores the `currency` app config, every amount on the commercial and operational dashboards is formatted with `@config.currency` and none with a literal code, and the formatters follow that setting; a literal currency on a dashboard, or another config key in setup, fails the first.

- **GIVEN** an admin set `currency` to a non-EUR value
- **WHEN** the commercial dashboard renders revenue/forecast widgets
- **THEN** the amounts SHALL be formatted in the configured currency

### Requirement: REQ-SETUP-PIP-003 — Setup Status Is Reported For The Wizard

pipelinq SHALL expose `GET /apps/pipelinq/api/setup/status` returning `{ version, completed, steps }` where `currency.done` reflects the `currency` key being set, and SHALL write `setup_completed_version` once the required step is done.

#### Scenario: Completion after currency chosen
@e2e exclude covered by SetupControllerCurrencyTest::testChoosingACurrencyCompletesTheWizard (phpunit): after the currency is saved the status answers completed true with currency done and stores setup_completed_version.

- **GIVEN** `currency` is set
- **WHEN** the wizard re-queries status
- **THEN** `completed` SHALL be true and the wizard SHALL stop gating

### Requirement: The setup wizard opens by itself on the first visit

The system SHALL open the setup wizard when an administrator opens pipelinq while setup was never completed or dismissed.

#### Scenario: First visit after install

- GIVEN a fresh install where setup was never completed or dismissed
- WHEN an administrator opens pipelinq
- THEN the setup wizard opens at its first step without being asked for

### Requirement: The wizard offers the example sets the app ships

The setup status SHALL list every OpenRegister example set the app ships in
`lib/Settings/example-sets` as a dataset choice, after "None" and the app's own
seed. Loading one SHALL install it through OpenRegister's example-set
service (`ExampleSetAdminServiceInterface`, the code path of its admin HTTP path
and its occ command), one install at a time. The pick SHALL be recorded only after the set
loaded. A refused set SHALL write nothing and the response SHALL say why.
Passwords of accounts the set made SHALL be returned once and stored nowhere.
A fresh install SHALL load nothing.

#### Scenario: An admin loads the kvk example set

- **GIVEN** OpenRegister with example-set support is installed
- **WHEN** the admin clicks Load on the card "Example set: Kvk"
- **THEN** the set is installed through OpenRegister
- **AND** the step reports done with `kvk` as the dataset

#### Scenario: A set with an invalid value

- **GIVEN** a set OpenRegister refuses
- **WHEN** the admin loads it
- **THEN** nothing is written, the pick is not recorded and the message names the refusal
