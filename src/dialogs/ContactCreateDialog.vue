<template>
	<CnDialog
		width="form"
		:name="t('pipelinq', 'New contact')"
		size="normal"
		data-testid="contact-create-dialog"
		@closing="$emit('close')">
		<ContactForm
			:contact="seed"
			:preSelectedClient="client"
			@save="onSave"
			@cancel="$emit('close')" />
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import { showError } from '@nextcloud/dialogs'
import ContactForm from '../views/contacts/ContactForm.vue'
import { createWithContact } from '../services/contactSyncApi.js'

/**
 * ContactCreateDialog — create a contact person without leaving the form that
 * needs one.
 *
 * Mirrors ClientCreateDialog, including its persist path: the `contact` schema
 * marks `contactsUid` REQUIRED (the authoritative identity is the Nextcloud
 * addressbook entry, never minted locally), so a plain
 * objectStore.saveObject('contact', …) 400s with "The required property
 * (contactsUid) is missing". The raw form fields go to the backend, which
 * provisions the NC contact via ContactVcardService and saves the object with
 * the resolved contactsUid.
 *
 * This is also what finally mounts ContactForm. That component carried a
 * standing note that nothing imported it — no manifest page, no router entry,
 * no importer — leaving it unreachable on every instance and untestable by
 * Playwright. It is re-wired here rather than deleted.
 */
export default {
	name: 'ContactCreateDialog',

	components: {
		CnDialog,
		ContactForm,
	},

	props: {
		/** Client uuid the new contact belongs to; pre-selects the client field. */
		client: {
			type: String,
			default: null,
		},

		/** Name typed into the picker, carried into the form so it is not retyped. */
		name: {
			type: String,
			default: '',
		},

		/**
		 * Field values to start the form with, e.g. what Paste or scan
		 * proposed (name, role, email, phone). Given, the dialog was opened on
		 * its own from the app root, so after Save it opens the new contact.
		 */
		values: {
			type: Object,
			default: null,
		},

		/**
		 * Opened from a page header (My work's New contact) rather than from a
		 * form that waits for the contact: after Save it closes and opens the
		 * new contact, as it does with proposed `values`.
		 */
		openAfterCreate: {
			type: Boolean,
			default: false,
		},
	},

	emits: ['created', 'close'],

	computed: {
		/**
		 * ContactForm reads its initial values from `contact`, so the typed
		 * term and the parent client are handed over that way.
		 *
		 * @return {object}
		 * @spec openspec/specs/lead-management/spec.md#requirement-linked-party-selection-on-the-create-form-mvp
		 */
		seed() {
			const seed = {}
			for (const field of ['name', 'role', 'email', 'phone']) {
				const value = this.values?.[field]
				if (typeof value === 'string' && value.trim() !== '')
					seed[field] = value
			}
			if (this.name) seed.name = this.name
			if (this.client) seed.client = this.client
			return seed
		},
	},

	methods: {
		/**
		 * Persist through the contact-first endpoint and hand the created
		 * object back, so a picker can select it immediately.
		 *
		 * @param {object} formData The raw create-form fields.
		 * @return {Promise<void>}
		 * @spec openspec/specs/lead-management/spec.md#requirement-linked-party-selection-on-the-create-form-mvp
		 * @spec openspec/specs/my-work/spec.md#requirement-quick-actions-on-my-work-req-mw-100
		 */
		async onSave(formData) {
			try {
				const created = await createWithContact('contact', formData)
				const id = created?.id || created?.['@self']?.id
				if (id) {
					this.$emit('created', created)
					if (this.values || this.openAfterCreate) {
						// Opened on its own (Paste or scan, or a page header): no form waits for it.
						this.$emit('close')
						this.$router
							?.push({ name: 'ContactDetail', params: { id } })
							?.catch?.(() => {})
					}
					return
				}
				showError(t('pipelinq', 'Failed to create contact.'))
			} catch (error) {
				showError(
					error?.response?.data?.error
						|| t('pipelinq', 'Failed to create contact.'),
				)
			}
		},
	},
}
</script>
