<!--
  - SPDX-License-Identifier: EUPL-1.2
  - SPDX-FileCopyrightText: 2026 Conduction B.V.
  -
  - LogVisitModal logs a visit on the lead page from the header's Meer menu
  - (board zuidwaard/PqLead keeps Contactmoment vastleggen, Herinnering sturen
  - and Akkoord vastleggen as the only buttons). Same dialog and payloads as
  - LogVisitAction: an outbound contact moment on the `visit` channel and, when
  - a day is picked, a follow-up task. The lead comes from the route; its
  - client is read so the visit lands on both.
  -
  - @spec openspec/specs/mobile-experience/spec.md#requirement-a-visit-is-logged-in-one-small-sheet-req-mob-003
  -->
<template>
	<LogVisitDialog
		:saving="saving"
		:error="error"
		@close="$emit('close')"
		@save="save" />
</template>

<script>
import axios from '@nextcloud/axios'
import { emit } from '@nextcloud/event-bus'
import { generateUrl } from '@nextcloud/router'
import LogVisitDialog from '../dialogs/LogVisitDialog.vue'
import leadModalMixin from '../mixins/leadModalMixin.js'
import { saveLoggedVisit, visitPayloadsFor } from '../services/visitSave.js'
import { useObjectStore } from '../store/modules/object.js'

export default {
	name: 'LogVisitModal',
	components: { LogVisitDialog },
	mixins: [leadModalMixin],
	emits: ['close'],

	data() {
		return {
			saving: false,
			error: '',
		}
	},

	methods: {
		/**
		 * The lead's client, or '' when it cannot be read.
		 *
		 * @return {Promise<string>} The client id.
		 */
		async clientOfLead() {
			try {
				const { data } = await axios.get(
					generateUrl(
						`/apps/openregister/api/objects/pipelinq/lead/${encodeURIComponent(this.resolvedLeadId)}`,
					),
				)
				const client = data?.client
				return typeof client === 'string' ? client : String(client?.id || '')
			} catch {
				return ''
			}
		},

		/**
		 * Write the contact moment, then the follow-up task when a day was
		 * picked. On a failure the dialog stays open with the error.
		 *
		 * @param {{note: string, followUpDate: string}} input From the dialog.
		 */
		async save(input) {
			const store = useObjectStore()
			this.saving = true
			this.error = ''
			try {
				const payloads = visitPayloadsFor(
					input,
					await this.clientOfLead(),
					this.resolvedLeadId,
				)
				await saveLoggedVisit(store, payloads, () => {
					emit('cn:page:refresh', {})
					this.$emit('close')
				})
			} catch (e) {
				this.error =
					e?.message || t('pipelinq', 'The visit could not be saved.')
			} finally {
				this.saving = false
			}
		},
	},
}
</script>
