// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

import { dispatchObjectsChanged } from '@conduction/nextcloud-vue'
import { showInfo, showSuccess } from '@nextcloud/dialogs'
import { emit } from '@nextcloud/event-bus'
import { translatePlural as n } from '@nextcloud/l10n'
import {
	commitJob,
	refusalReason,
	resolveScope,
	waitForJob,
} from '../services/bulkJobs.js'

/**
 * Preview a bulk job, then commit it and let the list read the new values.
 *
 * The host dialog keeps `preview` (the previewed job), `summary` (its
 * change counts), `previewing`, `committing` and `refusal`, has the props
 * `register`, `schema` and `selectedIds`, a `canPreview` computed, the
 * component option `previewTestidPrefix`, and a `createPreviewJob(scope)`
 * method that asks OpenRegister for the job on the resolved scope. A refused
 * preview or commit shows its reason and lets the user preview again.
 *
 * @spec openspec/changes/clients-registry-numbers-and-enrichment/tasks.md#task-4.2
 */
export default {
	computed: {
		/**
		 * The dialog's eyebrow: how many records are selected.
		 *
		 * @return {string}
		 */
		selectionEyebrow() {
			return n(
				'pipelinq',
				'%n record selected',
				'%n records selected',
				this.selectedIds.length,
			)
		},

		/**
		 * The props of the dialog's BulkPreviewActions footer.
		 *
		 * @return {object}
		 */
		previewActions() {
			return {
				previewed: Boolean(this.preview) && !this.refusal,
				canPreview: this.canPreview,
				previewing: this.previewing,
				committing: this.committing,
				changed: this.summary.changed,
				testidPrefix: this.$options.previewTestidPrefix,
			}
		},

		/**
		 * The listeners of the dialog's BulkPreviewActions footer.
		 *
		 * @return {{close: () => void, preview: () => Promise<void>, confirm: () => Promise<void>}}
		 */
		previewListeners() {
			return {
				close: () => this.$emit('close'),
				preview: () => this.runPreview(),
				confirm: () => this.confirm(),
			}
		},
	},

	methods: {
		/**
		 * Ask OpenRegister for a previewed job. Nothing is written. A refusal
		 * shows its reason in the dialog.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/clients-registry-numbers-and-enrichment/tasks.md#task-4.2
		 */
		async runPreview() {
			this.previewing = true
			this.refusal = ''
			this.preview = null
			try {
				const scope = await resolveScope(
					this.register,
					this.schema,
					this.selectedIds[0],
				)
				this.preview = await this.createPreviewJob(scope)
			} catch (error) {
				this.refusal = refusalReason(
					error,
					this.t('pipelinq', 'OpenRegister refused this change.'),
				)
			} finally {
				this.previewing = false
			}
		},

		/**
		 * Commit the previewed job, then close the dialog.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/clients-registry-numbers-and-enrichment/tasks.md#task-4.2
		 */
		async confirm() {
			if (!this.preview || this.preview.id === undefined) return
			this.committing = true
			try {
				await commitJob(this.preview.id)
				// OpenRegister writes the job from its background runner: wait for it,
				// so the list reads the new values and the count is the one written.
				const { job, settled } = await waitForJob(this.preview.id)
				if (settled && job.state === 'failed') {
					// refusalReason() falls back to 'The change could not be saved.' below.
					throw new Error('bulk job failed')
				}
				if (settled) {
					const applied = job.counts?.applied ?? this.summary.changed
					showSuccess(
						this.n(
							'pipelinq',
							'%n record changed.',
							'%n records changed.',
							applied,
						),
					)
				} else {
					showInfo(
						this.t(
							'pipelinq',
							'The change is still running. Bulk changes shows when it is done.',
						),
					)
				}
				emit('cn:page:refresh', {})
				// The index list refreshes on cn:objects-changed, not on cn:page:refresh.
				// Only the schema is named: the list matches it against both its schema id
				// and slug, while the register may be an id here and a slug on the page.
				dispatchObjectsChanged({ schema: this.schema })
				this.$emit('close')
			} catch (error) {
				this.refusal = refusalReason(
					error,
					this.t('pipelinq', 'The change could not be saved.'),
				)
				this.preview = null
			} finally {
				this.committing = false
			}
		},
	},
}
