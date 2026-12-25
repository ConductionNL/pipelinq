<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- SPDX-FileCopyrightText: 2026 Conduction B.V. -->
<!--
  DeleteResourceDialog — confirmation prompt for deleting a Resource.
  Extracted to its own file per ADR-004 (modal-isolation).
  @spec openspec/changes/archive/2026-06-14-appointment-booking-11-admin-ui/tasks.md
-->
<template>
	<ConfirmDialog
		:name="t('pipelinq', 'Delete resource')"
		:confirmLabel="t('pipelinq', 'Delete')"
		@cancel="$emit('cancel')"
		@confirm="$emit('confirm')">
		<p>
			{{
				t('pipelinq', 'Are you sure you want to delete "{name}"?', { name })
			}}
		</p>
	</ConfirmDialog>
</template>

<script>
import ConfirmDialog from './ConfirmDialog.vue'

export default {
	name: 'DeleteResourceDialog',
	components: { ConfirmDialog },
	props: {
		name: { type: String, default: '' },
	},

	emits: ['confirm', 'cancel'],
}
</script>
