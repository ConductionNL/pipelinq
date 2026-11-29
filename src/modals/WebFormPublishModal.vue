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
		:loading="publishing"
		:error="error"
		showClose
		:primaryLabel="t('pipelinq', 'Publish')"
		primaryIcon="Publish"
		:primaryDisabled="!canPublish"
		@primary="publish"
		@close="$emit('close')"
		@closing="$emit('close')">
		<NcLoadingIcon v-if="loading" />
		<div v-else-if="form" class="web-form-publish">
			<dl class="web-form-publish__facts">
				<div v-for="fact in facts" :key="fact.label" class="web-form-publish__fact">
					<dt>{{ fact.label }}</dt>
					<dd>{{ fact.value }}</dd>
				</div>
			</dl>
			<ul v-if="findings.length > 0" class="web-form-publish__findings">
				<li v-for="line in findings" :key="line.key">
					{{ line.text }}
				</li>
			</ul>
			<p class="web-form-publish__hint">
				{{ t('pipelinq', 'Publishing checks the key and the required fields and refuses on any finding.') }}
			</p>
		</div>
		<p v-else class="web-form-publish__unread">
			{{ t('pipelinq', 'This form could not be read.') }}
		</p>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import axios from '@nextcloud/axios'
import { showSuccess } from '@nextcloud/dialogs'
import { translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import { NcLoadingIcon } from '@nextcloud/vue'
import { checkForm, findingLines, publishFacts, publishForm, refusalText } from '../utils/webFormPublish.js'

export default {
	name: 'WebFormPublishModal',
	components: { CnDialog, NcLoadingIcon },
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
			return this.form !== null && this.checked && this.findings.length === 0 && !this.publishing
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
			this.error = ''
			this.publishing = true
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

.web-form-publish__findings {
	margin: 0;
	padding: 12px 16px 12px 32px;
	border-radius: 10px;
	background: var(--color-error-hover, var(--color-background-hover));
	color: var(--color-error-text, var(--color-error));
	font-size: 14px;
	list-style: disc;
}

.web-form-publish__unread,
.web-form-publish__hint {
	margin: 0;
	color: var(--color-text-maxcontrast);
	font-size: 13px;
}
</style>
