<template>
	<div class="pq-mail-create-host">
		<CnActionButtons
			ref="buttons"
			:actions="[action]"
			@created="onCreated" />
	</div>
</template>

<script>
/**
 * Opens pipelinq's New ticket or New lead dialog, an open-form action, without
 * the button: the library's action host renders the dialog, so the form is the
 * one pipelinq's own pages show. Emits `done` with the created record, or with
 * null when the dialog closes without one.
 *
 * @spec openspec/changes/mail-new-ticket-or-lead/specs/mail-to-ticket-or-lead/spec.md
 */
import { CnActionButtons } from '@conduction/nextcloud-vue'

export default {
	name: 'MailCreateHost',
	components: { CnActionButtons },
	props: {
		/** The open-form action, seeded from the mail. */
		action: { type: Object, required: true },
	},

	emits: ['done'],

	data() {
		return {
			finished: false,
		}
	},

	/**
	 * @spec openspec/changes/mail-new-ticket-or-lead/specs/mail-to-ticket-or-lead/spec.md
	 */
	async mounted() {
		const buttons = this.$refs.buttons
		buttons.$watch('formEntry', (entry) => {
			if (entry === null) {
				this.finish(null)
			}
		})
		await buttons.openForm(this.action)
	},

	methods: {
		/**
		 * The dialog saved a record.
		 *
		 * @param {object} created The created record.
		 * @spec openspec/changes/mail-new-ticket-or-lead/specs/mail-to-ticket-or-lead/spec.md
		 */
		onCreated(created) {
			this.finish(created)
		},

		/**
		 * Report once, whatever closes the dialog first.
		 *
		 * @param {object|null} created The created record, or null.
		 * @spec openspec/changes/mail-new-ticket-or-lead/specs/mail-to-ticket-or-lead/spec.md
		 */
		finish(created) {
			if (this.finished) return
			this.finished = true
			this.$emit('done', created)
		},
	},
}
</script>

<style scoped>
/* The action host draws a button bar; only its dialog shows here. */
.pq-mail-create-host :deep(.cn-action-buttons) {
	display: none;
}
</style>
