<!--
  - SPDX-License-Identifier: EUPL-1.2
  - SPDX-FileCopyrightText: 2026 Conduction B.V.
-->
<template>
	<!-- Board PqBeheerKoppelingen: telephony, messages, the background
	     account, the ticket mailbox and routing, xWiki, Shillinq and the
	     call review. -->
	<!-- Telephony and channels: configuration, not an operator surface
	     (nav-ia-cleanup). -->
	<CtiSettings
		v-if="isAdmin && isConfigured"
		class="cn-settings-section--wide" />

	<MessagingSettings v-if="isAdmin && isConfigured" />
	<BackgroundServiceAccountSettings v-if="isAdmin && isConfigured" />
	<TicketMailboxSettings v-if="isAdmin && isConfigured" />
	<RoutingRulesSettings v-if="isAdmin && isConfigured" />

	<!-- xWiki Integration (xwiki-integration) -->
	<NcSettingsSection
		v-if="isAdmin"
		:name="t('pipelinq', 'xWiki integration')"
		:description="
			t(
				'pipelinq',
				'Configure the xWiki knowledge base proxy used by the dashboard widget and the detail sidebar tabs. Pipelinq finds xWiki through the xWiki app or through OpenRegister.',
			)
		">
		<NcNoteCard
			v-if="xwikiStatus"
			:type="xwikiStatus.available ? 'success' : 'warning'">
			<span v-if="xwikiStatus.available">
				{{
					t('pipelinq', 'xWiki reachable at {url}', {
						url: xwikiStatus.baseUrl,
					})
				}}
				<template v-if="xwikiStatus.version">
					({{
						t('pipelinq', 'version {ver}', {
							ver: xwikiStatus.version,
						})
					}})
				</template>
			</span>
			<span v-else>
				{{
					t(
						'pipelinq',
						'xWiki not reachable. Install the xWiki app, or connect xWiki through OpenRegister and integriq.',
					)
				}}
			</span>
		</NcNoteCard>
		<NcNoteCard v-if="!xwikiAppInstalled" type="warning">
			{{
				t(
					'pipelinq',
					'The optional xWiki Nextcloud app is not installed. Pipelinq searches xWiki through OpenRegister instead.',
				)
			}}
		</NcNoteCard>
		<NcTextField
			v-model="xwikiDefaultSpace"
			:label="t('pipelinq', 'Default xWiki space')"
			placeholder="Kennisbank"
			:helperText="
				t(
					'pipelinq',
					'Space name pre-selected by the dashboard widget. Leave empty to search across all spaces.',
				)
			" />
		<NcTextField
			v-model="xwikiCacheTtl"
			type="number"
			:label="t('pipelinq', 'Cache TTL (seconds)')"
			placeholder="300"
			:helperText="
				t(
					'pipelinq',
					'How long search and page results are cached server-side. Default: 300.',
				)
			" />
		<div class="xwiki-actions">
			<NcButton
				variant="primary"
				:disabled="savingXwiki"
				@click="saveXwiki">
				<template #icon>
					<NcLoadingIcon v-if="savingXwiki" :size="16" />
				</template>
				{{ t('pipelinq', 'Save xWiki settings') }}
			</NcButton>
			<NcButton
				variant="secondary"
				:disabled="testingXwiki"
				@click="testXwiki">
				<template #icon>
					<NcLoadingIcon v-if="testingXwiki" :size="16" />
				</template>
				{{ t('pipelinq', 'Test connection') }}
			</NcButton>
		</div>
		<NcNoteCard v-if="xwikiMessage" :type="xwikiMessageType">
			{{ xwikiMessage }}
		</NcNoteCard>
	</NcSettingsSection>

	<!-- Shillinq integration. Nobody types a webhook URL: the hand-offs
	     follow the detected Shillinq app (pipelinq-audit-admin-forms-pos).
	     Without Shillinq, DetectedIntegrations says it is not installed. -->
	<CnSettingsFieldsSection
		v-if="isAdmin && shillinqInstalled"
		v-bind="sections.shillinq"
		appId="pipelinq"
		@saved="onSectionSaved" />

	<!-- Shillinq and XWiki, detected rather than typed. -->
	<DetectedIntegrations v-if="isAdmin" />

	<!-- Call transcription and the call review scorecards (contact-moments-call-review). -->
	<CnSettingsFieldsSection
		v-if="isAdmin"
		v-bind="sections.callReview"
		appId="pipelinq"
		@saved="onSectionSaved" />
	<ScorecardManager v-if="isAdmin && isConfigured" />

	<!-- The CTI webhook log: not on the board, kept after its sections. -->
	<CtiEventLog v-if="isAdmin && isConfigured" />
</template>

<script>
import { CnSettingsFieldsSection } from '@conduction/nextcloud-vue'
import { loadState } from '@nextcloud/initial-state'
import { generateUrl } from '@nextcloud/router'
import {
	NcButton,
	NcLoadingIcon,
	NcNoteCard,
	NcSettingsSection,
	NcTextField,
} from '@nextcloud/vue'
import BackgroundServiceAccountSettings from '../BackgroundServiceAccountSettings.vue'
import CtiEventLog from '../CtiEventLog.vue'
import CtiSettings from '../CtiSettings.vue'
import DetectedIntegrations from '../DetectedIntegrations.vue'
// Configuration surfaces moved off the app nav onto this admin page
// (nav-ia-cleanup): channels and telephony.
import MessagingSettings from '../MessagingSettings.vue'
import RoutingRulesSettings from '../RoutingRulesSettings.vue'
import ScorecardManager from '../ScorecardManager.vue'
import TicketMailboxSettings from '../TicketMailboxSettings.vue'
import { useSettingsStore } from '../../../store/modules/settings.js'
import adminSections from '../adminSections.json'

/**
 * Whether the server detected the Shillinq app (IntegrationDetector).
 *
 * @spec openspec/specs/admin-settings/spec.md#requirement-shillinq-hand-offs-follow-the-detected-app
 * @return {boolean} True when Shillinq is installed.
 */
function shillinqDetected() {
	const detected = loadState('pipelinq', 'detected_integrations', {})
	return detected?.shillinq?.installed === true
}

/**
 * The Koppelingen tab of the admin page (board PqBeheerKoppelingen). It
 * checks xWiki only once it is open and the viewer is an administrator.
 *
 * @spec openspec/changes/archive/2026-11-29-admin-tab-components/specs/admin-settings/spec.md#requirement-the-admin-page-splits-into-tabs
 */
export default {
	name: 'PipelinqAdminConnectionsTab',
	components: {
		BackgroundServiceAccountSettings,
		CnSettingsFieldsSection,
		CtiEventLog,
		CtiSettings,
		DetectedIntegrations,
		MessagingSettings,
		NcButton,
		NcLoadingIcon,
		NcNoteCard,
		NcSettingsSection,
		NcTextField,
		RoutingRulesSettings,
		ScorecardManager,
		TicketMailboxSettings,
	},

	inheritAttrs: false,

	props: {
		/** The app configuration the page read. */
		config: { type: Object, required: true },
		/** Whether the viewer is an administrator. */
		isAdmin: { type: Boolean, default: false },
		/** Whether a register is mapped. */
		isConfigured: { type: Boolean, default: false },
	},

	emits: ['configChange', 'sectionSaved'],

	data() {
		return {
			sections: adminSections,
			// Shillinq is detected, never configured (pipelinq-audit-admin-forms-pos).
			shillinqInstalled: shillinqDetected(),
			// xWiki integration (xwiki-integration): the two fields, edited
			// here and saved with the rest of the configuration.
			xwikiDefaultSpace: this.config.xwiki_default_space || '',
			xwikiCacheTtl: this.config.xwiki_cache_ttl || '',
			savingXwiki: false,
			testingXwiki: false,
			xwikiChecked: false,
			xwikiMessage: '',
			xwikiMessageType: 'success',
			xwikiStatus: null,
			xwikiAppInstalled: true,
		}
	},

	computed: {
		/**
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-settings-ui/tasks.md#task-87
		 */
		settingsStore() {
			return useSettingsStore()
		},
	},

	watch: {
		/**
		 * Probe xWiki once the viewer is known to be an administrator, so the
		 * section shows the reachable / unreachable badge when the tab opens.
		 *
		 * @param {boolean} admin Whether the viewer is an administrator.
		 * @spec openspec/changes/archive/2026-11-29-admin-tab-components/specs/admin-settings/spec.md#requirement-the-admin-page-splits-into-tabs
		 */
		isAdmin: {
			immediate: true,
			handler(admin) {
				if (admin && !this.xwikiChecked) {
					this.xwikiChecked = true
					this.testXwiki()
				}
			},
		},

		/**
		 * Follow a configuration the page read or re-imported.
		 *
		 * @param {object} config The page's configuration.
		 * @spec openspec/changes/archive/2026-11-29-admin-tab-components/specs/admin-settings/spec.md#requirement-the-admin-page-splits-into-tabs
		 */
		config(config) {
			this.xwikiDefaultSpace = config.xwiki_default_space || ''
			this.xwikiCacheTtl = config.xwiki_cache_ttl || ''
		},
	},

	methods: {
		/**
		 * Hand what a declared section saved to the page, so the other
		 * sections do not write an older value back.
		 *
		 * @param {object} sent What the section sent, by setting key.
		 * @spec openspec/specs/admin-settings/spec.md#requirement-the-admin-forms-are-declared-sections
		 */
		onSectionSaved(sent) {
			this.$emit('sectionSaved', sent)
		},

		/**
		 * Persist xWiki integration settings (xwiki-integration).
		 *
		 * @spec openspec/changes/archive/2026-06-14-xwiki-integration/tasks.md#8.1
		 */
		async saveXwiki() {
			this.savingXwiki = true
			this.xwikiMessage = ''
			try {
				const result = await this.settingsStore.saveSettings({
					...this.config,
					xwiki_default_space: String(this.xwikiDefaultSpace || '').trim(),
					xwiki_cache_ttl: String(this.xwikiCacheTtl || 300),
				})
				if (result) {
					this.$emit('configChange', this.settingsStore.config || result)
				}
				this.xwikiMessage = t('pipelinq', 'xWiki settings saved.')
				this.xwikiMessageType = 'success'
				await this.testXwiki()
			} catch (e) {
				this.xwikiMessage =
					e.response?.data?.message
					|| t('pipelinq', 'Failed to save xWiki settings.')
				this.xwikiMessageType = 'error'
			} finally {
				this.savingXwiki = false
			}
		},

		/**
		 * Test the xWiki connection via /api/xwiki/status.
		 *
		 * @spec openspec/changes/archive/2026-06-14-xwiki-integration/tasks.md#8.1
		 */
		async testXwiki() {
			this.testingXwiki = true
			try {
				const response = await fetch(
					generateUrl('/apps/pipelinq/api/xwiki/status'),
					{
						headers: {
							requesttoken:
								typeof OC !== 'undefined' && OC.requestToken
									? OC.requestToken
									: '',
							'OCS-APIREQUEST': 'true',
						},
					},
				)
				const data = await response.json()
				this.xwikiStatus = data
				this.xwikiAppInstalled = data && data.source === 'xwiki-app'
				if (data.available) {
					this.xwikiMessage = t('pipelinq', 'xWiki connection successful.')
					this.xwikiMessageType = 'success'
				} else {
					this.xwikiMessage = t(
						'pipelinq',
						'xWiki not reachable. Install the xWiki app, or connect xWiki through OpenRegister and integriq.',
					)
					this.xwikiMessageType = 'warning'
				}
			} catch (e) {
				this.xwikiMessage =
					e.message
					|| t('pipelinq', 'Failed to reach the xWiki status endpoint.')
				this.xwikiMessageType = 'error'
			} finally {
				this.testingXwiki = false
			}
		},
	},
}
</script>
