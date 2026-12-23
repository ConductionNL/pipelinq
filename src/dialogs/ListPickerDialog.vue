<!--
  - SPDX-License-Identifier: EUPL-1.2
  - SPDX-FileCopyrightText: 2026 Conduction B.V.
  -
  - ListPickerDialog shows one button per choice and emits the value of the
  - clicked one; the parent owns what the choice does. The priority and stage
  - pickers of a pipeline card are this dialog with their own title and choices.
  -->
<template>
	<CnDialog width="form" :name="title" @closing="$emit('close')">
		<div class="dialog-list">
			<NcButton
				v-for="choice in choices"
				:key="choice.key"
				:variant="choice.active ? 'primary' : 'secondary'"
				class="dialog-list__item"
				@click="$emit('select', choice.value)">
				{{ choice.label }}
			</NcButton>
		</div>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import { NcButton } from '@nextcloud/vue'

export default {
	name: 'ListPickerDialog',
	components: {
		NcButton,
		CnDialog,
	},

	props: {
		/**
		 * The dialog title.
		 */
		title: {
			type: String,
			default: '',
		},

		/**
		 * The choices as `{ key, label, value, active }`; `value` is what `select` emits.
		 */
		choices: {
			type: Array,
			default: () => [],
		},
	},

	emits: ['close', 'select'],
}
</script>

<style scoped>
.dialog-list {
	display: flex;
	flex-direction: column;
	gap: 8px;
	padding: 12px;
}

.dialog-list__item {
	width: 100%;
	justify-content: flex-start;
}
</style>
