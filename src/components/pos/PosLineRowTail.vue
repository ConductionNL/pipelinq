<!--
  - SPDX-License-Identifier: EUPL-1.2
  - SPDX-FileCopyrightText: 2027 Conduction B.V.
  -->
<template>
	<td class="pos-line-row__total">
		{{ total }}
	</td>
	<td class="pos-line-row__actions">
		<slot />
		<NcButton
			variant="tertiary"
			:aria-label="t('pipelinq', 'Remove line')"
			@click="$emit('remove')">
			<template #icon>
				<Delete :size="18" />
			</template>
		</NcButton>
	</td>
</template>

<script>
import { NcButton } from '@nextcloud/vue'
import Delete from 'vue-material-design-icons/Delete.vue'

/**
 * The last two cells of a sale line, read or edited: its total, and its
 * actions with the remove button last. The row puts its own action first.
 */
export default {
	name: 'PosLineRowTail',
	components: {
		NcButton,
		Delete,
	},

	props: {
		/**
		 * The line total, already formatted.
		 */
		total: {
			type: String,
			required: true,
		},
	},

	emits: ['remove'],
}
</script>
