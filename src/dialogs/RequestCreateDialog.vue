<!--
SPDX-License-Identifier: EUPL-1.2
Copyright (C) 2026 Conduction B.V.

New customer ticket (board PqNewRequest), laid out: the kind of ticket, the client,
the subject and the question, channel and category, priority and handler, then
"Open after creating" and Create in the footer. Status, requested at, contact,
pipeline and stage stay one click away under More details.
-->
<template>
	<CnDialog
		:name="t('pipelinq', 'New customer ticket')"
		:eyebrow="t('pipelinq', 'Questions and reports')"
		:subtitle="
			t(
				'pipelinq',
				'A question, report or complaint from a resident or business',
			)
		"
		:open="true"
		size="normal"
		data-testid="request-create-dialog"
		@closing="$emit('close')">
		<RequestForm
			ref="form"
			:showActions="false"
			:preLinkedClient="clientId || null"
			boardLayout
			@save="onSave"
			@update:valid="(v) => (valid = v)" />
		<template #actions>
			<NcCheckboxRadioSwitch
				v-model="openAfter"
				class="request-create__open-after"
				data-testid="request-create-open-after">
				{{ t('pipelinq', 'Open after creating') }}
			</NcCheckboxRadioSwitch>
			<NcButton data-testid="request-create-cancel" @click="$emit('close')">
				{{ t('pipelinq', 'Cancel') }}
			</NcButton>
			<NcButton
				variant="primary"
				:disabled="!valid || saving"
				data-testid="request-create-save"
				@click="submit">
				<template #icon>
					<Plus :size="20" />
				</template>
				{{
					saving
						? t('pipelinq', 'Creating…')
						: t('pipelinq', 'Create request')
				}}
			</NcButton>
		</template>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { emit } from '@nextcloud/event-bus'
import { NcButton, NcCheckboxRadioSwitch } from '@nextcloud/vue'
import Plus from 'vue-material-design-icons/Plus.vue'
import RequestForm from '../views/requests/RequestForm.vue'
import createDialogMixin from '../mixins/createDialogMixin.js'
import { useObjectStore } from '../store/modules/object.js'

export default {
	name: 'RequestCreateDialog',
	components: {
		CnDialog,
		NcButton,
		NcCheckboxRadioSwitch,
		Plus,
		RequestForm,
	},

	mixins: [createDialogMixin],

	props: {
		/**
		 * The client the request is for, picked already (the client page's
		 * New request header action); none leaves the client to choose.
		 */
		clientId: {
			type: String,
			default: '',
		},

		/**
		 * Start with "Open after creating" unticked. My work's New ticket
		 * sets it, so the agent stays on the list the new ticket lands on.
		 */
		stayAfterCreate: {
			type: Boolean,
			default: false,
		},
	},

	emits: ['created', 'close'],

	data() {
		return {
			openAfter: !this.stayAfterCreate,
		}
	},

	computed: {
		/**
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-requests-ui/tasks.md#task-1
		 */
		objectStore() {
			return useObjectStore()
		},
	},

	methods: {
		/**
		 * Trigger the form's own validate-then-emit flow; `@save` fires onSave.
		 */
		submit() {
			this.$refs.form.onSave()
		},

		/**
		 * Save the ticket; then open it, or stay and ask the page's lists to
		 * read again (`cn:page:refresh`) so the new ticket shows without a
		 * page reload.
		 *
		 * @param {object} formData The raw create-form fields.
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-requests-ui/tasks.md#task-2
		 * @spec openspec/changes/archive/2026-11-25-my-work-roadmap/specs/my-work/spec.md#requirement-quick-actions-on-my-work-req-mw-100
		 */
		async onSave(formData) {
			this.saving = true
			try {
				// A request, complaint or contact moment is a `ticket` with that
				// ticketType (unify-ticket-supertype); a request when none is picked.
				const result = await this.objectStore.saveObject('ticket', {
					...formData,
					ticketType: formData.ticketType || 'request',
				})
				if (result) {
					this.$emit('created', result.id)
					if (this.openAfter) {
						this.goToDetail('TicketDetail', result.id)
					} else {
						showSuccess(t('pipelinq', 'The ticket is created.'))
						emit('cn:page:refresh', {})
						this.$emit('close')
					}
				} else {
					const error = this.objectStore.getError('ticket')
					showError(
						error?.message || t('pipelinq', 'Failed to create request.'),
					)
				}
			} finally {
				this.saving = false
			}
		},
	},
}
</script>

<style scoped>
.request-create__open-after {
	margin-inline-end: auto;
}
</style>
