<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- Copyright (C) 2026 Conduction B.V. -->
<!-- @spec openspec/specs/mobile-experience/spec.md#requirement-a-visit-is-logged-in-one-small-sheet-req-mob-003 -->
<template>
	<div class="log-visit-action" :class="{ 'log-visit-action--body': !inHeader }">
		<NcButton
			variant="secondary"
			data-testid="log-visit-button"
			@click="open = true">
			<template #icon>
				<MapMarkerCheckOutline :size="20" />
			</template>
			{{ t('pipelinq', 'Log a visit') }}
		</NcButton>
		<LogVisitDialog
			v-if="open"
			:saving="saving"
			:error="error"
			@close="open = false"
			@save="save" />
	</div>
</template>

<script>
import { NcButton } from '@nextcloud/vue'
import MapMarkerCheckOutline from 'vue-material-design-icons/MapMarkerCheckOutline.vue'
import LogVisitDialog from '../dialogs/LogVisitDialog.vue'
import detailHeaderActionsMixin from '../mixins/detailHeaderActionsMixin.js'
import { saveLoggedVisit, visitPayloadsFor } from '../services/visitSave.js'
import { useObjectStore } from '../store/modules/object.js'

/**
 * "Log a visit" on a client or lead page: one button, one small dialog.
 * Saves an outbound contact moment with channel `visit` and, when a day is
 * picked, a follow-up task, both through the object store the rest of the
 * app writes with.
 *
 * @spec openspec/specs/mobile-experience/spec.md#requirement-a-visit-is-logged-in-one-small-sheet-req-mob-003
 */
export default {
	name: 'LogVisitAction',
	components: {
		NcButton,
		LogVisitDialog,
		MapMarkerCheckOutline,
	},

	mixins: [detailHeaderActionsMixin],

	// The actions slot also hands over schema / store / openEditForm; none of
	// them belong on the root element.
	inheritAttrs: false,

	props: {
		/** The client visited (client page, or the lead's client). */
		clientId: {
			type: String,
			default: '',
		},

		/** The lead the visit was about (lead page). */
		leadId: {
			type: String,
			default: '',
		},
	},

	emits: ['saved'],

	data() {
		return {
			open: false,
			saving: false,
			error: '',
		}
	},

	computed: {
		/**
		 * Only the header's actions slot passes `objectId`; body sections get
		 * their manifest props alone.
		 *
		 * @return {boolean}
		 * @spec exclude presentational placement flag — no business logic
		 */
		inHeader() {
			return this.objectId !== ''
		},

		/**
		 * @return {string} The lead the visit is about.
		 * @spec openspec/specs/mobile-experience/spec.md#requirement-a-visit-is-logged-in-one-small-sheet-req-mob-003
		 */
		visitLeadId() {
			return this.leadId || this.objectId
		},

		/**
		 * @return {string} The client visited.
		 * @spec openspec/specs/mobile-experience/spec.md#requirement-a-visit-is-logged-in-one-small-sheet-req-mob-003
		 */
		visitClientId() {
			return this.clientId || this.object?.client || ''
		},
	},

	methods: {
		/**
		 * Write the contact moment, then the follow-up task when a day was
		 * picked. On a failure the dialog stays open with the error.
		 *
		 * @param {{note: string, followUpDate: string}} input From the dialog.
		 * @spec openspec/specs/mobile-experience/spec.md#requirement-a-visit-is-logged-in-one-small-sheet-req-mob-003
		 */
		async save(input) {
			const store = useObjectStore()
			const payloads = visitPayloadsFor(
				input,
				this.visitClientId,
				this.visitLeadId,
			)
			this.saving = true
			this.error = ''
			try {
				await saveLoggedVisit(store, payloads, (saved) => {
					this.open = false
					this.$emit('saved', saved)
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

<style scoped>
.log-visit-action--body {
	margin: 0 0 12px;
}

.log-visit-action--body :deep(button) {
	min-height: 44px;
}
</style>
