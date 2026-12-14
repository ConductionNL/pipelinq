<!--
  - SPDX-License-Identifier: EUPL-1.2
  - SPDX-FileCopyrightText: 2026 Conduction B.V.
  -
  - RecordAcceptanceModal records that the client accepted the lead's sent
  - quote, when they said so on the phone, by mail or on paper (board
  - zuidwaard/PqLead, "Akkoord vastleggen"). Opened by the record-acceptance
  - header action on LeadDetail; the lead comes from the route. Writes the
  - name and the moment on the quote and runs its accept transition, as the
  - user. A client who accepts in the portal does the same themselves.
  -->
<template>
	<CnDialog
		:name="t('pipelinq', 'Record acceptance')"
		data-testid="acceptance-dialog"
		@closing="$emit('close')">
		<div class="acceptance-modal">
			<p v-if="loading">
				{{ t('pipelinq', 'Loading the quote') }}
			</p>
			<p v-else-if="!quote && !done" data-testid="acceptance-no-quote">
				{{
					t(
						'pipelinq',
						'This lead has no sent quote that waits for the client.',
					)
				}}
			</p>
			<template v-else-if="!done">
				<p data-testid="acceptance-quote">
					{{
						t('pipelinq', 'The client accepts quote {number}.', {
							number: quote.number || quote.title || '',
						})
					}}
				</p>
				<NcTextField
					v-model="name"
					:label="t('pipelinq', 'Name of who accepted')"
					data-testid="acceptance-name" />
			</template>
			<p v-else role="status" data-testid="acceptance-done">
				{{
					t('pipelinq', 'Quote {number} is accepted.', {
						number: quote.number || quote.title || '',
					})
				}}
			</p>
			<p v-if="error" class="acceptance-modal__error" role="alert">
				{{ error }}
			</p>
		</div>
		<template #actions>
			<NcButton @click="$emit('close')">
				{{ done ? t('pipelinq', 'Close') : t('pipelinq', 'Cancel') }}
			</NcButton>
			<NcButton
				v-if="quote && !done"
				variant="primary"
				:disabled="saving || name.trim() === ''"
				data-testid="acceptance-save"
				@click="save">
				{{ t('pipelinq', 'Record acceptance') }}
			</NcButton>
		</template>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import { emit } from '@nextcloud/event-bus'
import { NcButton, NcTextField } from '@nextcloud/vue'
import { fetchWaitingQuote, recordAcceptance } from '../services/quoteAcceptance.js'

export default {
	name: 'RecordAcceptanceModal',
	components: { CnDialog, NcButton, NcTextField },

	props: {
		/** The lead; read from the route on a lead page when not given. */
		leadId: {
			type: String,
			default: '',
		},
	},

	emits: ['close'],

	data() {
		return {
			loading: true,
			quote: null,
			name: '',
			saving: false,
			done: false,
			error: '',
		}
	},

	computed: {
		/**
		 * @return {string} The lead: the prop, else the route's id on a lead page.
		 */
		resolvedLeadId() {
			if (this.leadId) {
				return this.leadId
			}
			const path = this.$route?.path || ''
			return path.startsWith('/leads/') ? this.$route?.params?.id || '' : ''
		},
	},

	async mounted() {
		try {
			this.quote = await fetchWaitingQuote(this.resolvedLeadId)
		} catch {
			this.error = t('pipelinq', 'The quote could not be read.')
		} finally {
			this.loading = false
		}
	},

	methods: {
		/** Store the acceptance and refresh the page. */
		async save() {
			this.saving = true
			this.error = ''
			try {
				await recordAcceptance(this.quote, this.name)
				this.done = true
				emit('cn:page:refresh', {})
			} catch {
				this.error = t('pipelinq', 'The acceptance could not be recorded.')
			} finally {
				this.saving = false
			}
		},
	},
}
</script>

<style scoped>
.acceptance-modal {
	display: flex;
	flex-direction: column;
	gap: 12px;
	padding-bottom: 8px;
}

.acceptance-modal__error {
	color: var(--color-error-text);
}
</style>
