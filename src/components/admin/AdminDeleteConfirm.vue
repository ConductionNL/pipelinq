<!--
  - SPDX-License-Identifier: EUPL-1.2
  - SPDX-FileCopyrightText: 2026 Conduction B.V.
-->
<template>
	<div class="admin-delete-confirm" role="alertdialog" :aria-label="title">
		<!-- The confirmation an admin section shows under its table before it
		     deletes a row: what is deleted and what that costs, then Delete or
		     Cancel (board PqAdmin: "Verwijderen vraagt om bevestiging, zoals elke
		     verwijderknop op deze pagina"). -->
		<strong>{{ title }}</strong>
		<p>{{ question }}</p>
		<div class="admin-delete-confirm__buttons">
			<NcButton
				variant="error"
				:data-testid="confirmTestid"
				:disabled="busy"
				@click="$emit('confirm')">
				{{ t('pipelinq', 'Delete') }}
			</NcButton>
			<NcButton :disabled="busy" @click="$emit('cancel')">
				{{ t('pipelinq', 'Cancel') }}
			</NcButton>
		</div>
	</div>
</template>

<script>
import { NcButton } from '@nextcloud/vue'

/**
 * Asks before an admin section deletes a row (board PqAdmin, every delete
 * button on the page). Used by Eigen klantvelden and Taaksjablonen.
 *
 * @spec openspec/changes/task-templates-admin/specs/callback-management/spec.md#requirement-an-admin-keeps-the-task-templates-on-the-admin-page-req-tta-001
 */
export default {
	name: 'AdminDeleteConfirm',
	components: { NcButton },

	props: {
		/** The heading, e.g. "Delete field". */
		title: {
			type: String,
			required: true,
		},

		/** The question that names what is deleted and what it costs. */
		question: {
			type: String,
			required: true,
		},

		/** The data-testid of the Delete button. */
		confirmTestid: {
			type: String,
			default: 'admin-confirm-delete',
		},

		/** True while a save runs or the cost is still being counted. */
		busy: {
			type: Boolean,
			default: false,
		},
	},

	emits: ['confirm', 'cancel'],
}
</script>

<style scoped>
.admin-delete-confirm {
	margin-top: 12px;
	padding: 12px;
	border: 1px solid var(--color-error);
	border-radius: var(--border-radius-large);
}

.admin-delete-confirm__buttons {
	display: flex;
	gap: 8px;
}
</style>
