# avg-local-surface-retirement Specification

## Purpose

pipelinq keeps no AVG/DSAR case engine of its own. OpenRegister's DSAR case engine (ADR-047 Phase 3) owns the lifecycle. pipelinq's former AVG controllers, services, background jobs, routes and views are gone, and an upgrade unregisters the retired jobs from `oc_jobs`. The BRP surface that has non-AVG consumers is kept. From change avg-consume-or-workflow.

## Requirements

### Requirement: pipelinq removes its local AVG case controllers and routes (BREAKING)
pipelinq SHALL delete its local AVG case-management controllers and their `appinfo/routes.php` entries, because the AVG case workflow is now owned by OpenRegister (ADR-047). **BREAKING**.
The deleted controllers MUST be `AvgBundleController`, `AvgDenialController`, `AvgEvidenceController`, `AvgRedactionController`, `AvgVerzoekController`, `MdmAvgWorkflowController` and `LoyaltyGdprController`, and every one of their route entries in `appinfo/routes.php` MUST be removed. `BrpController` is NOT deleted: the BRP surface has non-AVG consumers and stays. No pipelinq controller MUST persist an `avgVerzoek`/data-subject-request case entity or expose an AVG case API after this change (ADR-047 anti-pattern gate-23).

#### Scenario: The AVG controllers and their routes are gone
@e2e exclude covered by AvgLocalSurfaceRetirementTest::testNoRouteTargetsARetiredAvgCaseController (phpunit): none of the seven retired controller files exists and no route name targets one; mutation: creating AvgVerzoekController.php fails it.
- **WHEN** pipelinq's `lib/Controller/` and `appinfo/routes.php` are inspected after this change
- **THEN** none of the seven named AVG/LoyaltyGdpr controllers MUST exist
- **AND** no route entry MUST target a removed AVG controller (no router 404 / no reflection 500)

#### Scenario: No local AVG case API remains
@e2e exclude covered by AvgLocalSurfaceRetirementTest::testNoRouteTargetsARetiredAvgCaseController (phpunit): no route name in appinfo/routes.php targets avgVerzoek/avgEvidence/avgDenial/avgBundle/avgRedaction/mdmAvgWorkflow/loyaltyGdpr, and none of those controllers exists.
- **WHEN** pipelinq's routes are inspected
- **THEN** no `avgVerzoek`/`avgEvidence`/`avgDenial`/`avgBundle`/`avgRedaction`/`mdmAvgWorkflow` case endpoint MUST be exposed by pipelinq
- **AND** AVG case operations MUST go to OpenRegister's `/api/gdpr/cases/*` surface instead

@e2e An administrator inspecting pipelinq after retirement finds no local AVG case pages or endpoints and reaches the AVG surface only via the OR deep-link.

### Requirement: pipelinq removes its local AVG services (BREAKING)
pipelinq SHALL delete every service under `lib/Service/Avg/`, including `OrGdprBridge`, because the case spine (lifecycle, deadline, evidence, redaction, bundle, denial, retention) is now OR's and the bridge's delegation is superseded by direct OR case consumption. **BREAKING**.
All fifteen `lib/Service/Avg/*.php` services MUST be removed and no pipelinq service MUST re-implement deadline-tracking, evidence collection, denial, redaction, bundling, or retention for data-subject requests (ADR-047 anti-pattern). The NL jurisdiction values these services used to hold MUST now live only in the `dsarPolicyPack` data (ADR-031).

#### Scenario: The lib/Service/Avg directory is removed
@e2e exclude covered by AvgLocalSurfaceRetirementTest::testTheAvgServiceDirectoryIsGone (phpunit): lib/Service/Avg and OrGdprBridge are gone and no class under lib/ declares the Service\Avg namespace.
- **WHEN** pipelinq's `lib/Service/` tree is inspected after this change
- **THEN** the `Avg/` service directory and all fifteen services (including `OrGdprBridge`) MUST be gone
- **AND** no remaining pipelinq service MUST implement an AVG case-workflow engine

#### Scenario: Jurisdiction values are data, not services
@e2e exclude covered in part by AvgLocalSurfaceRetirementTest::testNoAvgJurisdictionValueIsHardCodedInTheApp (phpunit): no class under lib/ declares an AVG, DSAR, GDPR, deadline, denial or response-period constant (the one-off repair MigrateAvgVerzoekenToOrDsar, which translates retired records, is left out); mutation: a DSAR_DEADLINE_DAYS constant in BsnAuditService fails it. That OpenRegister resolves the values from the dsarPolicyPack is OpenRegister's to prove, not this app's.
- **WHEN** pipelinq's code is searched for AVG deadline/denial/retention constants
- **THEN** no such hard-coded jurisdiction value MUST remain in pipelinq code
- **AND** those values MUST be resolved from the `dsarPolicyPack` data

@e2e A reviewer confirms pipelinq's `lib/Service/Avg` is removed and the ADR-022/ADR-047 anti-pattern gate passes.

### Requirement: pipelinq removes its AVG/BRP background jobs and info.xml registrations (BREAKING)
pipelinq SHALL delete its AVG/BRP background jobs and remove their `<background-jobs>` registrations from `appinfo/info.xml`, with a repair path so orphaned `oc_jobs` rows are cleaned. **BREAKING**.
The removed job classes MUST include `AvgDeadlineTrackerJob`, `AvgDpiaPatternDetectionJob`, `AvgRetentionJob`, `BrpHealthCheckJob`, `BrpMonitorJob`, `BrpRetentionJob` (plus the unregistered `AvgCollectEvidenceJob`), their six `<job>` entries in `appinfo/info.xml` MUST be removed, and a repair/upgrade step MUST unregister the removed jobs from `oc_jobs` so the scheduler does not log a missing-class error every tick.

#### Scenario: The AVG/BRP jobs and their registrations are removed
@e2e exclude covered in part by AvgLocalSurfaceRetirementTest::testTheRetiredJobsAreNeitherClassesNorRegistered (phpunit): the class files of the four AVG jobs, BrpHealthCheckJob and BrpMonitorJob are gone, info.xml registers none of them, and every job it registers has its class; mutation: registering BrpMonitorJob fails it. Not covered: BrpRetentionJob, which is still a live registered job and so is not asserted gone.
- **WHEN** pipelinq's `lib/BackgroundJob/` and `appinfo/info.xml` are inspected after this change
- **THEN** the named AVG/BRP job classes MUST be gone and their six `<job>` entries MUST be absent from `info.xml`
- **AND** the scheduler MUST NOT reference a removed AVG/BRP job class

#### Scenario: Orphaned oc_jobs rows are cleaned on upgrade
@e2e exclude covered by AvgLocalSurfaceRetirementTest::testEveryRetiredJobHasARepairStepThatUnregistersIt (phpunit): RemoveRetiredAvgJobs and RemoveBrpMonitorState are registered repair steps and together name all six retired jobs (RemoveRetiredAvgJobsTest proves each is removed from the job list); mutation: dropping AvgCollectEvidenceJob from the step fails it.
- **WHEN** pipelinq is upgraded past this change on an install that had the removed jobs scheduled
- **THEN** a repair/upgrade step MUST unregister the six removed jobs from `oc_jobs`
- **AND** the background-job scheduler MUST NOT emit a missing-class error for them

@e2e After upgrading pipelinq past this change, an administrator sees no AVG/BRP background jobs registered and no missing-class scheduler errors.

### Requirement: pipelinq removes its AVG frontend and corrects the stale menu note (BREAKING)
pipelinq SHALL delete its AVG views and `avgApi.js`, replace the AVG manifest pages with the OR deep-link entry, and correct the stale `_settingsSectionNote`. **BREAKING**.
The removed frontend MUST be `src/views/avg/AvgDashboard.vue`, `src/views/avg/AvgIntakeView.vue`, `src/views/avg/AvgRequestDetail.vue`, and `src/services/avgApi.js`; `src/manifest.d/40-avg-verzoeken.json` MUST no longer declare the internal `AvgRequests`/`AvgIntake`/`AvgRequestDetail` pages; and the `_settingsSectionNote` in `src/menu-layout.json` MUST be corrected to state that pipelinq now consumes OR's AVG/DSAR surface (removing the stale claim that pipelinq cannot cleanly consume it).

#### Scenario: The AVG views and avgApi are removed
@e2e exclude covered by AvgLocalSurfaceRetirementTest::testTheAvgViewsAndApiClientAreGone (phpunit): the three AVG views and src/services/avgApi.js are gone and no manifest file declares AvgRequests/AvgIntake/AvgRequestDetail.
- **WHEN** pipelinq's `src/views/avg/` and `src/services/` are inspected after this change
- **THEN** the three AVG views and `avgApi.js` MUST be gone
- **AND** `src/manifest.d/40-avg-verzoeken.json` MUST NOT declare any internal AVG page component

#### Scenario: The stale settings note is corrected
- **WHEN** `src/menu-layout.json` `_settingsSectionNote` is read after this change
- **THEN** it MUST state that pipelinq consumes OpenRegister's AVG/DSAR surface via a deep-link
- **AND** it MUST NOT claim that pipelinq cannot cleanly consume the OR AVG/DSAR seam

@e2e A reviewer confirms pipelinq's AVG views and avgApi.js are removed and the settings note reflects OR consumption rather than the stale "cannot consume" claim.
