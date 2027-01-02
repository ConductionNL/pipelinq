<!--
  - SPDX-License-Identifier: EUPL-1.2
  - SPDX-FileCopyrightText: 2026 Conduction B.V.
-->
<template>
	<!-- Board PqAdmin, Algemeen, section Offertes: number format with the
	     next number under it, days valid, default VAT rate, PDF folder,
	     and one save button. -->
	<CnSettingsSection
		class="quote-settings"
		:name="t('pipelinq', 'Quotes')"
		:description="
			t(
				'pipelinq',
				'How a quote is numbered, how long it is valid and where the PDF goes.',
			)
		">
		<div class="quote-settings__grid">
			<div class="quote-settings__field">
				<NcTextField
					v-model="form.format"
					data-testid="quote-settings-format"
					:label="t('pipelinq', 'Number format')"
					:error="!!problems.format"
					:helperText="
						problems.format
							? problemText(problems.format)
							: t('pipelinq', 'Next: {number}', { number: nextNumber })
					" />
			</div>
			<div class="quote-settings__field">
				<NcTextField
					v-model="form.days"
					data-testid="quote-settings-days"
					type="number"
					min="1"
					max="365"
					:label="t('pipelinq', 'Valid (days)')"
					:error="!!problems.days"
					:helperText="problems.days ? problemText(problems.days) : ''" />
			</div>
			<div class="quote-settings__field">
				<NcSelect
					v-model="form.vatClass"
					data-testid="quote-settings-vat"
					:inputLabel="t('pipelinq', 'Default VAT rate')"
					:options="vatOptions"
					:reduce="(option) => option.id"
					label="label"
					:clearable="false" />
			</div>
			<div class="quote-settings__field">
				<NcTextField
					v-model="form.folder"
					data-testid="quote-settings-folder"
					:label="t('pipelinq', 'PDF folder')"
					:placeholder="t('pipelinq', '/Pipelinq/Quotes/{jaar}')"
					:error="!!problems.folder"
					:helperText="
						problems.folder ? problemText(problems.folder) : ''
					" />
			</div>
		</div>

		<NcNoteCard v-if="error || saved" :type="error ? 'error' : 'success'">
			{{ error || t('pipelinq', 'Quote settings saved.') }}
		</NcNoteCard>

		<div class="quote-settings__actions">
			<NcButton
				variant="primary"
				data-testid="quote-settings-save"
				:disabled="saving || hasProblem"
				@click="save">
				{{ t('pipelinq', 'Save quote settings') }}
			</NcButton>
		</div>
	</CnSettingsSection>
</template>

<script>
import { CnSettingsSection } from '@conduction/nextcloud-vue'
import { NcButton, NcNoteCard, NcSelect, NcTextField } from '@nextcloud/vue'
import {
	daysProblem,
	FOLDER_KEY,
	folderProblem,
	FORMAT_KEY,
	formatProblem,
	formatQuoteNumber,
	quoteSettingsOf,
	VALID_DAYS_KEY,
	VAT_CLASS_KEY,
	VAT_CLASSES,
} from '../../services/quoteSettings.js'
import { useSettingsStore } from '../../store/modules/settings.js'

/** The Dutch rates, used when the admin set none (Kassa > BTW-tarieven). */
const DEFAULT_RATES = Object.freeze({ high: 21, low: 9, exempt: 0 })

/**
 * The quote settings an admin sets (board PqAdmin, Offertes): four app-config
 * values, saved together.
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-an-admin-sets-how-quotes-are-numbered-how-long-they-hold-their-default-vat-rate-and-where-the-pdf-goes-req-qset-001
 */
export default {
	name: 'QuoteSettings',
	components: {
		CnSettingsSection,
		NcButton,
		NcNoteCard,
		NcSelect,
		NcTextField,
	},

	props: {
		/** The app configuration the page read. */
		config: { type: Object, default: () => ({}) },
	},

	emits: ['saved'],

	data() {
		const settings = quoteSettingsOf(this.config)
		return {
			form: {
				format: settings.format,
				days: settings.days,
				vatClass: settings.vatClass,
				folder: settings.folder,
			},

			nextSequence: settings.nextSequence,
			saving: false,
			saved: false,
			error: '',
		}
	},

	computed: {
		/**
		 * The problem with each field, untranslated ('' when none).
		 *
		 * @return {{format: string, days: string, folder: string}} The problems.
		 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-a-setting-that-would-break-quotes-is-refused-req-qset-002
		 */
		problems() {
			return {
				format: formatProblem(this.form.format),
				days: daysProblem(this.form.days),
				folder: folderProblem(this.form.folder),
			}
		},

		/**
		 * @return {boolean} Whether a field cannot be saved.
		 */
		hasProblem() {
			return Object.values(this.problems).some((problem) => problem !== '')
		},

		/**
		 * The number the next quote gets in the format as typed.
		 *
		 * @return {string} E.g. "OFF-2026-0142".
		 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-an-admin-sets-how-quotes-are-numbered-how-long-they-hold-their-default-vat-rate-and-where-the-pdf-goes-req-qset-001
		 */
		nextNumber() {
			return formatQuoteNumber(
				this.form.format.trim(),
				new Date().getFullYear(),
				this.nextSequence,
			)
		},

		/**
		 * The VAT classes in words, with the rate the admin set for each.
		 *
		 * @return {Array<{id: string, label: string}>} The options.
		 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-an-admin-sets-how-quotes-are-numbered-how-long-they-hold-their-default-vat-rate-and-where-the-pdf-goes-req-qset-001
		 */
		vatOptions() {
			const rates = { ...DEFAULT_RATES }
			try {
				const stored = JSON.parse(this.config?.vat_rates || '{}')
				for (const cls of VAT_CLASSES) {
					const value = Number(stored?.[cls])
					if (
						stored?.[cls] !== undefined
						&& stored?.[cls] !== ''
						&& Number.isFinite(value)
					) {
						rates[cls] = value
					}
				}
			} catch {
				// A broken stored value keeps the Dutch rates.
			}
			return VAT_CLASSES.map((cls) => ({
				id: cls,
				label:
					cls === 'exempt'
						? t('pipelinq', '{rate}%, exempt', { rate: rates[cls] })
						: t('pipelinq', '{rate}%', { rate: rates[cls] }),
			}))
		},
	},

	methods: {
		/**
		 * A problem in the reader's language.
		 *
		 * @param {string} problem The problem as the checks name it.
		 * @return {string} The translated problem.
		 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-a-setting-that-would-break-quotes-is-refused-req-qset-002
		 */
		problemText(problem) {
			const texts = {
				'Enter a number format': t('pipelinq', 'Enter a number format'),
				'The number format holds {jaar} and {volgnummer} once each': t(
					'pipelinq',
					'The number format holds {jaar} and {volgnummer} once each',
				),

				'Enter a number of days from 1 to 365': t(
					'pipelinq',
					'Enter a number of days from 1 to 365',
				),

				'The PDF folder is a folder in Files, such as /Pipelinq/Offertes/{jaar}':
					t(
						'pipelinq',
						'The PDF folder is a folder in Files, such as /Pipelinq/Offertes/{jaar}',
					),
			}
			return texts[problem] || problem
		},

		/**
		 * Save the four values together; the server refuses a breaking one.
		 *
		 * @return {Promise<boolean>} Whether they were saved.
		 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-an-admin-sets-how-quotes-are-numbered-how-long-they-hold-their-default-vat-rate-and-where-the-pdf-goes-req-qset-001
		 */
		async save() {
			if (this.hasProblem) {
				return false
			}
			this.saving = true
			this.saved = false
			this.error = ''
			const values = {
				[FORMAT_KEY]: this.form.format.trim(),
				[VALID_DAYS_KEY]: String(this.form.days).trim(),
				[VAT_CLASS_KEY]: this.form.vatClass,
				[FOLDER_KEY]: this.form.folder.trim(),
			}
			try {
				const settingsStore = useSettingsStore()
				const config = await settingsStore.saveSettings(values)
				if (!config) {
					throw new Error(settingsStore.error || '')
				}
				this.saved = true
				this.$emit('saved', values)
				return true
			} catch {
				this.error = t('pipelinq', 'The quote settings could not be saved.')
				return false
			} finally {
				this.saving = false
			}
		},
	},
}
</script>

<style scoped>
.quote-settings__grid {
	display: grid;
	grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
	gap: 12px 20px;
}

.quote-settings__field {
	min-width: 0;
}

.quote-settings__actions {
	display: flex;
	justify-content: flex-end;
	margin-top: 12px;
}
</style>
