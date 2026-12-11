<!--
  - SPDX-License-Identifier: EUPL-1.2
  - SPDX-FileCopyrightText: 2026 Conduction B.V.
-->
<template>
	<!-- Board PqAdmin, tab Algemeen: the sections in the board's order,
	     after the version card the shell draws. -->
	<!-- Register & Schema Mapping -->
	<CnRegisterMapping
		:name="t('pipelinq', 'Register Configuration')"
		:description="
			t(
				'pipelinq',
				'Map Pipelinq object types to OpenRegister registers and schemas',
			)
		"
		:groups="registerGroups"
		:configuration="config"
		:saving="saving"
		@save="save" />

	<!-- Lead Sources -->
	<TagManager
		v-if="isConfigured"
		:title="t('pipelinq', 'Lead Sources')"
		:tags="leadSourceTags"
		:loading="leadSourcesLoading"
		:addLabel="t('pipelinq', 'Add source')"
		:addPlaceholder="t('pipelinq', 'Enter source name…')"
		:usageCheck="checkLeadSourceUsage"
		:tagLabel="leadSourceLabel"
		@add="addLeadSource"
		@remove="removeLeadSource"
		@rename="renameLeadSource" />

	<!-- Request Channels -->
	<TagManager
		v-if="isConfigured"
		:title="t('pipelinq', 'Request Channels')"
		:tags="requestChannelTags"
		:loading="requestChannelsLoading"
		:addLabel="t('pipelinq', 'Add channel')"
		:addPlaceholder="t('pipelinq', 'Enter channel name…')"
		:usageCheck="checkRequestChannelUsage"
		:tagLabel="requestChannelLabel"
		@add="addRequestChannel"
		@remove="removeRequestChannel"
		@rename="renameRequestChannel" />

	<CnSettingsFieldsSection
		v-if="isAdmin"
		v-bind="sections.leadManagement"
		appId="pipelinq"
		@saved="onSectionSaved" />

	<!-- Score criteria (board PqAdmin, Leadbeheer > Scorecriteria;
	     score-criteria-admin). -->
	<ScoreCriteriaSettings
		v-if="isAdmin"
		:config="config"
		@saved="onSectionSaved" />

	<!-- Team manager groups for My work's team scope (my-work-roadmap REQ-MW-180). -->
	<CnSettingsFieldsSection
		v-if="isAdmin"
		v-bind="sections.myWork"
		appId="pipelinq"
		@saved="onSectionSaved" />

	<!-- Product Categories -->
	<ProductCategoryManager v-if="isConfigured" />

	<!-- Menu structure: simple (default) or full, and the modules
	     (simple-structure-profile). -->
	<MenuStructureSettings v-if="isAdmin" class="cn-settings-section--wide" />

	<!-- Skill Management -->
	<SkillSettings v-if="isConfigured" />

	<!-- Agent Profile Management -->
	<AgentProfileSettings v-if="isConfigured" />
	<!-- Ticket mailboxes: board PqAdmin draws them in Algemeen, after the
	     agent profiles; board PqAdminConnections does not draw them. -->
	<TicketMailboxSettings v-if="isAdmin && isConfigured" />

	<!-- Relationship types (board PqAdmin, Relatietypen;
	     relationship-types-admin). -->
	<RelationshipTypeSettings
		v-if="isAdmin"
		:config="config"
		:usageCheck="checkRelationshipTypeUsage"
		@saved="onSectionSaved" />

	<!-- Custom client fields, written on the client schema (board PqAdmin,
	     Eigen klantvelden; custom-client-fields-admin). -->
	<ClientCustomFieldSettings v-if="isAdmin && isConfigured" />

	<!-- Task templates: OpenRegister record templates of crmTask, offered
	     on the Tasks page's create dialog (board PqAdmin, Taaksjablonen;
	     task-templates-admin). -->
	<TaskTemplateSettings v-if="isAdmin && isConfigured" />

	<!-- Request templates: OpenRegister record templates of ticket, offered
	     on New request (board PqAdmin, Verzoeksjablonen; board PqNewRequest,
	     Sjabloon; request-templates-admin). -->
	<RequestTemplateSettings v-if="isAdmin && isConfigured" />

	<!-- Pipeline Management -->
	<PipelineManager v-if="isConfigured" />

	<!-- Forecast Configuration -->
	<ForecastSettings v-if="isConfigured" />

	<!-- Provisioning is an admin action, never a wizard step
	     (pipelinq-setup-wizard-review). -->
	<CnSettingsFieldsSection
		v-if="isAdmin"
		v-bind="sections.provisionData"
		appId="pipelinq" />


	<!-- Re-import Status -->
	<div v-if="message" class="actions-section">
		<NcNoteCard :type="messageType">
			{{ message }}
		</NcNoteCard>
	</div>
	<!-- Note templates for the Templates button on a note (board PqAdmin,
	     Notitiesjablonen; note-templates-admin). -->
	<NoteTemplateSettings
		v-if="isAdmin"
		:config="config"
		@saved="onSectionSaved" />

	<!-- Accessibility: the last audit, the conformance report and the
	     draft statement (platform-accessibility-statement). -->
	<AccessibilitySettings v-if="isAdmin" />

	<!-- Warning thresholds (board PqAdmin, Waarschuwingsdrempels;
	     pipeline-value-drop-alert). -->
	<CnSettingsFieldsSection
		v-if="isAdmin"
		v-bind="sections.warningThresholds"
		appId="pipelinq"
		@saved="onSectionSaved" />

	<!-- Estimation scales, one active set per scope (board PqAdmin,
	     Schattingsschalen; estimation-scales-admin). -->
	<EstimationScaleSettings v-if="isAdmin && isConfigured" />

	<!-- SLA policies and their history (board PqAdmin, SLA-beleid;
	     sla-policy-admin). -->
	<SlaPolicySettings
		v-if="isAdmin"
		:config="config" />

	<!-- Holidays and own closing days the deadlines skip (board PqAdmin,
	     Feestdagenkalender; holiday-calendar-admin). -->
	<HolidayCalendarSettings
		v-if="isAdmin"
		:config="config"
		@saved="onSectionSaved" />

	<!-- Quotes: number format, validity, default VAT rate, PDF folder
	     (board PqAdmin, Offertes, after Feestdagenkalender and the last
	     section before Support; quote-settings-admin). -->
	<QuoteSettings
		v-if="isAdmin"
		:config="config"
		@saved="onSectionSaved" />

	<!-- The support lines, as the last card across the page. -->
	<NcSettingsSection
		class="cn-settings-section--wide"
		:name="t('pipelinq', 'Support')">
		<p>
			{{ t('pipelinq', 'For support, contact us at') }}
			<a href="mailto:support@conduction.nl">support@conduction.nl</a>
		</p>
		<p>
			{{
				t(
					'pipelinq',
					'For a Service Level Agreement (SLA), contact us at',
				)
			}}
			<a href="mailto:sales@conduction.nl">sales@conduction.nl</a>
		</p>
	</NcSettingsSection>
</template>

<script>
import { CnRegisterMapping, CnSettingsFieldsSection } from '@conduction/nextcloud-vue'
import { generateUrl } from '@nextcloud/router'
import { NcNoteCard, NcSettingsSection } from '@nextcloud/vue'
import AgentProfileSettings from '../../../components/admin/AgentProfileSettings.vue'
import ForecastSettings from '../../../components/admin/ForecastSettings.vue'
import SkillSettings from '../../../components/admin/SkillSettings.vue'
import AccessibilitySettings from '../AccessibilitySettings.vue'
import ClientCustomFieldSettings from '../ClientCustomFieldSettings.vue'
import EstimationScaleSettings from '../EstimationScaleSettings.vue'
import HolidayCalendarSettings from '../HolidayCalendarSettings.vue'
import MenuStructureSettings from '../MenuStructureSettings.vue'
import NoteTemplateSettings from '../NoteTemplateSettings.vue'
import PipelineManager from '../PipelineManager.vue'
import ProductCategoryManager from '../ProductCategoryManager.vue'
import QuoteSettings from '../QuoteSettings.vue'
import RelationshipTypeSettings from '../RelationshipTypeSettings.vue'
import RequestTemplateSettings from '../RequestTemplateSettings.vue'
import ScoreCriteriaSettings from '../ScoreCriteriaSettings.vue'
import SlaPolicySettings from '../SlaPolicySettings.vue'
import TagManager from '../TagManager.vue'
import TaskTemplateSettings from '../TaskTemplateSettings.vue'
import TicketMailboxSettings from '../TicketMailboxSettings.vue'
import { objectTypeGroups, objectTypes } from '../../../config/objectTypes.js'
import { leadSourceLabel } from '../../../services/leadSourceLabels.js'
import { requestChannelLabel } from '../../../services/requestChannelLabels.js'
import { useLeadSourcesStore } from '../../../store/modules/leadSources.js'
import { useObjectStore } from '../../../store/modules/object.js'
import { useRequestChannelsStore } from '../../../store/modules/requestChannels.js'
import { useSettingsStore } from '../../../store/modules/settings.js'
import adminSections from '../adminSections.json'
import adminTab from './adminTab.js'

/**
 * The Algemeen tab of the admin page (board PqAdmin): the register
 * mapping, the lead sources and request channels, the declared sections,
 * the managers and the ticket mailboxes, in the board's order.
 *
 * @spec openspec/changes/archive/2026-11-29-admin-tab-components/specs/admin-settings/spec.md#requirement-the-admin-page-splits-into-tabs
 */
export default {
	name: 'PipelinqAdminGeneralTab',
	components: {
		AccessibilitySettings,
		AgentProfileSettings,
		CnRegisterMapping,
		CnSettingsFieldsSection,
		EstimationScaleSettings,
		ForecastSettings,
		HolidayCalendarSettings,
		MenuStructureSettings,
		NcNoteCard,
		NcSettingsSection,
		PipelineManager,
		ProductCategoryManager,
		NoteTemplateSettings,
		QuoteSettings,
		RelationshipTypeSettings,
		RequestTemplateSettings,
		ClientCustomFieldSettings,
		ScoreCriteriaSettings,
		SkillSettings,
		SlaPolicySettings,
		TagManager,
		TaskTemplateSettings,
		TicketMailboxSettings,
	},

	mixins: [adminTab],

	emits: ['configChange', 'sectionSaved'],

	data() {
		return {
			// The declared settings sections.
			sections: adminSections,
			saving: false,
			message: '',
			messageType: 'success',
		}
	},

	computed: {
		/**
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-settings-ui/tasks.md#task-87
		 */
		settingsStore() {
			return useSettingsStore()
		},

		/**
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-settings-ui/tasks.md#task-74
		 */
		leadSourcesStore() {
			return useLeadSourcesStore()
		},

		/**
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-settings-ui/tasks.md#task-85
		 */
		requestChannelsStore() {
			return useRequestChannelsStore()
		},

		/**
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-settings-ui/tasks.md#task-76
		 */
		objectStore() {
			return useObjectStore()
		},

		/**
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-settings-ui/tasks.md#task-72
		 */
		leadSourceTags() {
			return this.leadSourcesStore.tags
		},

		/**
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-settings-ui/tasks.md#task-73
		 */
		leadSourcesLoading() {
			return this.leadSourcesStore.loading
		},

		/**
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-settings-ui/tasks.md#task-83
		 */
		requestChannelTags() {
			return this.requestChannelsStore.tags
		},

		/**
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-settings-ui/tasks.md#task-84
		 */
		requestChannelsLoading() {
			return this.requestChannelsStore.loading
		},

		/**
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-settings-ui/tasks.md#task-77
		 */
		registerGroups() {
			const types = objectTypes()
			return objectTypeGroups()
				.map((group) => ({
					name: group.name,
					description: group.description,
					registerConfigKey: group.registerConfigKey,
					types: types
						.filter((type) => type.group === group.key)
						.map(({ slug, label, description }) => ({
							slug,
							label,
							description,
						})),
				}))
				.filter((group) => group.types.length > 0)
		},
	},

	watch: {
		isConfigured: {
			immediate: true,
			/**
			 * Read the lead sources and request channels once a register is
			 * mapped: on opening the tab, or when the page's read lands later.
			 *
			 * @param {boolean} configured Whether a register is mapped.
			 * @spec openspec/changes/archive/2026-11-29-admin-tab-components/specs/admin-settings/spec.md#requirement-the-admin-page-splits-into-tabs
			 */
			handler(configured) {
				if (configured) {
					this.leadSourcesStore.fetchSources()
					this.requestChannelsStore.fetchChannels()
				}
			},
		},
	},

	methods: {
		/**
		 * @param {string} name A stored lead source name.
		 * @return {string} Its label, or the name as an admin typed it.
		 * @spec openspec/specs/lead-management/spec.md
		 */
		leadSourceLabel(name) {
			return leadSourceLabel(name)
		},

		/**
		 * @param {string} name A stored request channel name.
		 * @return {string} Its label, or the name as an admin typed it.
		 * @spec openspec/specs/admin-settings/spec.md
		 */
		requestChannelLabel(name) {
			return requestChannelLabel(name)
		},

		/**
		 * Persist the app configuration and hand the saved one to the page.
		 *
		 * @param {object} configuration The full settings payload to save.
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-settings-ui/tasks.md#task-86
		 */
		async save(configuration) {
			this.saving = true
			this.message = ''
			const result = await this.settingsStore.saveSettings(configuration)
			if (result) {
				this.$emit('configChange', this.settingsStore.config || result)
				this.message = t('pipelinq', 'Configuration saved')
				this.messageType = 'success'
			}
			this.saving = false
		},

		/**
		 * @param {string} name The lead source to add.
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-settings-ui/tasks.md#task-67
		 */
		async addLeadSource(name) {
			await this.leadSourcesStore.addSource(name)
		},

		/**
		 * @param {string} id Identifier of the lead source to remove.
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-settings-ui/tasks.md#task-79
		 */
		async removeLeadSource(id) {
			await this.leadSourcesStore.removeSource(id)
		},

		/**
		 * @param {string} id Identifier of the lead source.
		 * @param {string} name The new name.
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-settings-ui/tasks.md#task-81
		 */
		async renameLeadSource(id, name) {
			await this.leadSourcesStore.renameSource(id, name)
		},

		/**
		 * @param {string} name The request channel to add.
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-settings-ui/tasks.md#task-68
		 */
		async addRequestChannel(name) {
			await this.requestChannelsStore.addChannel(name)
		},

		/**
		 * @param {string} id Identifier of the request channel to remove.
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-settings-ui/tasks.md#task-80
		 */
		async removeRequestChannel(id) {
			await this.requestChannelsStore.removeChannel(id)
		},

		/**
		 * @param {string} id Identifier of the request channel.
		 * @param {string} name The new name.
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-settings-ui/tasks.md#task-82
		 */
		async renameRequestChannel(id, name) {
			await this.requestChannelsStore.renameChannel(id, name)
		},

		/**
		 * @param {string} sourceName The lead source to count references for.
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-settings-ui/tasks.md#task-69
		 */
		async checkLeadSourceUsage(sourceName) {
			return this.countObjectsWithField('lead', 'source', sourceName)
		},

		/**
		 * @param {string} channelName The request channel to count references for.
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-settings-ui/tasks.md#task-70
		 */
		async checkRequestChannelUsage(channelName) {
			// A request is a `ticket` narrowed by ticketType (unify-ticket-supertype),
			// so the usage count must exclude complaints and contactmomenten.
			return this.countObjectsWithField('ticket', 'channel', channelName, {
				ticketType: 'request',
			})
		},

		/**
		 * @param {string} type The relationship type identifier to count.
		 * @return {Promise<number>} How many relationships carry it.
		 * @spec openspec/specs/contact-relationship-mapping/spec.md#requirement-relationship-types-v1
		 */
		async checkRelationshipTypeUsage(type) {
			return this.countObjectsWithField('relationship', 'type', type)
		},

		/**
		 * Count objects of `type` whose `field` equals `value`, used to warn
		 * before deleting a value something still references.
		 *
		 * @param {string} type The registered object-type slug.
		 * @param {string} field The property to match on.
		 * @param {string} value The value to match.
		 * @param {object} [extraFilters] Additional query filters, e.g. the
		 *   `ticketType` discriminator needed to narrow the `ticket` supertype
		 *   down to one of its subtypes (unify-ticket-supertype).
		 *
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-settings-ui/tasks.md#task-71
		 */
		async countObjectsWithField(type, field, value, extraFilters = {}) {
			const config = this.objectStore.objectTypeRegistry[type]
			if (!config) return 0
			const extra = Object.entries(extraFilters)
				.map(([k, v]) => `${k}=${encodeURIComponent(v)}&`)
				.join('')
			const url = generateUrl(
				`/apps/openregister/api/objects/${config.register}/${config.schema}?${extra}${field}=${encodeURIComponent(value)}&_limit=1`,
			)
			const response = await fetch(url, {
				headers: {
					'Content-Type': 'application/json',
					requesttoken: OC.requestToken,
					'OCS-APIREQUEST': 'true',
				},
			})
			if (!response.ok) return 0
			const data = await response.json()
			return data.total || 0
		},
	},
}
</script>

<style scoped>
.actions-section {
	margin-top: 16px;
}
</style>
