<!--
  - SPDX-License-Identifier: EUPL-1.2
  - SPDX-FileCopyrightText: 2026 Conduction B.V.
-->
<template>
	<OptionListField v-bind="control" :choices="choices" @update:modelValue="(value) => $emit('update:modelValue', value)" />
</template>

<script>
import OptionListField from './OptionListField.vue'
import fieldWidgetMixin from '../../mixins/fieldWidgetMixin.js'
import { categoryOptions, fetchTicketCategories } from '../../services/ticketCategories.js'

/**
 * A ticket's category on the edit form, picked from the tenant's ticket
 * categories by name (board PqEditTicket, Categorie); the ticket stores the
 * category's key, as New request does.
 *
 * @spec openspec/changes/edit-ticket-selects-in-words/specs/request-management/spec.md#requirement-edit-ticket-picks-category-and-required-skill-by-their-words-req-ets-001
 */
export default {
	name: 'TicketCategoryField',
	components: { OptionListField },

	mixins: [fieldWidgetMixin],

	data() {
		return { choices: [] }
	},

	computed: {
		/**
		 * @return {string} The label when the field gives none.
		 * @spec openspec/changes/edit-ticket-selects-in-words/specs/request-management/spec.md#requirement-edit-ticket-picks-category-and-required-skill-by-their-words-req-ets-001
		 */
		defaultLabel() {
			return t('pipelinq', 'Category')
		},
	},

	/**
	 * Read the tenant's categories when the field opens.
	 *
	 * @spec openspec/changes/edit-ticket-selects-in-words/specs/request-management/spec.md#requirement-edit-ticket-picks-category-and-required-skill-by-their-words-req-ets-001
	 */
	async mounted() {
		this.choices = categoryOptions(await fetchTicketCategories())
	},
}
</script>
