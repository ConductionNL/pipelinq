<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
  -
  - Publish a website form (board PqIntakeFormulier, panel "Publiceren"):
  - shows where the questions live, what a submit becomes, the fields and the
  - key, runs the publish check and lists its findings. Publish stays off while
  - there is a finding; saving runs the same check on the server again. The
  - logic lives in utils/webFormPublish.js.
  -
  - @spec openspec/changes/website-forms-submit-into-tickets/specs/public-intake-forms/spec.md#requirement-an-admin-publishes-a-website-form-from-its-page-after-the-check
  -->
<template>
	<CnDialog
		width="wizard"
		:name="t('pipelinq', 'Publish: {form}', { form: formTitle })"
		size="normal"
		@closing="$emit('close')">
		<div class="web-form-publish">
			<NcLoadingIcon v-if="loading" />
			<template v-else-if="form">
				<dl class="web-form-publish__facts">
					<div v-for="fact in facts" :key="fact.label" class="web-form-publish__fact">
						<dt>{{ fact.label }}</dt>
						<dd>{{ fact.value }}</dd>
					</div>
				</dl>
				<NcNoteCard
					v-for="line in findings"
					:key="line.key"
					type="error">
					{{ line.text }}
				</NcNoteCard>
				<NcNoteCard v-if="error" type="error">
					{{ error }}
				</NcNoteCard>
				<p class="web-form-publish__hint">
					{{ t('pipelinq', 'Publishing checks the key and the required fields and refuses on any finding.') }}
				</p>
			</template>
			<NcNoteCard v-else type="error">
				{{ t('pipelinq', 'This form could not be read.') }}
			</NcNoteCard>
		</div>
		<template #actions>
			<NcButton @click="$emit('close')">
				{{ t('pipelinq', 'Cancel') }}
			</NcButton>
			<NcButton
				variant="primary"
				:disabled="!canPublish"
				@click="publish">
				{{ publishing ? t('pipelinq', 'Publishing…') : t('pipelinq', 'Publish') }}
			</NcButton>
		</template>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import axios from '@nextcloud/axios'
import { showSuccess } from '@nextcloud/dialogs'
import { translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import { NcButton, NcLoadingIcon, NcNoteCard } from '@nextcloud/vue'
import { checkForm, findingLines, publishFacts, publishForm, refusalText } from '../utils/webFormPublish.js'

export default {
	name: 'WebFormPublishModal',
	components: { CnDialog, NcButton, NcLoadingIcon, NcNoteCard },
	props: {
		/** The webForm to publish. */
		formId: {
			type: String,
			required: true,
		},
	},

	emits: ['close'],
	data() {
		return {
			loading: true,
			form: null,
			findings: [],
			checked: false,
			publishing: false,
			error: '',
		}
	},

	computed: {
		/** @spec openspec/changes/website-forms-submit-into-tickets/specs/public-intake-forms/spec.md#requirement-an-admin-publishes-a-website-form-from-its-page-after-the-check */
		formTitle() {
			return String(this.form?.title || '')
		},

		/** @spec openspec/changes/website-forms-submit-into-tickets/specs/public-intake-forms/spec.md#requirement-an-admin-publishes-a-website-form-from-its-page-after-the-check */
		facts() {
			return publishFacts(this.form)
		},

		/** @spec openspec/changes/website-forms-submit-into-tickets/specs/public-intake-forms/spec.md#requirement-an-admin-publishes-a-website-form-from-its-page-after-the-check */
		canPublish() {
			return this.form !== null && this.checked && this.findings.length === 0 && !this.publishing && this.error === ''
		},
	},

	async mounted() {
		await this.load()
	},

	methods: {
		/**
		 * Read the form and run the check.
		 *
		 * @spec openspec/changes/website-forms-submit-into-tickets/specs/public-intake-forms/spec.md#requirement-an-admin-publishes-a-website-form-from-its-page-after-the-check
		 * @return {Promise<void>}
		 */
		async load() {
			this.loading = true
			try {
				const { data } = await axios.get(generateUrl(`/apps/openregister/api/objects/pipelinq/webForm/${encodeURIComponent(this.formId)}`))
				this.form = data || null
				if (this.form) {
					const answer = await checkForm(axios, generateUrl, this.form)
					this.findings = findingLines(answer.findings)
					this.checked = true
				}
			} catch (error) {
				if (this.form) {
					this.error = refusalText(error)
				}
			} finally {
				this.loading = false
			}
		},

		/**
		 * Save the form as published, then reload the page.
		 *
		 * @spec openspec/changes/website-forms-submit-into-tickets/specs/public-intake-forms/spec.md#requirement-an-admin-publishes-a-website-form-from-its-page-after-the-check
		 * @return {Promise<void>}
		 */
		async publish() {
			if (!this.canPublish) {
				return
			}
			this.publishing = true
			this.error = ''
			try {
				await publishForm(axios, generateUrl, this.formId)
				showSuccess(t('pipelinq', 'Published. Submits of this form now become what it names.'))
				this.$emit('close')
				window.location.reload()
			} catch (error) {
				this.error = refusalText(error)
			} finally {
				this.publishing = false
			}
		},
	},
}
</script>

<style scoped>
.web-form-publish {
	display: flex;
	flex-direction: column;
	gap: 16px;
	padding: 4px 0 8px;
}

.web-form-publish__facts {
	display: grid;
	grid-template-columns: max-content 1fr;
	gap: 10px 20px;
	margin: 0;
	padding: 16px 18px;
	border: 1px solid var(--color-border);
	border-radius: 10px;
	background: var(--cn-board-sunken-ground, var(--color-background-hover));
	font-size: 14px;
}

.web-form-publish__fact {
	display: contents;
}

.web-form-publish__fact dt {
	color: var(--color-text-maxcontrast);
}

.web-form-publish__fact dd {
	margin: 0;
	overflow-wrap: anywhere;
}

.web-form-publish__hint {
	margin: 0;
	color: var(--color-text-maxcontrast);
	font-size: 13px;
}
</style>
