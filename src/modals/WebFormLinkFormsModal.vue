<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
  -
  - Link a form from Nextcloud Forms (board PqIntakeFormulier, "Formulier uit
  - Nextcloud Forms koppelen"): pick one of your Forms forms and what a submit
  - becomes; pipelinq saves a draft website form bound to it and opens its
  - page, where the questions are linked and the form is published. The logic
  - lives in utils/webFormLink.js.
  -
  - @spec openspec/changes/website-forms-submit-into-tickets/specs/public-intake-forms/spec.md#requirement-an-admin-links-a-form-from-nextcloud-forms-as-a-draft-website-form
  -->
<template>
	<CnDialog
		width="wizard"
		:name="t('pipelinq', 'Link a form from Nextcloud Forms')"
		size="normal"
		:loading="creating"
		:error="error"
		showClose
		:primaryLabel="t('pipelinq', 'Link')"
		:primaryDisabled="!canCreate"
		@primary="create"
		@close="$emit('close')"
		@closing="$emit('close')">
		<NcLoadingIcon v-if="loading" />
		<p v-else-if="formsForms.length === 0" class="web-form-link__empty">
			{{ t('pipelinq', 'No Nextcloud Forms form to link: make one in Nextcloud Forms first, or ask its owner to share it with you.') }}
		</p>
		<div v-else class="web-form-link">
			<p class="web-form-link__intro">
				{{ t('pipelinq', 'The questions stay in Nextcloud Forms. After linking, link each question to a field and publish the form on its page.') }}
			</p>
			<NcSelect
				:modelValue="formsForm"
				:options="formsForms"
				:inputLabel="t('pipelinq', 'Form in Nextcloud Forms')"
				label="title"
				@update:modelValue="pickForm" />
			<NcSelect
				:modelValue="destination"
				:options="destinations"
				:inputLabel="t('pipelinq', 'A submit becomes')"
				:clearable="false"
				label="label"
				@update:modelValue="destination = $event" />
			<NcTextField v-model="title" :label="t('pipelinq', 'Name in pipelinq')" />
			<NcTextField v-model="key" :label="t('pipelinq', 'Key')" />
		</div>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import { translate as t } from '@nextcloud/l10n'
import { NcLoadingIcon, NcSelect, NcTextField } from '@nextcloud/vue'
import { createWebForm, DESTINATIONS, draftWebForm, keyFromTitle, readFormsForms } from '../utils/webFormLink.js'
import { refusalText } from '../utils/webFormPublish.js'

export default {
	name: 'WebFormLinkFormsModal',
	components: { CnDialog, NcLoadingIcon, NcSelect, NcTextField },
	emits: ['close'],
	data() {
		return {
			loading: true,
			formsForms: [],
			formsForm: null,
			destination: { id: DESTINATIONS[0].id, label: DESTINATIONS[0].label() },
			title: '',
			key: '',
			creating: false,
			error: '',
		}
	},

	computed: {
		/** @spec openspec/changes/website-forms-submit-into-tickets/specs/public-intake-forms/spec.md#requirement-an-admin-links-a-form-from-nextcloud-forms-as-a-draft-website-form */
		destinations() {
			return DESTINATIONS.map((entry) => ({ id: entry.id, label: entry.label() }))
		},

		/** @spec openspec/changes/website-forms-submit-into-tickets/specs/public-intake-forms/spec.md#requirement-an-admin-links-a-form-from-nextcloud-forms-as-a-draft-website-form */
		canCreate() {
			return this.formsForm !== null && this.title.trim() !== '' && keyFromTitle(this.key) !== '' && !this.creating
		},
	},

	/**
	 * Read the reader's Forms forms.
	 *
	 * @spec openspec/changes/website-forms-submit-into-tickets/specs/public-intake-forms/spec.md#requirement-an-admin-links-a-form-from-nextcloud-forms-as-a-draft-website-form
	 * @return {Promise<void>}
	 */
	async mounted() {
		this.formsForms = await readFormsForms()
		this.loading = false
	},

	methods: {
		/**
		 * Pick a Forms form; its title becomes the name and the key until they are typed over.
		 *
		 * @spec openspec/changes/website-forms-submit-into-tickets/specs/public-intake-forms/spec.md#requirement-an-admin-links-a-form-from-nextcloud-forms-as-a-draft-website-form
		 * @param {{id: number, title: string}|null} form The picked form.
		 * @return {void}
		 */
		pickForm(form) {
			const previous = this.formsForm?.title ?? ''
			this.formsForm = form || null
			if (this.title === '' || this.title === previous) {
				this.title = form?.title ?? ''
			}
			if (this.key === '' || this.key === keyFromTitle(previous)) {
				this.key = keyFromTitle(form?.title ?? '')
			}
		},

		/**
		 * Save the draft website form and open its page.
		 *
		 * @spec openspec/changes/website-forms-submit-into-tickets/specs/public-intake-forms/spec.md#requirement-an-admin-links-a-form-from-nextcloud-forms-as-a-draft-website-form
		 * @return {Promise<void>}
		 */
		async create() {
			if (!this.canCreate) {
				return
			}
			this.error = ''
			this.creating = true
			try {
				const page = await createWebForm(draftWebForm({
					formsForm: this.formsForm,
					ticketType: this.destination.id,
					title: this.title,
					key: this.key,
				}))
				this.$emit('close')
				window.location.assign(page)
			} catch (error) {
				this.error = refusalText(error)
			} finally {
				this.creating = false
			}
		},
	},
}
</script>

<style scoped>
.web-form-link {
	display: flex;
	flex-direction: column;
	gap: 14px;
	padding: 4px 0 8px;
}

.web-form-link__intro,
.web-form-link__empty {
	margin: 0;
	color: var(--color-text-maxcontrast);
	font-size: 14px;
}
</style>
