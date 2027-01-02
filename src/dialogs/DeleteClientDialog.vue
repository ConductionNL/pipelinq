<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- SPDX-FileCopyrightText: 2026 Conduction B.V. -->
<!--
  DeleteClientDialog: confirms deleting a client and, when it has linked
  contact persons, open leads or open requests, names them first. Its own
  file per ADR-004 (modal-isolation).
  @spec openspec/specs/client-management/spec.md#requirement-client-deletion
-->
<template>
	<CnDialog
		:name="t('pipelinq', 'Delete client')"
		:open="true"
		size="normal"
		data-testid="client-delete-dialog"
		@closing="$emit('close')">
		<NcLoadingIcon v-if="loading" :size="32" />
		<template v-else>
			<p>
				{{
					t(
						'pipelinq',
						'Are you sure you want to permanently delete {name}?',
						{ name: clientName },
					)
				}}
			</p>
			<div v-if="impact.contacts.length" data-testid="client-delete-contacts">
				<p>
					{{ contactsText }}
				</p>
			</div>
			<div v-if="impact.leads.length" data-testid="client-delete-leads">
				<p>
					{{ leadsText }}
				</p>
			</div>
			<div v-if="impact.requests.length" data-testid="client-delete-requests">
				<p>
					{{ requestsText }}
				</p>
			</div>
		</template>
		<template #actions>
			<NcButton @click="$emit('close')">
				{{ t('pipelinq', 'Cancel') }}
			</NcButton>
			<NcButton
				variant="error"
				:disabled="loading || deleting"
				data-testid="client-delete-confirm"
				@click="confirm">
				{{ t('pipelinq', 'Delete') }}
			</NcButton>
		</template>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import axios from '@nextcloud/axios'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { generateUrl } from '@nextcloud/router'
import { NcButton, NcLoadingIcon } from '@nextcloud/vue'
import { listResults, summariseImpact } from '../utils/clientDeleteImpact.js'

const OR = '/apps/openregister/api/objects/pipelinq'

export default {
	name: 'DeleteClientDialog',
	components: { CnDialog, NcButton, NcLoadingIcon },

	props: {
		/** The client's object id (the page passes `@objectId`). */
		clientId: { type: String, default: '' },
		/** The client's display name, when the page has it. */
		clientName: { type: String, default: '' },
	},

	emits: ['close'],

	data() {
		return {
			loading: true,
			deleting: false,
			impact: { contacts: [], leads: [], requests: [], isEmpty: true },
			leadRows: [],
		}
	},

	computed: {
		/** The warning naming the linked contact persons. */
		contactsText() {
			const count = this.impact.contacts.length
			const names = this.impact.contacts.join(', ')
			return n(
				'pipelinq',
				'This client has {count} linked contact person: {names}. They stay, but no longer belong to a client.',
				'This client has {count} linked contact persons: {names}. They stay, but no longer belong to a client.',
				count,
				{ count, names },
			)
		},

		/** The warning naming the open leads. */
		leadsText() {
			const count = this.impact.leads.length
			const names = this.impact.leads.join(', ')
			return n(
				'pipelinq',
				'This client has {count} open lead: {names}. It keeps its data, but the client is cleared.',
				'This client has {count} open leads: {names}. They keep their data, but the client is cleared.',
				count,
				{ count, names },
			)
		},

		/** The warning naming the open requests. */
		requestsText() {
			const count = this.impact.requests.length
			const names = this.impact.requests.join(', ')
			return n(
				'pipelinq',
				'This client has {count} open request: {names}.',
				'This client has {count} open requests: {names}.',
				count,
				{ count, names },
			)
		},
	},

	async mounted() {
		await this.load()
	},

	methods: {
		/**
		 * Look up what is linked to the client.
		 */
		async load() {
			const get = async (schema) => {
				try {
					const { data } = await axios.get(
						generateUrl(`${OR}/${schema}`),
						{ params: { client: this.clientId, _limit: 200 } },
					)
					return listResults(data)
				} catch {
					return []
				}
			}
			const [contacts, leads, requests] = await Promise.all([
				get('contact'),
				get('lead'),
				get('ticket'),
			])
			this.leadRows = leads
			this.impact = summariseImpact({
				contacts,
				leads,
				requests: requests.filter(
					(t) => !t.ticketType || t.ticketType === 'request',
				),
			})
			this.loading = false
		},

		/**
		 * Clear the client on its leads, then delete the client and leave the page.
		 */
		async confirm() {
			this.deleting = true
			try {
				for (const lead of this.leadRows) {
					await axios.patch(generateUrl(`${OR}/lead/${lead.id}`), {
						client: null,
					})
				}
				await axios.delete(generateUrl(`${OR}/client/${this.clientId}`))
				showSuccess(t('pipelinq', 'Client deleted.'))
				this.$emit('close')
				this.$router?.push({ name: 'Clients' }).catch(() => {})
			} catch {
				showError(t('pipelinq', 'Could not delete this client.'))
				this.deleting = false
			}
		},
	},
}
</script>
