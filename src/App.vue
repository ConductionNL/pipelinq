<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- Copyright (C) 2026 Conduction B.V. -->

<!--
 Pipelinq app shell. Mounts CnAppRoot with the bundled manifest and the v2
 kind-tagged registry prop (ADR-036); provides `objectSidebarState` so detail
 pages drive a single host-rendered CnObjectSidebar via the #sidebar slot.
 App.vue renders no CnIndexSidebar itself — CnAppRoot auto-hoists CnIndexPage's
 sidebar, so rendering one here too caused a double sidebar on index pages.

 @spec openspec/changes/archive/2026-05-11-pipelinq-manifest-v1/tasks.md
-->
<template>
	<CnAppRoot
		:aiCompanion="true"
		:supportDialog="supportDialog"
		:manifest="manifest"
		:registry="appRegistry"
		:cellWidgets="cellWidgets"
		:formatters="cellFormatters"
		:pageTypes="pageTypes"
		appId="pipelinq"
		:translate="translateForApp"
		:notificationLabels="notificationLabels"
		:permissions="permissions"
		:persistManifestDelta="persistManifestDelta"
		:requiresApps="[]"
		:userSettingsSections="userSettingsSections">
		<template #sidebar="{ pageSidebarComponent }">
			<!--
				Host-rendered CnObjectSidebar. Detail pages declare their tabs in
				config.sidebar.tabs by component name; sidebarComponents resolves
				those names to the library's integration leaves. Passing `tabs` with
				:use-registry=false puts it in open-enum mode (manifest is the single
				source of truth, avoids the registry-vs-tabs warning).
			-->
			<CnObjectSidebar
				v-if="objectSidebarState.active"
				:title="objectSidebarState.title"
				:subtitle="objectSidebarState.subtitle"
				:objectType="objectSidebarState.objectType"
				:objectId="objectSidebarState.objectId"
				:register="objectSidebarState.register"
				:schema="objectSidebarState.schema"
				:hiddenTabs="objectSidebarState.hiddenTabs"
				:tabs="objectSidebarState.tabs"
				:customComponents="sidebarComponents"
				:useRegistry="false"
				:open="objectSidebarState.open"
				@update:open="objectSidebarState.open = $event" />
			<!-- The manifest page's own sidebar (pages[].sidebarComponent). Passed in
			     as a slot prop because filling this slot suppresses CnAppRoot's
			     fallback, which is what hid the flow sidebar. -->
			<component :is="pageSidebarComponent" v-if="pageSidebarComponent" />
		</template>
		<!-- The app's own sections of the user settings dialog (boards
		     PqPersonal, PqSynchronisation), between Notifications and
		     Credentials. -->
		<template #user-settings-sections>
			<ContactsSyncSettingsSection />
			<EmailCalendarSettingsSection />
			<TimerSettingsSection />
		</template>
	</CnAppRoot>
	<!-- The incoming-call card of board PqIncomingCall. It floats over
	     whichever page the agent is on, and renders nothing at all on an
	     install without a telephony platform. -->
	<IncomingCallCard />
</template>

<script>
import { builtinIntegrations, CnAppRoot } from '@conduction/nextcloud-vue'
import axios from '@nextcloud/axios'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { loadState } from '@nextcloud/initial-state'
import { translate as ncT } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import { computed, defineAsyncComponent, reactive } from 'vue'
import IncomingCallCard from './components/IncomingCallCard.vue'
import LeadCloseDateCell from './views/leads/cells/LeadCloseDateCell.vue'
import LeadProbabilityCell from './views/leads/cells/LeadProbabilityCell.vue'
import LeadScoreCell from './views/leads/cells/LeadScoreCell.vue'
import { createMatchLineFormatter } from './services/bookingFigures.js'
import { createAppFormatters } from './services/cellFormatters.js'
import {
	auditVerdict,
	createConnectionAuditHandlers,
} from './services/connectionAudit.js'
import { createConnectionHandlers } from './services/connectionRegistry.js'
import { notificationLabels as buildNotificationLabels } from './services/notificationLabels.js'
import { createTicketHandlers } from './services/ticketAssign.js'
import { createWalkInHandlers } from './services/walkInQueue.js'
import { useObjectStore } from './store/modules/object.js'

// The app's user-settings sections render only inside the open settings
// dialog (NcDialog draws nothing while closed), so their code loads when a
// user first opens it instead of with every page (PERF-HANDOFF).
const ContactsSyncSettingsSection = defineAsyncComponent(
	() => import('./components/settings/ContactsSyncSettingsSection.vue'),
)
const EmailCalendarSettingsSection = defineAsyncComponent(
	() => import('./components/settings/EmailCalendarSettingsSection.vue'),
)
const TimerSettingsSection = defineAsyncComponent(
	() => import('./components/settings/TimerSettingsSection.vue'),
)

/**
 * The object sidebar, loaded the first time a detail page opens it.
 *
 * A static import from the library's index put the sidebar and everything
 * its tabs need (files browser with webdav, notes with the rich text box and
 * the emoji data, audit trail, ...) in the first bundle of every page, though
 * it only renders while `objectSidebarState.active`. CnAppRoot already loads
 * this same module on demand for its own fallback sidebar, so both share one
 * chunk.
 *
 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-app-shell/tasks.md#task-3
 */
const CnObjectSidebar = defineAsyncComponent(() =>
	import('@conduction/nextcloud-vue/dist/esm/components/CnObjectSidebar/CnObjectSidebar.vue.js').then(
		(m) => m.default,
	),
)

export default {
	name: 'App',

	components: {
		CnAppRoot,
		CnObjectSidebar,
		ContactsSyncSettingsSection,
		EmailCalendarSettingsSection,
		TimerSettingsSection,
		IncomingCallCard,
	},

	/**
	 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-app-shell/tasks.md#task-3
	 */
	provide() {
		return {
			// Channel for CnDetailPage → host-rendered CnObjectSidebar.
			// `reactive()` (Vue 3's replacement for `Vue.observable`) makes the
			// plain object reactive, so injected consumers track its mutations.
			objectSidebarState: this.objectSidebarState,
			// Legacy channel — kept so bespoke index views (CnIndexPage
			// wrappers) continue to inject it.
			sidebarState: this.sidebarState,
			// The manifest's look for what renders beside CnAppRoot (the
			// incoming-call card and its dialogs); CnAppRoot provides its own
			// to everything inside it.
			cnLook: computed(() =>
				this.manifest?.look === 'board' ? 'board' : 'nextcloud',
			),
		}
	},

	props: {
		/**
		 * Manifest object — passed from main.js bootstrap. CnAppRoot reads
		 * `manifest.dependencies` for the dependency-check phase and
		 * `manifest.menu` for the default CnAppNav.
		 */
		manifest: {
			type: Object,
			required: true,
		},

		/**
		 * V2 component registry (ADR-036) — maps string keys from
		 * `manifest.pages[].component` to `{ kind, component }` entries.
		 * Page components use `kind: "page"`; dashboard widget/header
		 * overrides use `kind: "widget"`. Passed through to CnAppRoot for
		 * v2 renderer resolution. See nextcloud-vue#458 and openregister#1988.
		 */
		registry: {
			type: Object,
			default: () => ({}),
		},

		/**
		 * Page-type registry — `{ index, detail, dashboard, settings, ... }`.
		 * Wired through to descendant `CnPageRenderer` instances via
		 * provide/inject.
		 */
		pageTypes: {
			type: Object,
			default: null,
		},
	},

	data() {
		return {
			// The first-open support note ("Steun Pipelinq"): off for the whole
			// install when the app setting `show_support_note` is `false`
			// (DashboardController), as a demo or a paying customer sets it.
			supportDialog:
				loadState('pipelinq', 'show_support_note', true) !== false,

			objectSidebarState: reactive({
				active: false,
				open: true,
				objectType: '',
				objectId: '',
				title: '',
				subtitle: '',
				register: '',
				schema: '',
				hiddenTabs: [],
				tabs: undefined,
			}),

			// Legacy channel for bespoke index views.
			sidebarState: reactive({
				active: false,
				open: true,
				schema: null,
				visibleColumns: null,
				searchValue: '',
				activeFilters: {},
				facetData: {},
				onSearch: null,
				onColumnsChange: null,
				onFilterChange: null,
			}),
		}
	},

	computed: {
		/**
		 * Order of the user settings dialog: Notifications, the app's own
		 * sections, Credentials, the tour, then the library's other sections.
		 *
		 * @return {Array<string>}
		 * @spec openspec/specs/email-calendar-sync/spec.md
		 */
		userSettingsSections() {
			return [
				'notifications',
				'app',
				'credentials',
				'walkthrough',
				'views',
				'integrations',
			]
		},

		/**
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-app-shell/tasks.md#task-2
		 */
		permissions() {
			return window.OC?.currentUser?.permissions ?? []
		},

		/**
		 * Cell-formatter registry for CnAppRoot, keyed by the `formatter` id a
		 * manifest column (or a data widget override) references.
		 * `objectCurrency` shows an amount in the row's own currency, or the
		 * reporting currency; the `booking*Name` formatters show names, not ids.
		 *
		 * @return {Record<string, (value: unknown) => string>}
		 * @spec openspec/specs/commercial-dashboard/spec.md
		 */
		cellFormatters() {
			// `auditVerdict` prints the connection audit's follow answers.
			const formatters = {
				...createAppFormatters(useObjectStore()),
				auditVerdict,
			}
			// The services list's match line (services-and-resources-at-a-glance).
			formatters.serviceMatchLine = createMatchLineFormatter()
			return formatters
		},

		/**
		 * Labels for pipelinq's notification rules, keyed `<schema>.<rule>`.
		 * The notification pane in the user settings shows them instead of
		 * the rule keys (`newLead`, `clientUpdated`).
		 *
		 * @return {Record<string, string>}
		 * @spec openspec/specs/notifications/spec.md
		 */
		notificationLabels() {
			return buildNotificationLabels(ncT)
		},

		/**
		 * Cell-widget registry for CnAppRoot, keyed by the `widget` id a
		 * manifest column references (ADR-036).
		 *
		 * @return {Record<string, object>}
		 * @spec openspec/specs/customer-360/spec.md
		 * @spec openspec/specs/lead-scoring-win-probability/spec.md#requirement-win-probability-is-surfaced-on-the-pipeline-list-and-deal-detail
		 * @spec openspec/specs/lead-management/spec.md#requirement-the-lead-list-shows-and-sorts-by-score-req-lscore-001
		 */
		cellWidgets() {
			return {
				'lead-close-date': LeadCloseDateCell,
				'lead-probability': LeadProbabilityCell,
				'lead-score': LeadScoreCell,
			}
		},

		/**
		 * The v2 registry plus the Integrations page's Add integration handler,
		 * which leaves this app for integriq's Connections overview, registered
		 * as a `kind: 'handler'` entry.
		 *
		 * @return {Record<string, object>}
		 * @spec openspec/changes/archive/2026-11-28-adopt-connection-registry/specs/admin-settings/spec.md#requirement-req-as-131-an-admin-reads-pipelinqs-connections-on-an-integrations-page-over-integriqs-registry
		 */
		appRegistry() {
			const handlers = {
				...createConnectionHandlers({
					generateUrl,
					assign: (url) => window.location.assign(url),
				}),

				// Check again on the connection audit (board PqConnectionCheck).
				...createConnectionAuditHandlers({
					generateUrl,
					http: axios,
					showSuccess,
					showError,
					translate: ncT,
				}),

				// "Assign to me" on the Queue rows (detail-pages-read-at-a-glance).
				...createTicketHandlers({
					generateUrl,
					http: axios,
					router: this.$router,
					showSuccess,
					showError,
					translate: ncT,
				}),

				// The walk-in queue's call, help and left actions (PqWalkIn).
				...createWalkInHandlers({
					generateUrl,
					http: axios,
					showSuccess,
					showError,
					translate: ncT,
				}),
			}
			const entries = {}
			for (const [name, handler] of Object.entries(handlers)) {
				entries[name] = { kind: 'handler', handler }
			}
			return { ...this.registry, ...entries }
		},

		/**
		 * Component registry for the host CnObjectSidebar, keyed by component
		 * name. Maps the library's integration tab/widget leaves so manifest
		 * `sidebar.tabs[].component` strings resolve.
		 *
		 * @return {Record<string, object>}
		 */
		sidebarComponents() {
			const map = {}
			for (const i of builtinIntegrations) {
				if (i.tab && i.tab.name) map[i.tab.name] = i.tab
				if (i.widget && i.widget.name) map[i.widget.name] = i.widget
			}
			return map
		},
	},

	methods: {
		/**
		 * Persist an in-app manifest edit (ADR-041). Called by CnAppRoot's editor
		 * on Save with the minimal delta; PUTs it to buildiq's app-override
		 * store so the edit survives reload (loaded back in main.js bootstrap).
		 *
		 * @param {object} delta The minimal manifest delta from the editor.
		 * @return {Promise<void>}
		 *
		 * @spec exclude Bug fix pointing the PUT at buildiq's current app id; the
		 *               delta contract is owned by buildiq's
		 *               layered-versioned-app-deltas specs.
		 */
		async persistManifestDelta(delta) {
			await axios.put(
				generateUrl('/apps/buildiq/api/app-overrides/pipelinq'),
				delta,
			)
		},

		/**
		 * Translate function passed down to CnAppRoot / CnAppNav /
		 * CnPageRenderer. Closes over the Nextcloud `translate` import
		 * so the lib never has to know our app id.
		 *
		 * @param {string} key Translation key.
		 * @return {string} Translated string (or the key on miss).
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-app-shell/tasks.md#task-4
		 */
		translateForApp(key) {
			return ncT('pipelinq', key)
		},
	},
}
</script>
