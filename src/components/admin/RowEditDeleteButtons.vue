<!--
  - SPDX-License-Identifier: EUPL-1.2
  - SPDX-FileCopyrightText: 2026 Conduction B.V.
-->
<template>
	<!-- Rendered as a fragment, so the caller's cell or flex box keeps its own
	     markup around the two buttons. -->
	<NcButton :variant="variant" :disabled="disabled" @click="$emit('edit')">
		{{ t('pipelinq', 'Edit') }}
	</NcButton>
	<NcButton :variant="variant" :disabled="disabled" @click="$emit('delete')">
		{{ t('pipelinq', 'Delete') }}
	</NcButton>
</template>

<script>
import { NcButton } from '@nextcloud/vue'

/**
 * The Edit and Delete buttons at the end of a row in an admin table (board
 * PqAdmin: custom client fields, note templates and record templates).
 *
 * @spec openspec/specs/callback-management/spec.md#requirement-an-admin-keeps-the-task-templates-on-the-admin-page-req-tta-001
 */
export default {
	name: 'RowEditDeleteButtons',
	components: { NcButton },

	props: {
		/** True while a save runs: both buttons wait. */
		disabled: {
			type: Boolean,
			default: false,
		},

		/** The NcButton variant of both buttons. */
		variant: {
			type: String,
			default: 'tertiary',
		},
	},

	emits: ['edit', 'delete'],
}
</script>
