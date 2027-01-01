---
status: done
---

# Skill-Based Routing Specification

## Purpose

Skill-based routing enables intelligent work distribution by matching requests to agents based on their expertise areas. Skills are defined by admins, assigned to agents via profiles, and matched against request categories to generate advisory routing suggestions. The system is advisory-only (no auto-assignment) to maintain human accountability.

**Standards**: Schema.org (`DefinedTerm` for skills, `Person` for agent profiles)
**Feature tier**: Enterprise

---

## Data Model

### Skill Entity

| Property | Type | Schema.org | Required | Default |
|----------|------|------------|----------|---------|
| `title` | string | `schema:name` | Yes | -- |
| `description` | string | `schema:description` | No | -- |
| `categories` | array of string | `schema:category` | No | [] |
| `isActive` | boolean | -- | No | true |

### Agent Profile Entity

| Property | Type | Schema.org | Required | Default |
|----------|------|------------|----------|---------|
| `userId` | string | -- | Yes | -- |
| `skills` | array of string (UUIDs) | -- | No | [] |
| `maxConcurrent` | integer | -- | No | 10 |
| `isAvailable` | boolean | -- | No | true |

---

## Requirements

### Requirement: Skill Definition Entity [Enterprise]

The system SHALL support defining skills as OpenRegister objects. Skills represent areas of expertise that can be assigned to agents and matched to request categories for routing. Each skill SHALL be stored with `@type` set to `schema:DefinedTerm`.

#### Scenario: Create a skill
@e2e exclude covered by tests/vitest/skillRoutingCreateSkill.spec.js 'saves the skill as an OpenRegister object of the skill schema and lists it as assignable' (vitest), with 'the skill schema is a schema:DefinedTerm with a required title and category list' and 'an agent profile is assigned skills by their object reference': the skills store saves the skill through the object store under the skill schema, which the register maps to schema:DefinedTerm, and lists it among the active skills an agent profile references; and by tests/Unit/Settings/SkillRegisterShapeTest.php::testASkillIsADefinedTermWithATitleAndCategories and ::testAnAgentProfileHoldsTheSkillsAssignedToAUser (phpunit), which read the register file itself: the skill schema declares schema:DefinedTerm with a required title and string categories, and an agent profile holds skills as a list of skill UUIDs.
- **WHEN** an admin creates a skill with title "Vergunningen" and categories ["vergunningen", "omgevingsrecht"]
- **THEN** the system SHALL create an OpenRegister object with `@type` set to `schema:DefinedTerm`
- **THEN** the skill SHALL be available for assignment to users

#### Scenario: List all skills
- **WHEN** an admin views the skill list in admin settings
- **THEN** all skills SHALL be displayed with their title, description, category mappings, and active status

#### Scenario: Update a skill
- **WHEN** an admin updates skill "Vergunningen" to add category "bestemmingsplan"
- **THEN** the updated categories SHALL be persisted
- **THEN** existing agent-skill assignments SHALL remain valid

#### Scenario: Deactivate a skill
@e2e exclude covered by RoutingServiceTest::testADeactivatedSkillIsNotUsedForRouting (phpunit): RoutingService reads skills with an isActive filter, so a deactivated Vergunningen skill routes nobody (noMatch) while the agent profile keeps the skill in its list
- **WHEN** an admin sets skill "Vergunningen" isActive to false
- **THEN** the skill SHALL no longer be used for routing suggestions
- **THEN** existing agent-skill assignments SHALL be preserved but inactive

#### Scenario: Delete a skill
- **WHEN** an admin deletes a skill
- **THEN** the skill object SHALL be removed from OpenRegister
- **THEN** the skill SHALL be removed from all agent skill profiles

---

### Requirement: Agent Skill Profile [Enterprise]

The system SHALL support assigning skills to Nextcloud users. An agent's skill profile is stored as an OpenRegister object linking the user UID to their assigned skills and current workload metadata.

#### Scenario: Assign skills to an agent
@e2e exclude covered by RoutingSuggestionScenarioTest::testAnAgentWithTheAssignedSkillsIsEligibleForRouting (phpunit): an agent profile holding the skill uuids of the category is suggested for a matching request, with the skill title as the match. The admin assigning the skills on a screen is not asserted; the skills array shape is covered by SkillRegisterShapeTest::testAnAgentProfileHoldsTheSkillsAssignedToAUser.
- **WHEN** an admin assigns skills "Vergunningen" and "WMO" to user "jan.devries"
- **THEN** the agent profile SHALL store both skill UUIDs in the `skills` array
- **THEN** "jan.devries" SHALL be eligible for routing of matching requests

#### Scenario: View agent skills
- **WHEN** an admin views agent "jan.devries" skill profile
- **THEN** the system SHALL display all assigned skills with their titles

#### Scenario: Remove a skill from an agent
@e2e exclude covered by RoutingSuggestionScenarioTest::testAnAgentWhoseSkillWasRemovedIsNoLongerSuggested (phpunit): an agent whose skills array no longer holds the category's skill is not suggested, a colleague who still holds it is, and with nobody left the answer is noMatch. The admin removing the skill on a screen is not asserted.
- **WHEN** an admin removes skill "WMO" from "jan.devries"
- **THEN** the `skills` array SHALL be updated to exclude the WMO skill UUID
- **THEN** "jan.devries" SHALL no longer receive routing suggestions for WMO categories

#### Scenario: Set agent availability
@e2e exclude covered by RoutingSuggestionScenarioTest::testAnUnavailableAgentIsExcluded (phpunit): a profile with isAvailable false is never suggested and not counted at capacity; suggesting writes nothing, so existing assignments are untouched
- **WHEN** an admin sets "jan.devries" isAvailable to false
- **THEN** "jan.devries" SHALL be excluded from routing suggestions
- **THEN** existing assignments SHALL remain unchanged

#### Scenario: Set max concurrent items
@e2e exclude covered by RoutingSuggestionScenarioTest::testAnAgentAtCapacityIsExcludedAndCounted (phpunit): jan.devries with maxConcurrent 5 and 5 open items is not suggested and is counted at capacity, while a colleague below the limit is
- **WHEN** an admin sets "jan.devries" maxConcurrent to 5
- **THEN** the routing system SHALL not suggest "jan.devries" when they already have 5 or more open assigned items

---

### Requirement: Skill-Based Routing Suggestion [Enterprise]

The system SHALL suggest agents for assignment based on skill match and current workload when a request or lead is created or its category changes. Routing is advisory (suggestions) rather than mandatory (auto-assignment).

#### Scenario: Suggest agents based on category match
@e2e exclude covered by RoutingSuggestionScenarioTest::testSuggestAgentsBasedOnCategoryMatch (phpunit) and tests/vitest/routingSuggestionPanel.spec.js 'asks for suggestions for this request and lists them' (vitest): only colleagues holding a skill whose categories include vergunningen are suggested, ordered by workload (1 before 3), and the panel lists them
- **WHEN** request "Aanvraag parkeervergunning" with category "vergunningen" is created
- **THEN** the system SHALL display a "Suggested agents" list
- **THEN** agents whose skills include a skill with "vergunningen" in its categories SHALL appear in the list
- **THEN** agents SHALL be sorted by current workload (fewest open items first)

#### Scenario: No matching agents
@e2e exclude covered by tests/vitest/routingSuggestionPanelStates.spec.js 'says when no colleague matches, also for an answer without a list' (vitest): with no matching suggestion the panel shows 'No agents with matching skills'; manual assignment stays on the page's own assignee field, which the panel does not replace, and is not asserted here
- **WHEN** a request has category "niche-topic" and no agents have a matching skill
- **THEN** the system SHALL display "No agents with matching skills"
- **THEN** the system SHALL still allow manual assignment to any agent

#### Scenario: Agent at capacity excluded
@e2e exclude covered by RoutingControllerTest::testGetSuggestionsExcludesAgentsAtCapacity (phpunit): bob at his maxConcurrent is left out of the suggestions and atCapacity answers 1 for the note.
@e2e exclude covered by RoutingSuggestionScenarioTest::testAnAgentAtCapacityIsExcludedAndCounted (phpunit) and tests/vitest/routingSuggestionPanelStates.spec.js 'marks workload at 80% and 50% of capacity, defaulting capacity to 10' (vitest): jan.devries with 5 open items and maxConcurrent 5 is left out and atCapacity is 1; the panel renders the 'matching agent(s) at capacity' note from that count
- **WHEN** agent "jan.devries" has maxConcurrent 5 and currently has 5 open assigned items
- **THEN** "jan.devries" SHALL NOT appear in routing suggestions
- **THEN** a note SHALL indicate "1 matching agent at capacity"

#### Scenario: Unavailable agent excluded
@e2e exclude covered by RoutingControllerTest::testGetSuggestionsExcludesUnavailableAgents (phpunit): with bob's profile isAvailable false the suggestions hold only alice.
@e2e exclude covered by RoutingSuggestionScenarioTest::testAnUnavailableAgentIsExcluded (phpunit): a profile with isAvailable false is never suggested
- **WHEN** agent "jan.devries" has isAvailable set to false
- **THEN** "jan.devries" SHALL NOT appear in routing suggestions

#### Scenario: Accept routing suggestion
@e2e exclude covered by tests/vitest/routingSuggestionSection.spec.js 'writes the chosen colleague into the assignee and keeps the rest of the ticket' (vitest): clicking Assign saves the ticket with assignee set to the suggested colleague's UID (anna), and the row then shows 'Assigned' with no Assign button left
- **WHEN** an agent clicks "Assign" next to a suggested agent in the suggestion list
- **THEN** the item's `assignee` field SHALL be set to the selected agent's UID
- **THEN** the suggestion SHALL show the agent as "Assigned" instead of an Assign button

#### Scenario: Category-less request shows all available agents
- **WHEN** a request has no category set
- **THEN** the system SHALL display all available agents sorted by workload
- **THEN** no skill-match filtering SHALL be applied

---

### Requirement: Workload Calculation [Enterprise]

The system SHALL calculate an agent's current workload as the count of open items (requests with non-terminal status + leads in non-closed stages) assigned to them. This count is used for routing suggestions.

#### Scenario: Count open items for agent
@e2e exclude covered by RoutingServiceWorkloadTest::testGetAgentWorkloadSumsRequestsAndLeads (phpunit): open requests (new, in_progress) plus open leads count; the terminal request and the won lead do not
- **WHEN** "jan.devries" has 3 requests (status: new, in_progress, completed) and 2 leads (stages: Contacted, Won)
- **THEN** the workload count SHALL be 3 (2 open requests + 1 open lead; completed request and Won lead are excluded)

#### Scenario: Workload displayed in routing suggestions
@e2e exclude covered by tests/vitest/routingSuggestionPanelStates.spec.js 'marks workload at 80% and 50% of capacity, defaulting capacity to 10' (vitest): each suggested colleague shows workload/maxConcurrent, e.g. 5/10 items
- **WHEN** routing suggestions are shown for a request
- **THEN** each suggested agent SHALL display their current workload count (e.g., "3/10 items")

---

### Requirement: Default Skills [Enterprise]

The system SHALL create default skills during the repair step to provide an out-of-box experience for Dutch government (KCC) use cases.

#### Scenario: Default skills created on install
@e2e exclude repair step / migration: runs on install or upgrade, not from a page; no browser surface
- **WHEN** the Pipelinq repair step runs and no skills exist
- **THEN** the system SHALL create the following default skills:
  - "Algemene Dienstverlening" with categories ["algemeen"]
  - "Vergunningen" with categories ["vergunningen", "omgevingsrecht"]
  - "Belastingen" with categories ["belastingen"]
  - "WMO / Zorg" with categories ["wmo", "zorg"]
  - "Klachten" with categories ["klachten"]

#### Scenario: Default skills not duplicated
- **WHEN** the repair step runs and skills already exist
- **THEN** the system SHALL NOT create duplicate skills
@e2e exclude covered by DefaultSkillServiceTest::testExistingSkillsAreNotSeededAgain (phpunit): with a skill already in the register saveObject is never called and the skip is logged (mutation-checked on the guard)

---

**Current Implementation Status**

**Implemented:**
- **Skill Definition Entity:** Fully implemented. Skill schema defined in `lib/Settings/pipelinq_register.json` with `@type: schema:DefinedTerm`. CRUD via `src/store/modules/skills.js` Pinia store. Admin UI in `src/components/admin/SkillSettings.vue`.
- **Agent Skill Profile:** Fully implemented. AgentProfile schema in register JSON. CRUD via `src/store/modules/agentProfiles.js`. Admin UI in `src/components/admin/AgentProfileSettings.vue` with skill checkbox assignment.
- **Skill-Based Routing Suggestion:** Implemented in `src/components/RoutingSuggestionPanel.vue`, backed by `RoutingService::findMatchingAgents()`, `filterByCapacity()` and `sortByWorkload()`. Integrated into `RequestDetail.vue`.
- **Workload Calculation:** Implemented in `agentProfiles.js` store via `getWorkload()` method. Counts open requests (non-terminal status) and open leads (status=open).
- **Default Skills:** Created via `DefaultSkillService::createDefaultSkills()` called from repair step. Creates 5 default skills for Dutch government KCC use cases.

### Requirement: Routing suggestion UI — documented operations

The skill-routing suggestion panel implemented in this app MUST provide the operations enumerated in this change's tasks.md (for example `assign`, `category`, `loadSuggestions`, `requestId`, `workloadIcon`, `workloadTitle`). Each listed method realises an observable part of skill-routing suggestion panel and MUST behave as implemented in the current codebase.

**Feature tier**: V1

#### Scenario: Documented operations are available

- GIVEN the frontend component/store is loaded
- WHEN a caller invokes one of the documented operations for skill-routing suggestion panel
- THEN the operation MUST execute and return a result consistent with the current implementation

---

### Requirement: Routing suggestion UI — results derived from current CRM state

Operations for skill-routing suggestion panel MUST read their inputs from the relevant CRM entities/configuration and compute results from that live state (no hard-coded or stubbed responses). Derivations such as formatting, aggregation, filtering and validation MUST reflect the data present at call time.

**Feature tier**: V1

#### Scenario: Results reflect live state

- GIVEN CRM data backing skill-routing suggestion panel
- WHEN a documented operation runs
- THEN its output MUST be derived from that data
- AND it MUST change when the underlying data changes

---

### Requirement: Routing suggestion UI — defensive handling of absent or invalid input

Operations for skill-routing suggestion panel MUST tolerate missing, empty, or malformed input without throwing unhandled errors — returning empty or default results, or surfacing a validation outcome as implemented, rather than crashing the surrounding flow.

**Feature tier**: V1

#### Scenario: Missing input does not crash the flow
@e2e exclude covered by tests/vitest/routingSuggestionPanelStates.spec.js 'says when no colleague matches, also for an answer without a list' and 'treats an answer without a body as no suggestions' (vitest): an answer whose suggestions is not a list, or that has no body, renders the empty state instead of throwing; 'shows an alert when loading fails' covers a failed call.

- GIVEN an operation for skill-routing suggestion panel is called with absent or invalid input
- WHEN it executes
- THEN it MUST return a safe default or a validation result
- AND it MUST NOT raise an unhandled exception

### Requirement: Team today shows each colleague once, by name

`GET /api/routing/team-load` MUST return one row per agent profile user id, the first profile read when there are more. A row's `displayName` MUST be the profile's `displayName`, else the Nextcloud user's display name, else the user id.

#### Scenario: A profile without a display name
@e2e exclude covered by TeamLoadServiceTest::testNameFromTheNextcloudUser (phpunit): a profile for fatma.yildiz without displayName reads as Fatma Yildiz from the Nextcloud user.
- GIVEN an agent profile for user `fatma.yildiz` without `displayName`, and that Nextcloud user is named "Fatma Yildiz"
- WHEN the queue's Team today card reads the team load
- THEN the row reads "Fatma Yildiz"

#### Scenario: Two profiles for one colleague
@e2e exclude covered by TeamLoadServiceTest::testOneRowPerColleague (phpunit): two agent profiles for fatma give one team-load row, carrying the first profile's maxConcurrent 6.
- GIVEN two agent profiles with user id `fatma`
- WHEN the team load is read
- THEN it holds one row for `fatma`, from the first profile

### Requirement: Suggested agents appear only where a ticket can be routed
The ticket page SHALL show the suggested agents section for a ticket that can be routed, and SHALL NOT show it for a contact moment (ticketType `interaction`). A colleague whom the suggestions API refuses (403) SHALL see no suggestions rather than an error.

#### Scenario: A contact moment shows no suggested agents
@e2e exclude covered by tests/vitest/routingSuggestionsVisibility.spec.js 'hides on a contact moment and shows on a request' (vitest): the manifest's routing-suggestions section is not visible for ticketType interaction
- GIVEN a ticket with ticketType `interaction`
- WHEN its page opens
- THEN the Suggested agents section is not rendered

#### Scenario: A request still shows suggested agents
@e2e exclude covered by tests/vitest/routingSuggestionsVisibility.spec.js 'hides on a contact moment and shows on a request' (vitest): the routing-suggestions section is visible for ticketType request
- GIVEN a ticket with ticketType `request`
- WHEN its page opens
- THEN the Suggested agents section is rendered

#### Scenario: A refused colleague sees no error
@e2e exclude covered by tests/vitest/routingSuggestionPanelStates.spec.js 'stays quiet when the colleague may not read the team workload' (vitest): a 403 from the suggestions API shows no alert and the empty state
- GIVEN the suggestions API answers 403
- WHEN the panel loads
- THEN no alert is shown and the panel shows its empty state
