<!--
  - SPDX-License-Identifier: EUPL-1.2
  - SPDX-FileCopyrightText: 2026 Conduction B.V.
  -
  - LinkedPartyCreateDialogs holds the client and contact create dialogs that
  - the lead, request and contactmoment forms open from their party pickers.
  - The form keeps the state and the handlers (linkedPartyCascadeMixin); this
  - component shows the open dialog and passes its outcome back unchanged.
  -->
<template>
	<ClientCreateDialog
		v-if="clientOpen"
		:name="name"
		stayOnPage
		@created="(...args) => $emit('clientCreated', ...args)"
		@close="$emit('clientClose')" />
	<ContactCreateDialog
		v-if="contactOpen"
		:client="client"
		:name="name"
		@created="(...args) => $emit('contactCreated', ...args)"
		@close="$emit('contactClose')" />
</template>

<script>
import ClientCreateDialog from '../dialogs/ClientCreateDialog.vue'
import ContactCreateDialog from '../dialogs/ContactCreateDialog.vue'

export default {
	name: 'LinkedPartyCreateDialogs',
	components: {
		ClientCreateDialog,
		ContactCreateDialog,
	},

	props: {
		/**
		 * Shows the client create dialog.
		 */
		clientOpen: {
			type: Boolean,
			default: false,
		},

		/**
		 * Shows the contact create dialog.
		 */
		contactOpen: {
			type: Boolean,
			default: false,
		},

		/**
		 * The client the new contact belongs to, or null.
		 */
		client: {
			type: String,
			default: null,
		},

		/**
		 * The name typed into the picker, prefilled in the open dialog.
		 */
		name: {
			type: String,
			default: '',
		},
	},

	emits: ['clientCreated', 'clientClose', 'contactCreated', 'contactClose'],
}
</script>
