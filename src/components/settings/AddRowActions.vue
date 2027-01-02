<!--
  - SPDX-License-Identifier: EUPL-1.2
  - SPDX-FileCopyrightText: 2026 Conduction B.V.
-->
<template>
	<!-- The Add and Cancel buttons at the end of an admin card's add row
	     (board PqAdmin: Feestdagenkalender, Schattingsschalen). -->
	<div class="add-row-actions">
		<NcButton
			variant="primary"
			:disabled="saving || !canAdd"
			@click="$emit('add')">
			{{ t('pipelinq', 'Add') }}
		</NcButton>
		<NcButton :disabled="saving" @click="$emit('cancel')">
			{{ t('pipelinq', 'Cancel') }}
		</NcButton>
	</div>
</template>

<script>
import { NcButton } from '@nextcloud/vue'

/**
 * Add and Cancel for an add row on the admin page. Add stays disabled while
 * saving or while the row is incomplete.
 *
 * @spec openspec/specs/project-portfolio/spec.md#requirement-an-admin-shall-keep-the-estimation-scales-on-the-admin-page-req-prj-010
 */
export default {
	name: 'AddRowActions',
	components: { NcButton },
	props: {
		/** Whether a save is running. */
		saving: { type: Boolean, default: false },
		/** Whether the row holds everything a save needs. */
		canAdd: { type: Boolean, default: true },
	},

	emits: ['add', 'cancel'],
}
</script>

<style scoped>
.add-row-actions {
	display: flex;
	gap: 8px;
}
</style>
