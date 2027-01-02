<!--
  - SPDX-License-Identifier: EUPL-1.2
  - SPDX-FileCopyrightText: 2026 Conduction B.V.
-->
<template>
	<NcButton @click="$emit('add')">
		<template #icon>
			<Plus :size="20" />
		</template>
		{{ label }}
	</NcButton>
</template>

<script>
import { NcButton } from '@nextcloud/vue'
import Plus from 'vue-material-design-icons/Plus.vue'

/**
 * The button under an admin list that adds a row.
 *
 * @spec openspec/specs/admin-settings/spec.md
 */
export default {
	name: 'AddRowButton',
	components: { NcButton, Plus },

	props: {
		/** The translated button text. */
		label: {
			type: String,
			required: true,
		},
	},

	emits: ['add'],
}
</script>
