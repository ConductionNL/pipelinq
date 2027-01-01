<!--
  - SPDX-License-Identifier: EUPL-1.2
  - SPDX-FileCopyrightText: 2024 Conduction B.V.
-->
<template>
	<CnDetailPage
		:title="
			isEdit
				? t('pipelinq', 'Edit destination')
				: t('pipelinq', 'New export destination')
		"
		:loading="loading"
		@back="goBack">
		<CnDetailCard :title="t('pipelinq', 'Destination')">
			<div class="export-form">
				<NcTextField v-model="model.name" :label="t('pipelinq', 'Name')" />
				<NcSelect
					:modelValue="selectedType"
					:options="typeOptions"
					:inputLabel="t('pipelinq', 'Type')"
					:placeholder="t('pipelinq', 'Choose a destination type…')"
					label="label"
					:clearable="false"
					@update:modelValue="(o) => (model.type = o ? o.id : '')" />
				<template v-if="model.type !== 'mail'">
					<NcTextField
						v-model="model.connectorSourceId"
						:label="t('pipelinq', 'OpenConnector source ID')"
						:helperText="
							t(
								'pipelinq',
								'The OpenConnector source that holds the warehouse credentials',
							)
						" />
					<NcTextField
						v-model="model.pathTemplate"
						:label="t('pipelinq', 'Path template')"
						placeholder="exports/{schema}/{partition}" />
					<NcSelect
						:modelValue="selectedCompression"
						:options="compressionOptions"
						:inputLabel="t('pipelinq', 'Compression')"
						label="label"
						:clearable="false"
						@update:modelValue="
							(o) => (model.compression = o ? o.id : 'none')
						" />
					<NcTextField
						v-model="model.namingConvention"
						:label="t('pipelinq', 'Naming convention')"
						placeholder="{schema}_{run_id}_{timestamp}" />
					<NcCheckboxRadioSwitch
						v-model="model.encryptionEnabled"
						type="switch">
						{{ t('pipelinq', 'Encryption at rest') }}
					</NcCheckboxRadioSwitch>
					<NcCheckboxRadioSwitch v-model="model.ownSystem" type="switch">
						{{ t('pipelinq', "Municipality's own system") }}
					</NcCheckboxRadioSwitch>
					<p class="export-form__hint">
						{{
							t(
								'pipelinq',
								"On when this destination is the municipality's own system. Contacts shielded from third parties by a BRP opt-out are then exported to it; otherwise they are withheld and the attempt is logged.",
							)
						}}
					</p>
				</template>
				<p v-else class="export-form__hint">
					{{
						t(
							'pipelinq',
							'A mailed report goes to the recipients chosen on its export job.',
						)
					}}
				</p>
			</div>

			<template #actions>
				<ExportFormActions
					:testLabel="isEdit ? t('pipelinq', 'Test connection') : ''"
					:busy="busy"
					:missingRequired="!model.name"
					@test="testConnection"
					@save="save"
					@cancel="goBack" />
			</template>
		</CnDetailCard>
	</CnDetailPage>
</template>

<script>
import { CnDetailCard, CnDetailPage } from '@conduction/nextcloud-vue'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { NcCheckboxRadioSwitch, NcSelect, NcTextField } from '@nextcloud/vue'
import ExportFormActions from '../../components/export/ExportFormActions.vue'
import { exportApi } from '../../services/exportApi.js'
import { useObjectStore } from '../../store/modules/object.js'

const TYPES = [
	's3',
	'azure',
	'gcs',
	'bigquery',
	'snowflake',
	'sftp',
	'postgres',
	'mail',
]
const COMPRESSIONS = ['none', 'gzip', 'snappy', 'zstd']

/**
 * The fields of a destination that is not saved yet.
 */
const NEW_DESTINATION = Object.freeze({
	name: '',
	type: 's3',
	connectorSourceId: '',
	pathTemplate: '',
	compression: 'none',
	namingConvention: '',
	encryptionEnabled: false,
	ownSystem: false,
})

export default {
	name: 'ExportDestinationForm',
	components: {
		NcTextField,
		NcSelect,
		NcCheckboxRadioSwitch,
		CnDetailPage,
		CnDetailCard,
		ExportFormActions,
	},

	props: {
		exportDestinationId: {
			type: String,
			default: null,
		},

		id: {
			type: String,
			default: null,
		},
	},

	setup() {
		return { objectStore: useObjectStore() }
	},

	data() {
		return {
			loading: false,
			busy: false,
			model: { ...NEW_DESTINATION },
		}
	},

	computed: {
		/**
		 * The resolved destination id from either prop name.
		 *
		 * @return {string|null} The destination UUID.
		 */
		destinationId() {
			return (
				this.exportDestinationId
				|| this.id
				|| this.$route?.params?.id
				|| null
			)
		},

		/**
		 * Whether the form is editing an existing destination.
		 *
		 * @return {boolean} True when editing.
		 */
		isEdit() {
			return !!this.destinationId
		},

		/**
		 * Destination type options.
		 *
		 * @return {Array<object>} The options.
		 */
		typeOptions() {
			return TYPES.map((id) => ({ id, label: id }))
		},

		/**
		 * The selected type option.
		 *
		 * @return {object|null} The option.
		 */
		selectedType() {
			return this.typeOptions.find((o) => o.id === this.model.type) || null
		},

		/**
		 * Compression options.
		 *
		 * @return {Array<object>} The options.
		 */
		compressionOptions() {
			return COMPRESSIONS.map((id) => ({ id, label: id }))
		},

		/**
		 * The selected compression option.
		 *
		 * @return {object|null} The option.
		 */
		selectedCompression() {
			return (
				this.compressionOptions.find((o) => o.id === this.model.compression)
				|| null
			)
		},
	},

	async mounted() {
		if (this.isEdit) {
			await this.load()
		}
	},

	methods: {
		/**
		 * Load the destination for editing.
		 *
		 * @spec openspec/specs/bi-export-and-data-warehouse-sink/spec.md#requirement-destination-configuration-and-validation-req-bie-001
		 */
		async load() {
			this.loading = true
			try {
				const existing = await this.objectStore.fetchObject(
					'exportDestination',
					this.destinationId,
				)
				if (existing) {
					this.model = { ...this.model, ...existing }
				}
			} catch {
				showError(this.t('pipelinq', 'Could not load the destination'))
			} finally {
				this.loading = false
			}
		},

		/**
		 * Persist the destination via the shared object store.
		 *
		 * @spec openspec/specs/bi-export-and-data-warehouse-sink/spec.md#requirement-destination-configuration-and-validation-req-bie-001
		 */
		async save() {
			this.busy = true
			try {
				const payload = { ...this.model }
				if (this.isEdit) {
					payload.id = this.destinationId
				}
				await this.objectStore.saveObject('exportDestination', payload)
				showSuccess(this.t('pipelinq', 'Destination saved'))
				this.$router.push({ name: 'ExportDestinations' })
			} catch {
				showError(this.t('pipelinq', 'Could not save the destination'))
			} finally {
				this.busy = false
			}
		},

		/**
		 * Test connectivity to the (saved) destination.
		 *
		 * @spec openspec/specs/bi-export-and-data-warehouse-sink/spec.md#requirement-destination-configuration-and-validation-req-bie-001
		 */
		async testConnection() {
			this.busy = true
			try {
				const result = await exportApi.testDestination(this.destinationId)
				if (result.valid) {
					showSuccess(this.t('pipelinq', 'Connection valid'))
				} else {
					showError(this.t('pipelinq', 'Connection failed'))
				}
			} catch {
				showError(this.t('pipelinq', 'Connection test failed'))
			} finally {
				this.busy = false
			}
		},

		/**
		 * Navigate back to the destination list.
		 */
		goBack() {
			this.$router.push({ name: 'ExportDestinations' })
		},
	},
}
</script>

<style scoped>
.export-form__hint {
	color: var(--color-text-maxcontrast);
}

.export-form {
	display: flex;
	flex-direction: column;
	gap: 12px;
	max-width: 560px;
}
</style>
