<template>
	<!-- Boards PqAdmin, PqAdminConnections, PqAdminPointOfSale,
	     PqAdminMarketing and PqAdminPortal: the library admin shell draws
	     the title, the path and the Documentatie button, then a tab strip.
	     Algemeen holds the version card and the sections in the board's
	     order; each other tab holds one part of the page. `lazyTabs` mounts
	     only the open tab, so the page no longer fires every section's reads
	     at once. -->
	<CnAdminSettingsShell
		appId="pipelinq"
		appName="Pipelinq"
		look="board"
		:title="pageTitle"
		:breadcrumbs="breadcrumbs"
		:breadcrumbNote="breadcrumbNote"
		docUrl="https://pipelinq.conduction.nl/docs/intro"
		:appVersion="appVersion"
		:versionTitle="t('pipelinq', 'Version Information')"
		:versionDescription="
			t('pipelinq', 'Information about the current Pipelinq installation')
		"
		:versionCardWide="false"
		:showSupport="false"
		:reimportUrl="reimportUrl"
		:showSetup="isAdmin"
		:setupSteps="setupSteps"
		:tabs="adminTabs"
		tabsVariant="underline"
		lazyTabs
		tabInFragment
		@tabChange="onTabChange"
		@reimported="onReimported"
		@reimportError="onReimportError">
		<GeneralTab
			:config="config"
			:isAdmin="isAdmin"
			:isConfigured="isConfigured"
			@configChange="onConfigChange"
			@sectionSaved="onSectionSaved" />

		<template #tab-connections>
			<ConnectionsTab
				:config="config"
				:isAdmin="isAdmin"
				:isConfigured="isConfigured"
				@configChange="onConfigChange"
				@sectionSaved="onSectionSaved" />
		</template>

		<template #tab-integrations>
			<IntegrationsTab />
		</template>

		<template #tab-pos>
			<PosTab
				:config="config"
				:isAdmin="isAdmin"
				:isConfigured="isConfigured"
				@sectionSaved="onSectionSaved" />
		</template>

		<!-- Board PqPointOfSaleCustomerSearch: the till's customer lookup settings. -->
		<template #tab-pos-lookup>
			<PosCustomerSettings v-if="isAdmin && isConfigured" />
		</template>

		<template #tab-marketing>
			<MarketingTab
				:config="config"
				:isAdmin="isAdmin"
				:isConfigured="isConfigured"
				@configChange="onConfigChange"
				@sectionSaved="onSectionSaved" />
		</template>

		<template #tab-portal>
			<!-- Customer portal tenant config, accounts and audit trail
			     (pipelinq#2041). Admin only, like the endpoints it calls. -->
			<PortalSettings v-if="isAdmin && isConfigured" />
		</template>
	</CnAdminSettingsShell>
</template>

<script>
import { CnAdminSettingsShell } from '@conduction/nextcloud-vue'
import { loadState } from '@nextcloud/initial-state'
import { generateUrl } from '@nextcloud/router'
import PortalSettings from '../../components/admin/PortalSettings.vue'
import PosCustomerSettings from '../admin/PosCustomerSettings.vue'
import ConnectionsTab from './tabs/ConnectionsTab.vue'
import GeneralTab from './tabs/GeneralTab.vue'
import IntegrationsTab from './tabs/IntegrationsTab.vue'
import MarketingTab from './tabs/MarketingTab.vue'
import PosTab from './tabs/PosTab.vue'
import manifest from '../../manifest.json'
import { useSettingsStore } from '../../store/modules/settings.js'

/**
 * The admin page's tabs (boards PqAdmin, PqAdminConnections,
 * PqAdminPointOfSale, PqAdminMarketing, PqAdminPortal): the strip label, the
 * page title and the line after the path while the tab is open. The strings
 * are catalogue keys, translated where they are read.
 */
const ADMIN_TABS = [
	{
		id: 'general',
		label: 'General',
		title: 'Pipelinq settings',
		note: 'Set up your Pipelinq installation',
	},
	{
		id: 'connections',
		label: 'Connections',
		title: 'Pipelinq settings',
		note: 'The connections: telephony, messages, xWiki and Shillinq',
	},
	{
		id: 'integrations',
		label: 'Integrations',
		title: 'Pipelinq settings: integrations',
		note: 'Applies to the whole organisation; integriq checks every connection',
	},
	{
		id: 'pos',
		label: 'Point of sale',
		title: 'Pipelinq settings: point of sale',
		note: 'Only when the module is on',
	},
	{
		id: 'pos-lookup',
		label: 'Customer lookup at the till',
		title: 'Pipelinq settings: customer lookup at the till',
		note: 'Administration setting for the point of sale module',
	},
	{
		id: 'marketing',
		label: 'Marketing and data',
		title: 'Pipelinq settings: marketing and data',
		note: 'Marketing, prospects and export',
	},
	{
		id: 'portal',
		label: 'Customer portal',
		title: 'Customer portal',
		note: 'Each portal has its own domain, look and tabs',
	},
]

/**
 * The tab the address names, or Algemeen.
 *
 * The shell keeps the open tab in the fragment (`#<id>`, ADR-004 Settings).
 * A link written before that (`?tab=<id>`, optionally with `#<section>`) is
 * rewritten in place to `#<id>` before the shell reads the address, so old
 * links and the section links in lib/Settings/connections.json still open
 * their tab; the section they named is returned so the page can scroll to it.
 *
 * @return {{tab: string, section: string}} A tab id and a section id ('' for none).
 * @spec openspec/changes/archive/2026-11-29-admin-tab-in-fragment/specs/admin-settings/spec.md#requirement-the-admin-page-splits-into-tabs
 */
function tabFromAddress() {
	const fragment = window.location.hash.replace(/^#/, '')
	if (isAdminTab(fragment)) {
		return { tab: fragment, section: '' }
	}

	const url = new URL(window.location.href)
	const legacy = url.searchParams.get('tab')
	if (!isAdminTab(legacy)) {
		return { tab: ADMIN_TABS[0].id, section: '' }
	}

	url.searchParams.delete('tab')
	url.hash = legacy
	window.history.replaceState(window.history.state, '', url.toString())
	return { tab: legacy, section: fragment }
}

/**
 * Whether an id names one of the admin tabs.
 *
 * @param {string|null} id A candidate tab id.
 * @return {boolean}
 * @spec openspec/changes/archive/2026-11-29-admin-tab-in-fragment/specs/admin-settings/spec.md#requirement-the-admin-page-splits-into-tabs
 */
function isAdminTab(id) {
	return ADMIN_TABS.some((tab) => tab.id === id)
}

/**
 * The Pipelinq admin page: the library admin shell with one component per
 * tab. The page reads the configuration once and hands it to the open tab;
 * a tab hands back what it saved.
 *
 * @spec openspec/changes/archive/2026-11-29-admin-tab-components/specs/admin-settings/spec.md#requirement-the-admin-page-splits-into-tabs
 */
export default {
	name: 'PipelinqAdminSettings',
	components: {
		CnAdminSettingsShell,
		ConnectionsTab,
		GeneralTab,
		IntegrationsTab,
		MarketingTab,
		PortalSettings,
		PosCustomerSettings,
		PosTab,
	},

	data() {
		const address = tabFromAddress()
		return {
			config: {},
			appVersion: loadState('pipelinq', 'version', 'Unknown'),
			// The open tab, read from the fragment the shell writes it to.
			activeTab: address.tab,
			// The section an old `?tab=<id>#<section>` link named, scrolled to once it renders.
			pendingSection: address.section,
			reimportUrl: generateUrl('/apps/pipelinq/api/settings/reimport'),
			// The first-time setup the shell's "Run setup wizard" opens again.
			setupSteps: (manifest.setup && manifest.setup.steps) || [],
			isAdmin: false,
		}
	},

	computed: {
		/**
		 * The tab strip: Algemeen, then one tab per part of the page.
		 *
		 * @return {Array<{id: string, label: string}>}
		 * @spec openspec/changes/admin-settings-tabs/specs/admin-settings/spec.md#requirement-the-admin-page-splits-into-tabs
		 */
		adminTabs() {
			return ADMIN_TABS.map((tab) => ({
				id: tab.id,
				label: t('pipelinq', tab.label),
			}))
		},

		/**
		 * The open tab's entry, Algemeen when the address names none.
		 *
		 * @return {{id: string, label: string, title: string, note: string}}
		 * @spec openspec/changes/admin-settings-tabs/specs/admin-settings/spec.md#requirement-the-admin-page-splits-into-tabs
		 */
		openTab() {
			return (
				ADMIN_TABS.find((tab) => tab.id === this.activeTab) || ADMIN_TABS[0]
			)
		},

		/**
		 * The page title: the board names the open part after a colon.
		 *
		 * @return {string}
		 * @spec openspec/changes/admin-settings-tabs/specs/admin-settings/spec.md#requirement-the-admin-page-splits-into-tabs
		 */
		pageTitle() {
			return t('pipelinq', this.openTab.title)
		},

		/**
		 * The path under the title: the server's administration settings,
		 * the app, then the open tab when it is not Algemeen.
		 *
		 * @return {Array<{label: string, href?: string}>}
		 * @spec openspec/changes/admin-settings-tabs/specs/admin-settings/spec.md#requirement-the-admin-page-splits-into-tabs
		 */
		breadcrumbs() {
			const crumbs = [
				{
					label: t('pipelinq', 'Administration settings'),
					href: generateUrl('/settings/admin'),
				},
				{ label: 'Pipelinq' },
			]
			if (this.openTab !== ADMIN_TABS[0]) {
				crumbs.push({ label: t('pipelinq', this.openTab.label) })
			}
			return crumbs
		},

		/**
		 * The line after the path, saying what the open tab holds.
		 *
		 * @return {string}
		 * @spec openspec/changes/admin-settings-tabs/specs/admin-settings/spec.md#requirement-the-admin-page-splits-into-tabs
		 */
		breadcrumbNote() {
			return t('pipelinq', this.openTab.note)
		},

		/**
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-settings-ui/tasks.md#task-87
		 */
		settingsStore() {
			return useSettingsStore()
		},

		isConfigured() {
			return !!this.config.register
		},
	},

	/**
	 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-settings-ui/tasks.md#task-75
	 */
	async mounted() {
		const data = await this.settingsStore.fetchSettings()
		if (data) {
			this.config = data.config || {}
			this.isAdmin = this.settingsStore.isAdmin
		}

		// The sections render once the configuration is known.
		this.$nextTick(() => this.scrollToPendingSection())
	},

	methods: {
		/**
		 * Scroll to the section an old `?tab=<id>#<section>` link named, once.
		 * A section that is not on the page (not configured, not an admin)
		 * scrolls nowhere and is dropped.
		 *
		 * @return {void}
		 * @spec openspec/changes/archive/2026-11-29-admin-tab-in-fragment/specs/admin-settings/spec.md#requirement-the-admin-page-splits-into-tabs
		 */
		scrollToPendingSection() {
			const id = this.pendingSection
			this.pendingSection = ''
			if (!id) {
				return
			}
			const section = document.getElementById(id)
			if (section && typeof section.scrollIntoView === 'function') {
				section.scrollIntoView({ block: 'start' })
			}
		},

		/**
		 * Follow the shell's tab strip, so the title and the path name the
		 * open tab.
		 *
		 * @param {string} id The id of the opened tab.
		 * @spec openspec/changes/admin-settings-tabs/specs/admin-settings/spec.md#requirement-the-admin-page-splits-into-tabs
		 */
		onTabChange(id) {
			this.activeTab = id
		},

		/**
		 * The shell re-imported the configuration: take the config it returns,
		 * so the sections show what the import wrote.
		 *
		 * @param {object} data The re-import response.
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-settings-ui/tasks.md#task-78
		 */
		onReimported(data) {
			if (data && data.config) {
				this.config = data.config
			}
		},

		/**
		 * The import runs even when a schema is rejected, and the shell then
		 * reports the server's message as an error. Read the config again, so
		 * the sections show what the import did write.
		 *
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-settings-ui/tasks.md#task-78
		 */
		async onReimportError() {
			const data = await this.settingsStore.fetchSettings()
			if (data && data.config) {
				this.config = data.config
			}
		},

		/**
		 * Take the configuration a tab saved, so every tab shows it.
		 *
		 * @param {object} config The configuration the server returned.
		 * @spec openspec/changes/archive/2026-11-29-admin-tab-components/specs/admin-settings/spec.md#requirement-the-admin-page-splits-into-tabs
		 */
		onConfigChange(config) {
			this.config = config || this.config
		},

		/**
		 * Keep the page's config in step with what a declared section saved,
		 * so the register mapping does not write an older value back.
		 *
		 * @param {object} sent What the section sent, by setting key.
		 * @spec openspec/specs/admin-settings/spec.md#requirement-the-admin-forms-are-declared-sections
		 */
		onSectionSaved(sent) {
			this.config = { ...this.config, ...(sent || {}) }
		},
	},
}
</script>
