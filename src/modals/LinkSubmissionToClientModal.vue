<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
  -
  - Link a ticket to a client and a contact person (PqConvertRequest). Shows
  - the submission as the visitor sent it, offers a new or an existing client
  - and contact (suggesting the client with the typed organisation name and the
  - contact with the typed e-mail), and can create a lead. The writes run as
  - the signed-in colleague; the plan lives in utils/submissionLink.js.
  -->
<template>
	<CnDialog
		width="wizard"
		:name="t('pipelinq', 'Link to a client')"
		size="normal"
		@closing="$emit('close')">
		<div class="link-submission">
			<NcLoadingIcon v-if="loading" />
			<template v-else-if="ticket">
				<section class="link-submission__sent">
					<h3>{{ t('pipelinq', 'The submission, as sent') }}</h3>
					<dl>
						<div
							v-for="row in sentRows"
							:key="row.label"
							class="link-submission__fact"
							:class="{ 'link-submission__fact--wide': row.wide }">
							<dt>{{ row.label }}</dt>
							<dd>{{ row.value }}</dd>
						</div>
					</dl>
				</section>

				<section class="link-submission__choice">
					<h3>{{ t('pipelinq', 'Client') }}</h3>
					<NcCheckboxRadioSwitch
						v-model="clientMode"
						type="radio"
						value="new"
						name="link-client">
						{{
							t('pipelinq', 'New client "{name}"', {
								name: plannedClientName,
							})
						}}
					</NcCheckboxRadioSwitch>
					<NcCheckboxRadioSwitch
						v-model="clientMode"
						type="radio"
						value="existing"
						name="link-client">
						{{ t('pipelinq', 'Link an existing client') }}
					</NcCheckboxRadioSwitch>
					<p v-if="suggestedClient" class="link-submission__hint">
						{{
							t(
								'pipelinq',
								'A client with this name already exists: {name}',
								{ name: suggestedClient.name },
							)
						}}
					</p>
					<CnPartyPicker
						v-if="clientMode === 'existing'"
						v-model="clientId"
						:inputLabel="t('pipelinq', 'Search an existing client')"
						:selectedLabel="
							suggestedClient && clientId === suggestedClient.id
								? suggestedClient.name
								: ''
						"
						:sources="clientSources" />
				</section>

				<section class="link-submission__choice">
					<h3>{{ t('pipelinq', 'Contact person') }}</h3>
					<NcCheckboxRadioSwitch
						v-model="contactMode"
						type="radio"
						value="new"
						name="link-contact">
						{{
							t('pipelinq', 'New contact person "{name}"', {
								name: plannedContactName,
							})
						}}
					</NcCheckboxRadioSwitch>
					<NcCheckboxRadioSwitch
						v-model="contactMode"
						type="radio"
						value="existing"
						name="link-contact">
						{{ t('pipelinq', 'Link an existing contact person') }}
					</NcCheckboxRadioSwitch>
					<p v-if="suggestedContact" class="link-submission__hint">
						{{
							t(
								'pipelinq',
								'A contact person with this e-mail address already exists: {name}',
								{ name: suggestedContact.name },
							)
						}}
					</p>
					<CnPartyPicker
						v-if="contactMode === 'existing'"
						v-model="contactId"
						:inputLabel="
							t('pipelinq', 'Search an existing contact person')
						"
						:selectedLabel="
							suggestedContact && contactId === suggestedContact.id
								? suggestedContact.name
								: ''
						"
						:sources="contactSources" />
				</section>

				<section class="link-submission__choice">
					<h3>{{ t('pipelinq', 'Lead') }}</h3>
					<NcCheckboxRadioSwitch v-model="createLead">
						{{ t('pipelinq', 'Create a lead in the pipeline') }}
					</NcCheckboxRadioSwitch>
				</section>

				<NcNoteCard v-if="error" type="error">
					{{ error }}
				</NcNoteCard>
			</template>
			<NcNoteCard v-else type="error">
				{{ t('pipelinq', 'This ticket could not be read.') }}
			</NcNoteCard>
		</div>

		<template #actions>
			<NcButton @click="$emit('close')">
				{{ t('pipelinq', 'Cancel') }}
			</NcButton>
			<NcButton
				variant="primary"
				:disabled="!canLink || linking"
				@click="link">
				{{ linking ? t('pipelinq', 'Linking…') : t('pipelinq', 'Link') }}
			</NcButton>
		</template>
	</CnDialog>
</template>

<script>
import { CnDialog, CnPartyPicker } from '@conduction/nextcloud-vue'
import axios from '@nextcloud/axios'
import { showSuccess, showWarning } from '@nextcloud/dialogs'
import { generateUrl } from '@nextcloud/router'
import {
	NcButton,
	NcCheckboxRadioSwitch,
	NcLoadingIcon,
	NcNoteCard,
} from '@nextcloud/vue'
import { createWithContact } from '../services/contactSyncApi.js'
import { linkPlan, runLinkPlan, submittedParty } from '../utils/submissionLink.js'

/**
 * A submitted page address as people read it: without its scheme or a trailing slash.
 *
 * @param {string} page The page address as submitted.
 * @return {string} The address to show.
 * @spec openspec/specs/unify-ticket-supertype/spec.md#requirement-a-colleague-links-a-submission-to-a-client-and-a-contact-in-one-step
 */
export function readablePage(page) {
	return String(page || '')
		.replace(/^https?:\/\//, '')
		.replace(/(.)\/$/, '$1')
}

/**
 * The OpenRegister object collection URL of a pipelinq schema.
 *
 * @param {string} schema The schema slug.
 * @return {string} The URL.
 */
function collectionUrl(schema) {
	return generateUrl(`/apps/openregister/api/objects/pipelinq/${schema}`)
}

/**
 * The first row of a pipelinq collection that matches a filter, or null.
 *
 * @param {string} schema The schema slug.
 * @param {object} params The filter.
 * @return {Promise<object|null>} The row.
 */
async function firstMatch(schema, params) {
	try {
		const { data } = await axios.get(collectionUrl(schema), {
			params: { ...params, _limit: 1 },
		})
		return (data?.results || [])[0] || null
	} catch {
		return null
	}
}

/**
 * @param {string} ticketId The ticket.
 * @return {Promise<object|null>} The ticket, or null when it cannot be read.
 */
async function readTicket(ticketId) {
	try {
		const { data } = await axios.get(
			`${collectionUrl('ticket')}/${encodeURIComponent(ticketId)}`,
		)
		return data
	} catch {
		return null
	}
}

/**
 * @param {object} match A matched client or contact.
 * @return {{id: string, name: string}} Its id and name.
 */
function partyRef(match) {
	return { id: String(match.id ?? match['@self']?.id), name: match.name }
}

export default {
	name: 'LinkSubmissionToClientModal',

	components: {
		CnPartyPicker,
		NcButton,
		NcCheckboxRadioSwitch,
		CnDialog,
		NcLoadingIcon,
		NcNoteCard,
	},

	props: {
		/** The ticket to link. */
		ticketId: {
			type: String,
			required: true,
		},
	},

	emits: ['close'],

	data() {
		return {
			loading: true,
			ticket: null,
			clientMode: 'new',
			clientId: null,
			contactMode: 'new',
			contactId: null,
			createLead: false,
			suggestedClient: null,
			suggestedContact: null,
			linking: false,
			error: '',
		}
	},

	computed: {
		/** @spec openspec/specs/unify-ticket-supertype/spec.md#requirement-a-colleague-links-a-submission-to-a-client-and-a-contact-in-one-step */
		party() {
			return submittedParty(this.ticket)
		},

		/** @spec openspec/specs/unify-ticket-supertype/spec.md#requirement-a-colleague-links-a-submission-to-a-client-and-a-contact-in-one-step */
		sentRows() {
			const rows = [
				[t('pipelinq', 'Name'), this.party.name],
				[t('pipelinq', 'Email'), this.party.email],
				[t('pipelinq', 'Phone'), this.party.phone],
				[t('pipelinq', 'Organisation'), this.party.organisation],
				[t('pipelinq', 'Page'), readablePage(this.party.page)],
				[t('pipelinq', 'Message'), this.ticket?.description || '', true],
			]
			return rows
				.filter(([, value]) => value)
				.map(([label, value, wide = false]) => ({ label, value, wide }))
		},

		/** @spec openspec/specs/unify-ticket-supertype/spec.md#requirement-a-colleague-links-a-submission-to-a-client-and-a-contact-in-one-step */
		plannedClientName() {
			return this.party.organisation || this.party.name || this.party.email
		},

		/** @spec openspec/specs/unify-ticket-supertype/spec.md#requirement-a-colleague-links-a-submission-to-a-client-and-a-contact-in-one-step */
		plannedContactName() {
			return this.party.name || this.party.email
		},

		/** @spec openspec/specs/unify-ticket-supertype/spec.md#requirement-a-colleague-links-a-submission-to-a-client-and-a-contact-in-one-step */
		clientSources() {
			return [
				{
					id: 'client',
					register: 'pipelinq',
					schema: 'client',
					label: t('pipelinq', 'Client'),
					title: '{name}',
					secondary: '{email}',
				},
			]
		},

		/** @spec openspec/specs/unify-ticket-supertype/spec.md#requirement-a-colleague-links-a-submission-to-a-client-and-a-contact-in-one-step */
		contactSources() {
			return [
				{
					id: 'contact',
					register: 'pipelinq',
					schema: 'contact',
					label: t('pipelinq', 'Contact person'),
					title: '{name}',
					secondary: '{email}',
				},
			]
		},

		/** @spec openspec/specs/unify-ticket-supertype/spec.md#requirement-a-colleague-links-a-submission-to-a-client-and-a-contact-in-one-step */
		canLink() {
			if (!this.ticket) {
				return false
			}
			if (
				this.clientMode === 'existing'
					? !this.clientId
					: !this.plannedClientName
			) {
				return false
			}
			return this.contactMode === 'existing'
				? Boolean(this.contactId)
				: Boolean(this.plannedContactName)
		},
	},

	async created() {
		await this.load()
	},

	methods: {
		/**
		 * Read the ticket and look for a client and a contact that already match.
		 *
		 * @spec openspec/specs/unify-ticket-supertype/spec.md#requirement-a-colleague-links-a-submission-to-a-client-and-a-contact-in-one-step
		 */
		async load() {
			this.ticket = await readTicket(this.ticketId)
			if (this.ticket) {
				await this.suggestParties()
			}
			this.loading = false
		},

		/**
		 * @return {Promise<Array<object|null>>} The client named like the submitted
		 *   organisation and the contact with the submitted e-mail address, read together.
		 * @spec openspec/specs/unify-ticket-supertype/spec.md#requirement-a-colleague-links-a-submission-to-a-client-and-a-contact-in-one-step
		 */
		partyMatches() {
			return Promise.all([
				this.party.organisation
					? firstMatch('client', { name: this.party.organisation })
					: null,
				this.party.email
					? firstMatch('contact', { email: this.party.email })
					: null,
			])
		},

		/**
		 * Suggest the existing client named like the submitted organisation
		 * and the contact with the submitted e-mail address.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/unify-ticket-supertype/spec.md#requirement-a-colleague-links-a-submission-to-a-client-and-a-contact-in-one-step
		 */
		async suggestParties() {
			const [client, contact] = await this.partyMatches()
			if (client) {
				this.suggestedClient = partyRef(client)
				this.clientMode = 'existing'
				this.clientId = this.suggestedClient.id
			}
			if (contact) {
				this.suggestedContact = partyRef(contact)
				this.contactMode = 'existing'
				this.contactId = this.suggestedContact.id
			}
		},

		/**
		 * Run the plan the choices make, then close.
		 *
		 * @spec openspec/specs/unify-ticket-supertype/spec.md#requirement-a-colleague-links-a-submission-to-a-client-and-a-contact-in-one-step
		 */
		async link() {
			this.linking = true
			this.error = ''
			try {
				const plan = linkPlan({
					ticket: this.ticket,
					client: { mode: this.clientMode, id: this.clientId },
					contact: { mode: this.contactMode, id: this.contactId },
					lead: this.createLead,
				})
				const result = await runLinkPlan(plan, this.ticketId, {
					createParty: (type, data) => createWithContact(type, data),
					patchTicket: (id, data) =>
						axios.patch(
							`${collectionUrl('ticket')}/${encodeURIComponent(id)}`,
							data,
						),
					defaultPipeline: async () => {
						const row = await firstMatch('pipeline', { isDefault: true })
						return row ? String(row.id ?? row['@self']?.id ?? '') : ''
					},
					createLead: async (data) =>
						(await axios.post(collectionUrl('lead'), data)).data,
				})
				if (result.leadSkipped) {
					showWarning(
						t(
							'pipelinq',
							'Linked. No lead was made: there is no default pipeline.',
						),
					)
				} else {
					showSuccess(
						t('pipelinq', 'The submission is linked to the client.'),
					)
				}
				this.$emit('close')
				window.location.reload()
			} catch (error) {
				this.error =
					error?.response?.data?.message
					|| error?.message
					|| t(
						'pipelinq',
						'Linking failed; nothing was changed on the ticket.',
					)
			} finally {
				this.linking = false
			}
		},
	},
}
</script>

<style scoped>
.link-submission {
	display: flex;
	flex-direction: column;
	gap: 20px;
	padding: 4px 0 8px;
}

.link-submission h3 {
	margin: 0;
	font-size: 15px;
	font-weight: 700;
	line-height: normal;
}

.link-submission__sent {
	display: flex;
	flex-direction: column;
	gap: 12px;
	padding: 16px 18px;
	border: 1px solid var(--color-background-dark);
	border-radius: 10px;
	background: var(--cn-board-sunken-ground, var(--color-background-hover));
}

.link-submission__sent h3 {
	font-size: 13px;
	letter-spacing: 0.06em;
	text-transform: uppercase;
	/* A theme may colour every h3; the eyebrow stays muted. */
	color: var(--color-text-maxcontrast) !important;
}

.link-submission__sent dl {
	display: grid;
	grid-template-columns: repeat(auto-fit, minmax(190px, 1fr));
	gap: 12px 20px;
	margin: 0;
	font-size: 14px;
}

.link-submission__fact {
	display: flex;
	flex-direction: column;
	gap: 2px;
	min-width: 0;
}

.link-submission__fact--wide {
	grid-column: 1 / -1;
}

/* Nextcloud's core dt/dd box (130px, end-aligned, padded) would push each label away from its value. */
.link-submission__sent dt {
	width: auto;
	padding: 0;
	text-align: start;
	font-size: 13px;
	color: var(--color-text-maxcontrast);
}

.link-submission__sent dd {
	margin: 0;
	padding: 0;
	overflow-wrap: anywhere;
	white-space: pre-line;
}

.link-submission__choice {
	display: flex;
	flex-direction: column;
	gap: 10px;
	margin: 0;
	padding: 14px 16px;
	border: 1px solid var(--color-border);
	border-radius: 10px;
}

.link-submission__hint {
	margin: 0;
	font-size: 14px;
	color: var(--color-text-maxcontrast);
}
</style>
