<!--
  - SPDX-License-Identifier: EUPL-1.2
  - SPDX-FileCopyrightText: 2026 Conduction B.V.
  -
  - CtiSettings is the admin page used to configure the CTI screen-pop /
  - click-to-dial adapter. Reads and writes /api/cti/config.
  -
  - @spec openspec/changes/archive/2026-06-14-cti-screenpop-adapter/tasks.md#task-5.5
  -->
<template>
	<NcSettingsSection
		id="section-cti"
		:name="t('pipelinq', 'CTI integration')"
		:description="
			t(
				'pipelinq',
				'Configure the telephony platform that powers screen-pop and click-to-dial.',
			)
		">
		<!--
		  - `data-testid` on the FORM, not the section: NcSettingsSection's own
		  - classes come from a CSS module in @nextcloud/vue 9, so there is no
		  - stable selector for the section wrapper. This gives the CTI controls a
		  - handle that survives a component major — the sibling CtiEventLog
		  - already does the same with `cti-event-log-table`. It matters here
		  - because the pipelinq admin page renders TWO "Test connection" buttons
		  - (this one and XWiki's), and an unscoped match would let this whole
		  - section disappear while the assertion stayed green on XWiki's button.
		  -->
		<form class="cti-settings" data-testid="cti-settings" @submit.prevent="save">
			<NcSelect
				v-model="config.platform"
				:options="platformOptions"
				:inputLabel="t('pipelinq', 'Platform')"
				label="label"
				:reduce="(o) => o.value" />
			<NcTextField
				v-model="config.api_base_url"
				:label="t('pipelinq', 'API base URL')"
				:placeholder="t('pipelinq', 'https://api.example.com/v2')" />
			<NcSelect
				v-model="config.auth_method"
				:options="authMethodOptions"
				:inputLabel="t('pipelinq', 'Auth method')"
				label="label"
				:reduce="(o) => o.value" />
			<NcTextField
				v-model="config.credentials_ref"
				:label="t('pipelinq', 'OpenConnector credential reference')"
				:placeholder="t('pipelinq', 'Source UUID / slug')" />
			<NcTextField
				v-model="config.default_outbound_caller_id"
				:label="t('pipelinq', 'Default outbound caller ID')"
				:placeholder="t('pipelinq', '+31303033000')" />
			<NcTextField
				v-model.number="config.screen_pop_delay_ms"
				:label="t('pipelinq', 'Screen-pop delay (ms)')"
				type="number"
				min="0"
				max="5000" />
			<NcTextField
				v-model="config.default_country_code"
				:label="t('pipelinq', 'Default country code (ISO-3166)')"
				placeholder="NL" />
			<NcCheckboxRadioSwitch v-model="config.screen_pop_enabled" type="switch">
				{{ t('pipelinq', 'Enable inbound screen-pop') }}
			</NcCheckboxRadioSwitch>
			<NcCheckboxRadioSwitch
				v-model="config.click_to_dial_enabled"
				type="switch">
				{{ t('pipelinq', 'Enable outbound click-to-dial') }}
			</NcCheckboxRadioSwitch>
			<div class="cti-settings__actions">
				<NcButton variant="secondary" :disabled="testing" @click="test">
					{{
						testing
							? t('pipelinq', 'Testing…')
							: t('pipelinq', 'Test connection')
					}}
				</NcButton>
				<NcButton variant="primary" :disabled="saving" @click="save">
					{{ saving ? t('pipelinq', 'Saving…') : t('pipelinq', 'Save') }}
				</NcButton>
			</div>
			<p v-if="status" class="cti-settings__status">
				{{ status }}
			</p>
		</form>
		<!-- The card's foot: board PqAdminConnections draws the webhook log
		     here, inside the CTI card. -->
		<slot />
	</NcSettingsSection>
</template>

<script>
import { showError, showSuccess } from '@nextcloud/dialogs'
import {
	NcButton,
	NcCheckboxRadioSwitch,
	NcSelect,
	NcSettingsSection,
	NcTextField,
} from '@nextcloud/vue'
import { getConfig, testConnection, updateConfig } from '../../services/ctiApi.js'
import { CTI_PLATFORM_LABELS, enumOptions } from '../../utils/enumLabels.js'

export default {
	name: 'CtiSettings',
	components: {
		NcButton,
		NcCheckboxRadioSwitch,
		NcSelect,
		NcSettingsSection,
		NcTextField,
	},

	data() {
		return {
			config: {
				platform: 'callvoip',
				api_base_url: '',
				auth_method: 'webhook-secret',
				credentials_ref: '',
				screen_pop_enabled: true,
				screen_pop_delay_ms: 0,
				click_to_dial_enabled: true,
				default_outbound_caller_id: '',
				default_country_code: 'NL',
			},

			saving: false,
			testing: false,
			status: '',
		}
	},

	computed: {
		platformOptions() {
			return enumOptions(CTI_PLATFORM_LABELS, (text) => t('pipelinq', text))
		},

		authMethodOptions() {
			return [
				{ value: 'basic', label: 'Basic' },
				{ value: 'oauth', label: 'OAuth 2.0' },
				{ value: 'api_key', label: 'API key' },
				{
					value: 'webhook-secret',
					label: t('pipelinq', 'Webhook shared secret'),
				},
			]
		},
	},

	async mounted() {
		try {
			const config = await getConfig()
			this.config = { ...this.config, ...(config || {}) }
		} catch (e) {
			showError(
				t('pipelinq', 'Failed to load CTI config: {error}', {
					error: e.message || 'network error',
				}),
			)
		}
	},

	methods: {
		/**
		 * Save the CTI configuration; a 422 means the server stored nothing.
		 *
		 * @spec openspec/specs/cti-screenpop-adapter/spec.md#requirement-cti-configuration-ui-for-admins-req-cti-010
		 * @return {Promise<void>}
		 */
		async save() {
			this.saving = true
			try {
				const saved = await updateConfig(this.config)
				this.config = { ...this.config, ...saved }
				showSuccess(t('pipelinq', 'CTI configuration saved.'))
			} catch (e) {
				// 422: the server stored nothing (schema check or missing register).
				if (e?.response?.status === 422) {
					showError(
						t(
							'pipelinq',
							'The CTI configuration was not saved. Check that a platform and a valid API base URL are filled in.',
						),
					)
					return
				}
				showError(
					t('pipelinq', 'Failed to save CTI config: {error}', {
						error: e.message || 'network error',
					}),
				)
			} finally {
				this.saving = false
			}
		},

		async test() {
			this.testing = true
			this.status = ''
			try {
				const result = await testConnection()
				if (result.ok) {
					this.status = t('pipelinq', 'Connection OK ({platform})', {
						platform: result.platform,
					})
				} else {
					this.status = t('pipelinq', 'Connection failed: {message}', {
						message: result.message,
					})
				}
			} catch (e) {
				this.status = t('pipelinq', 'Connection test errored: {error}', {
					error: e.message || 'unknown',
				})
			} finally {
				this.testing = false
			}
		},
	},
}
</script>

<style scoped>
/* Board PqAdminConnections: three fields per row, the two switches side
   by side, the buttons left under a rule. */
.cti-settings {
	display: grid;
	grid-template-columns: repeat(3, minmax(0, 1fr));
	gap: 12px 16px;
	align-items: end;
}

.cti-settings__actions,
.cti-settings__status {
	grid-column: 1 / -1;
}

.cti-settings__actions {
	display: flex;
	gap: 12px;
	justify-content: flex-start;
	padding-top: 12px;
	border-top: 1px solid var(--color-border);
}

.cti-settings__status {
	margin-top: 8px;
	font-style: italic;
}
</style>
