<!--
  - SPDX-License-Identifier: EUPL-1.2
  - SPDX-FileCopyrightText: 2026 Conduction B.V.
  -
  - The head of a full-page create or edit form: a Back to list button and the
  - form's title beside it. Used by the booking service and resource pages and
  - the POS staff and role forms.
  -->
<template>
	<div
		class="back-to-list-header"
		:class="{ 'back-to-list-header--inset': inset }">
		<NcButton :to="to || undefined" @click="onClick">
			{{ t('pipelinq', 'Back to list') }}
		</NcButton>
		<h2>
			{{ title }}
		</h2>
	</div>
</template>

<script>
import { NcButton } from '@nextcloud/vue'

/**
 * A Back to list button and a title, above a full-page form.
 *
 * @spec openspec/specs/appointment-booking/spec.md
 */
export default {
	name: 'BackToListHeader',
	components: { NcButton },

	props: {
		/** The form's title. */
		title: {
			type: String,
			required: true,
		},

		/** The list route the button links to; without it the button emits `back`. */
		to: {
			type: Object,
			default: null,
		},

		/** Space the head away from the page edge and the form below it. */
		inset: {
			type: Boolean,
			default: false,
		},
	},

	emits: ['back'],

	methods: {
		/**
		 * Ask the page to go back when the button links nowhere itself.
		 */
		onClick() {
			if (!this.to) {
				this.$emit('back')
			}
		},
	},
}
</script>

<style scoped>
.back-to-list-header {
	display: flex;
	gap: 12px;
	align-items: center;
}

.back-to-list-header--inset {
	gap: 16px;
	margin-bottom: 20px;
	padding: 20px 20px 0;
}
</style>
