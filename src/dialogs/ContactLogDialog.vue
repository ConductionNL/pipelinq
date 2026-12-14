<!--
SPDX-License-Identifier: EUPL-1.2
Copyright (C) 2026 Conduction B.V.

Log a contact moment on a ticket (board PqTicketLogContact): the ticket it
belongs to, the channel, the direction as two choices, when (a date and a
time, filled with now), whether a phone call was transferred, the duration,
the subject, a one-line explanation with the result, the notes and the
customer, a picker that starts on the ticket's customer. Saves a ticket of
type interaction under the ticket the page is on, for the picked customer.

An `open-modal` action carries no object context, so the route names the
ticket. When the dialog closes after a save the page is asked to reload.

What the agent types is kept as a private draft (contactMomentDraftMixin, the
same draft as the client page's quick log), offered again when the dialog
opens on the same ticket.

@spec openspec/specs/contact-log-dialog/spec.md#requirement-a-contact-moment-is-logged-from-the-ticket-in-its-own-dialog
@spec openspec/specs/contact-log-dialog/spec.md#requirement-the-tickets-contact-dialog-keeps-a-draft
@spec openspec/changes/contact-log-result-and-transfer/tasks.md#task-1
-->
<template>
	<CnDialog
		:name="t('pipelinq', 'Log contact')"
		:eyebrow="eyebrow"
		:subtitle="
			t(
				'pipelinq',
				'A contact moment with the customer, saved with this ticket',
			)
		"
		width="form"
		data-testid="contact-log-dialog"
		@closing="close">
		<form class="contact-log" @submit.prevent="save">
			<section
				v-if="offeredDraft"
				class="contact-log__draft"
				:aria-label="t('pipelinq', 'Unsaved contact moment')"
				data-testid="contact-log-draft-offer">
				<AlertOutline class="contact-log__draft-icon" :size="18" />
				<span class="contact-log__draft-text">
					<strong>{{
						t('pipelinq', 'You were already working on this.')
					}}</strong>
					{{
						t(
							'pipelinq',
							'Unsaved contact moment, last changed at {time}. Only you can see it; after 7 days without a change it is removed.',
							{ time: offeredDraftClock },
						)
					}}
				</span>
				<span class="contact-log__draft-actions">
					<NcButton
						variant="primary"
						data-testid="contact-log-draft-restore"
						@click="restoreDraft">
						{{ t('pipelinq', 'Restore draft') }}
					</NcButton>
					<NcButton
						data-testid="contact-log-draft-discard"
						@click="discardDraft">
						{{ t('pipelinq', 'Discard') }}
					</NcButton>
				</span>
			</section>
			<p
				v-if="sessionEnded"
				class="contact-log__error"
				role="alert"
				data-testid="contact-log-session-ended">
				{{
					t(
						'pipelinq',
						'Your session has ended. Log in again in a new tab, then press Save here.',
					)
				}}
			</p>
			<p
				v-if="ticket"
				class="contact-log__parent contact-log__parent--block"
				data-testid="contact-log-parent">
				<LinkVariant class="contact-log__parent-icon" :size="16" />
				<!-- One span: the line is a flex row, and its gap would stand between the reference and the comma. -->
				<span>
					{{ t('pipelinq', 'Belongs to ticket') }}
					<strong>{{ ticket.reference || '' }}</strong><template
						v-if="ticket.title"
						>, {{ ticket.title }}</template
					>
				</span>
			</p>
			<div class="contact-log__row">
				<label class="contact-log__field">
					<span class="contact-log__label">{{
						t('pipelinq', 'Channel')
					}}</span>
					<select v-model="form.channel" data-testid="contact-log-channel">
						<option
							v-for="option in channels"
							:key="option.value"
							:value="option.value">
							{{ option.label }}
						</option>
					</select>
				</label>
				<fieldset class="contact-log__field">
					<legend class="contact-log__label">
						{{ t('pipelinq', 'Direction') }}
					</legend>
					<label
						v-for="option in directions"
						:key="option.value"
						class="contact-log__radio">
						<input
							v-model="form.direction"
							type="radio"
							name="contact-log-direction"
							:value="option.value"
							:data-testid="`contact-log-direction-${option.value}`" />
						{{ option.label }}
					</label>
				</fieldset>
				<fieldset
					v-if="isPhone"
					class="contact-log__field"
					data-testid="contact-log-transferred">
					<legend class="contact-log__label">
						{{ t('pipelinq', 'Transferred') }}
					</legend>
					<label
						v-for="option in transferChoices"
						:key="option.value"
						class="contact-log__radio">
						<input
							v-model="form.transferred"
							type="radio"
							name="contact-log-transferred"
							:value="option.value"
							:data-testid="`contact-log-transferred-${option.value}`" />
						{{ option.label }}
					</label>
					<span class="contact-log__hint">{{
						t('pipelinq', 'Only for Phone')
					}}</span>
				</fieldset>
			</div>
			<div class="contact-log__row">
				<div class="contact-log__field">
					<span class="contact-log__label">{{
						t('pipelinq', 'When')
					}}</span>
					<span class="contact-log__when">
						<input
							v-model="form.date"
							type="date"
							:aria-label="t('pipelinq', 'When')"
							data-testid="contact-log-date" />
						<input
							v-model="form.time"
							type="time"
							:aria-label="t('pipelinq', 'Time')"
							data-testid="contact-log-time" />
					</span>
					<span v-if="filledWithNow" class="contact-log__hint">{{
						t('pipelinq', 'Filled in with now')
					}}</span>
				</div>
				<div class="contact-log__field" data-testid="contact-log-duration">
					<CnDurationField
						:modelValue="form.duration || null"
						:inputLabel="t('pipelinq', 'Duration')"
						timer
						:autoStart="isPhone"
						@update:modelValue="(v) => (form.duration = v || '')" />
					<span class="contact-log__hint">{{
						t(
							'pipelinq',
							'Runs by itself as soon as the form opens with the Phone channel, also while you look up a customer. Stop fills in the duration; you can change it yourself.',
						)
					}}</span>
				</div>
			</div>
			<label class="contact-log__field">
				<span class="contact-log__label">{{
					t('pipelinq', 'Subject')
				}}</span>
				<input
					v-model="form.title"
					type="text"
					required
					data-testid="contact-log-subject" />
			</label>
			<div class="contact-log__pair">
				<label class="contact-log__field contact-log__field--wide">
					<span class="contact-log__label">{{
						t('pipelinq', 'Explanation')
					}}</span>
					<input
						v-model="form.description"
						type="text"
						data-testid="contact-log-explanation" />
				</label>
				<label class="contact-log__field contact-log__field--narrow">
					<span class="contact-log__label">{{
						t('pipelinq', 'Result')
					}}</span>
					<select v-model="form.outcome" data-testid="contact-log-result">
						<option
							v-for="option in results"
							:key="option.value"
							:value="option.value">
							{{ option.label }}
						</option>
					</select>
				</label>
			</div>
			<label class="contact-log__field">
				<span class="contact-log__label">{{ t('pipelinq', 'Notes') }}</span>
				<textarea
					v-model="form.notes"
					rows="4"
					data-testid="contact-log-notes" />
			</label>
			<div class="contact-log__field">
				<span class="contact-log__label" aria-hidden="true">{{
					t('pipelinq', 'Customer')
				}}</span>
				<NcSelect
					v-model="client"
					class="contact-log__client-select"
					data-testid="contact-log-client"
					:options="clientOptions"
					:filterable="false"
					:clearable="false"
					:loading="clientsLoading"
					:ariaLabelCombobox="t('pipelinq', 'Customer')"
					:placeholder="t('pipelinq', 'Choose a client')"
					label="label"
					@search="searchClients">
					<template #selected-option="option">
						<span class="contact-log__client">
							<span class="contact-log__initials" aria-hidden="true">{{
								initialsOf(option.label)
							}}</span>{{ option.label }}
						</span>
					</template>
					<template #option="option">
						<span class="contact-log__client">
							<span class="contact-log__initials" aria-hidden="true">{{
								initialsOf(option.label)
							}}</span>{{ option.label }}
						</span>
					</template>
				</NcSelect>
			</div>
			<p v-if="error" class="contact-log__error" role="alert">
				{{ error }}
			</p>
		</form>
		<template #actions>
			<NcButton data-testid="contact-log-cancel" @click="close">
				{{ t('pipelinq', 'Cancel') }}
			</NcButton>
			<NcButton
				variant="primary"
				:disabled="busy || form.title.trim() === ''"
				data-testid="contact-log-save"
				@click="save">
				<template #icon>
					<ContentSave class="contact-log__save-icon" :size="18" />
				</template>
				{{ t('pipelinq', 'Save contact moment') }}
			</NcButton>
		</template>
	</CnDialog>
</template>

<script>
import { CnDialog, CnDurationField } from '@conduction/nextcloud-vue'
import { emit } from '@nextcloud/event-bus'
import { translate as t } from '@nextcloud/l10n'
import { NcButton, NcSelect } from '@nextcloud/vue'
import AlertOutline from 'vue-material-design-icons/AlertOutline.vue'
import ContentSave from 'vue-material-design-icons/ContentSave.vue'
import LinkVariant from 'vue-material-design-icons/LinkVariant.vue'
import contactMomentDraftMixin from '../mixins/contactMomentDraftMixin.js'
import { draftChangedAt } from '../services/contactMomentDraft.js'
import { initialsOf } from '../services/userDisplayName.js'
import { useObjectStore } from '../store/modules/object.js'

/**
 * Two digits.
 *
 * @param {number} n The number.
 * @return {string}
 */
const pad = (n) => String(n).padStart(2, '0')

/**
 * The contact-log dialog on a ticket.
 *
 * @spec openspec/specs/contact-log-dialog/spec.md#requirement-a-contact-moment-is-logged-from-the-ticket-in-its-own-dialog
 */
export default {
	name: 'ContactLogDialog',
	components: {
		AlertOutline,
		CnDialog,
		CnDurationField,
		ContentSave,
		LinkVariant,
		NcButton,
		NcSelect,
	},

	mixins: [contactMomentDraftMixin],
	emits: ['close'],

	data() {
		const now = new Date()
		const date = `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}`
		const time = `${pad(now.getHours())}:${pad(now.getMinutes())}`
		return {
			ticket: null,
			// The customer the dialog opened on, filled in for the agent.
			openedClientId: null,
			client: null,
			clientResults: [],
			clientsLoading: false,
			busy: false,
			error: '',
			nowDate: date,
			nowTime: time,
			form: {
				channel: 'telefoon',
				direction: 'inbound',
				transferred: 'no',
				date,
				time,
				duration: '',
				title: '',
				description: '',
				outcome: 'handled',
				notes: '',
			},
		}
	},

	computed: {
		/**
		 * Where the dialog opened: on this ticket, for its customer.
		 *
		 * @return {object}
		 * @spec openspec/changes/archive/2026-11-12-contact-log-dialog-keeps-draft/tasks.md#task-3
		 */
		draftContext() {
			return {
				author: this.author,
				clientId: this.openedClientId,
				requestId: this.ticketId || null,
			}
		},

		/**
		 * A draft is offered on its ticket whatever customer it names: the
		 * dialog lets the agent change the customer.
		 *
		 * @return {object}
		 * @spec openspec/changes/archive/2026-11-12-contact-log-dialog-keeps-draft/tasks.md#task-3
		 */
		draftPickContext() {
			return { author: this.author, requestId: this.ticketId || null }
		},

		/**
		 * The channel and direction the dialog opens on.
		 *
		 * @return {object}
		 * @spec openspec/changes/archive/2026-11-12-contact-log-dialog-keeps-draft/tasks.md#task-3
		 */
		draftDefaults() {
			return { channel: 'telefoon', direction: 'inbound', outcome: 'handled' }
		},

		/**
		 * When the offered draft last changed, as the board writes it: the
		 * time of day, with the date when it was not today.
		 *
		 * @return {string}
		 * @spec openspec/changes/archive/2026-11-12-contact-log-dialog-keeps-draft/tasks.md#task-3
		 */
		offeredDraftClock() {
			const changed = new Date(draftChangedAt(this.offeredDraft))
			if (Number.isNaN(changed.getTime())) {
				return ''
			}
			const clock = `${pad(changed.getHours())}:${pad(changed.getMinutes())}`
			return changed.toDateString() === new Date().toDateString()
				? clock
				: `${changed.toLocaleDateString()} ${clock}`
		},

		/**
		 * The ticket the page is on.
		 *
		 * @return {string}
		 */
		ticketId() {
			const id = this.$route?.params?.id
			return typeof id === 'string' ? id : ''
		},

		/**
		 * "Contactmoment · PQ-2026-0417".
		 *
		 * @return {string}
		 */
		eyebrow() {
			const reference = this.ticket?.reference || ''
			return reference
				? t('pipelinq', 'Contact moment · {reference}', { reference })
				: t('pipelinq', 'Contact moment')
		},

		/**
		 * The channels of a contact moment, as the ticket schema spells them.
		 *
		 * @return {Array<{value: string, label: string}>}
		 */
		channels() {
			return [
				{ value: 'telefoon', label: t('pipelinq', 'Phone') },
				{ value: 'email', label: t('pipelinq', 'Email') },
				{ value: 'balie', label: t('pipelinq', 'Counter') },
				{ value: 'chat', label: t('pipelinq', 'Chat') },
				{ value: 'social', label: t('pipelinq', 'Social media') },
				{ value: 'brief', label: t('pipelinq', 'Letter') },
				{ value: 'sms', label: t('pipelinq', 'Text message') },
			]
		},

		/**
		 * Inbound or outbound.
		 *
		 * @return {Array<{value: string, label: string}>}
		 */
		directions() {
			return [
				{ value: 'inbound', label: t('pipelinq', 'Inbound') },
				{ value: 'outbound', label: t('pipelinq', 'Outbound') },
			]
		},

		/**
		 * Whether the contact is a phone call: only a call can be transferred,
		 * and only a call starts the clock by itself.
		 *
		 * @return {boolean}
		 * @spec openspec/changes/contact-log-result-and-transfer/tasks.md#task-1
		 */
		isPhone() {
			return this.form.channel === 'telefoon'
		},

		/**
		 * Transferred: yes or no.
		 *
		 * @return {Array<{value: string, label: string}>}
		 * @spec openspec/changes/contact-log-result-and-transfer/tasks.md#task-1
		 */
		transferChoices() {
			return [
				{ value: 'yes', label: t('pipelinq', 'Yes') },
				{ value: 'no', label: t('pipelinq', 'No') },
			]
		},

		/**
		 * The results the board offers, as the ticket's outcome values.
		 *
		 * @return {Array<{value: string, label: string}>}
		 * @spec openspec/changes/contact-log-result-and-transfer/tasks.md#task-1
		 */
		results() {
			return [
				{ value: 'handled', label: t('pipelinq', 'Handled') },
				{ value: 'referred', label: t('pipelinq', 'Referred') },
				{
					value: 'callbackRequest',
					label: t('pipelinq', 'Callback request'),
				},
				{ value: 'escalated', label: t('pipelinq', 'Escalation') },
			]
		},

		/**
		 * Whether the date and time still read as now.
		 *
		 * @return {boolean}
		 */
		filledWithNow() {
			return this.form.date === this.nowDate && this.form.time === this.nowTime
		},

		/**
		 * The customers to pick from: the picked one first, then the search
		 * results, each once.
		 *
		 * @return {Array<{id: string, label: string}>}
		 * @spec openspec/specs/contact-log-dialog/spec.md#requirement-the-customer-of-a-contact-moment-can-be-changed-in-the-dialog
		 */
		clientOptions() {
			const options = this.client ? [this.client] : []
			for (const result of this.clientResults) {
				if (!options.some((option) => option.id === result.id)) {
					options.push(result)
				}
			}
			return options
		},
	},

	watch: {
		/**
		 * Keeps the draft when the customer changes.
		 *
		 * @spec openspec/specs/contact-log-dialog/spec.md#requirement-the-tickets-contact-dialog-keeps-a-draft
		 */
		client() {
			this.scheduleDraft()
		},
	},

	/**
	 * Loads the ticket and the clients to pick from, then restores the draft.
	 *
	 * @spec openspec/specs/contact-log-dialog/spec.md#requirement-the-tickets-contact-dialog-keeps-a-draft
	 */
	async created() {
		await Promise.all([this.loadTicket(), this.searchClients('')])
		this.openedClientId = this.client?.id || null
		await this.loadDraft()
	},

	methods: {
		t,
		initialsOf,

		/**
		 * The form's fields as the ticket names them, for the draft.
		 *
		 * @return {object}
		 * @spec openspec/changes/archive/2026-11-12-contact-log-dialog-keeps-draft/tasks.md#task-3
		 */
		draftableForm() {
			return {
				title: this.form.title,
				channel: this.form.channel,
				direction: this.form.direction,
				duration: this.form.duration,
				description: this.form.description,
				outcome: this.form.outcome,
				channelMetadata: this.channelMetadata(),
				notes: this.form.notes,
				client: this.client?.id || null,
				parentTicket: this.ticketId || null,
			}
		},

		/**
		 * Put a restored draft back: its fields, and its customer when it
		 * names another one.
		 *
		 * @param {object} kept The fields the draft holds.
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-11-12-contact-log-dialog-keeps-draft/tasks.md#task-3
		 */
		async applyDraftForm(kept) {
			this.restoreDraftFields(kept)
			if (
				typeof kept.client === 'string'
				&& kept.client !== ''
				&& kept.client !== this.client?.id
			) {
				await this.restoreDraftClient(kept.client)
			}
		},

		/**
		 * Put back the draft's text fields.
		 *
		 * @param {object} kept The fields the draft holds.
		 * @spec openspec/changes/archive/2026-11-12-contact-log-dialog-keeps-draft/tasks.md#task-3
		 */
		restoreDraftFields(kept) {
			for (const key of [
				'title',
				'channel',
				'direction',
				'duration',
				'description',
				'outcome',
				'notes',
			]) {
				if (typeof kept[key] === 'string') {
					this.form[key] = kept[key]
				}
			}
			if (typeof kept.channelMetadata?.transferred === 'boolean') {
				this.form.transferred = kept.channelMetadata.transferred
					? 'yes'
					: 'no'
			}
		},

		/**
		 * The call's metadata: whether it was transferred, for a phone call
		 * only; null for any other channel, so no empty object is written.
		 *
		 * @return {object|null}
		 * @spec openspec/changes/contact-log-result-and-transfer/tasks.md#task-1
		 */
		channelMetadata() {
			return this.isPhone
				? { transferred: this.form.transferred === 'yes' }
				: null
		},

		/**
		 * Pick the draft's customer: from the results shown, else read by id;
		 * a customer that cannot be read keeps its id as its name.
		 *
		 * @param {string} clientId The draft's customer.
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-11-12-contact-log-dialog-keeps-draft/tasks.md#task-3
		 */
		async restoreDraftClient(clientId) {
			const known = this.clientResults.find((option) => option.id === clientId)
			if (known) {
				this.client = known
				return
			}
			try {
				const client = await useObjectStore().fetchObject('client', clientId)
				this.client = { id: clientId, label: client?.name || clientId }
			} catch {
				this.client = { id: clientId, label: clientId }
			}
		},

		/**
		 * Read the ticket and its customer's name.
		 *
		 * @return {Promise<void>}
		 *
		 * @spec openspec/specs/contact-log-dialog/spec.md#requirement-the-customer-of-a-contact-moment-can-be-changed-in-the-dialog
		 */
		async loadTicket() {
			if (!this.ticketId) {
				return
			}
			const store = useObjectStore()
			try {
				this.ticket =
					(await store.fetchObject('ticket', this.ticketId)) || null
				await this.prefillTicketClient(store)
			} catch {
				this.ticket = null
			}
		},

		/**
		 * Pick the ticket's customer, named, when none was picked yet.
		 *
		 * @param {object} store The object store.
		 * @return {Promise<void>}
		 * @spec openspec/specs/contact-log-dialog/spec.md#requirement-a-contact-moment-is-logged-from-the-ticket-in-its-own-dialog
		 */
		async prefillTicketClient(store) {
			const clientId = this.ticket?.client
			if (
				typeof clientId !== 'string'
				|| clientId === ''
				|| this.client !== null
			) {
				return
			}
			const client = await store.fetchObject('client', clientId)
			this.client = { id: clientId, label: client?.name || clientId }
		},

		/**
		 * The contact moment to save: a ticket of type interaction under this
		 * ticket, for the picked customer, with its result and, for a call,
		 * whether it was transferred.
		 *
		 * @return {object}
		 * @spec openspec/specs/contact-log-dialog/spec.md#requirement-a-contact-moment-is-logged-from-the-ticket-in-its-own-dialog
		 * @spec openspec/changes/contact-log-result-and-transfer/tasks.md#task-1
		 */
		payload() {
			const when = new Date(`${this.form.date}T${this.form.time || '00:00'}`)
			const object = {
				ticketType: 'interaction',
				parentTicket: this.ticketId,
				channel: this.form.channel,
				direction: this.form.direction,
				occurredAt: Number.isNaN(when.getTime())
					? new Date().toISOString()
					: when.toISOString(),

				title: this.form.title.trim(),
				outcome: this.form.outcome,
				notes: this.form.notes.trim(),
			}
			if (this.form.description.trim() !== '') {
				object.description = this.form.description.trim()
			}
			const metadata = this.channelMetadata()
			if (metadata) {
				object.channelMetadata = metadata
			}
			if (this.form.duration.trim() !== '') {
				object.duration = this.form.duration.trim()
			}
			if (this.client && this.client.id) {
				object.client = this.client.id
			}
			return object
		},

		/**
		 * Read the customers whose name matches what is typed in the picker.
		 *
		 * @param {string} term What is typed; empty lists the first customers.
		 * @return {Promise<void>}
		 * @spec openspec/specs/contact-log-dialog/spec.md#requirement-the-customer-of-a-contact-moment-can-be-changed-in-the-dialog
		 */
		async searchClients(term) {
			const params = { _limit: 20 }
			if (typeof term === 'string' && term.trim() !== '') {
				params._search = term.trim()
			}
			this.clientsLoading = true
			try {
				const results = await useObjectStore().fetchCollectionForOptions(
					'client',
					params,
				)
				this.clientResults = (Array.isArray(results) ? results : [])
					.map((client) => ({
						id: client?.id || client?.['@self']?.id || '',
						label: client?.name || '',
					}))
					.filter((client) => client.id !== '' && client.label !== '')
			} finally {
				this.clientsLoading = false
			}
		},

		/**
		 * Save the contact moment and close.
		 *
		 * @return {Promise<void>}
		 *
		 * @spec openspec/specs/contact-log-dialog/spec.md#requirement-the-tickets-contact-dialog-keeps-a-draft
		 */
		async save() {
			if (this.busy || this.form.title.trim() === '') {
				return
			}
			this.busy = true
			this.error = ''
			try {
				await this.saveContactMoment(this.payload())
				emit('cn:page:refresh', {})
				this.$emit('close')
			} catch (error) {
				this.error = error?.sessionEnded
					? ''
					: t('pipelinq', 'The contact moment is not saved. Try again.')
			} finally {
				this.busy = false
			}
		},

		/**
		 * Close without saving.
		 */
		close() {
			this.$emit('close')
		},
	},
}
</script>

<style scoped>
.contact-log {
	display: flex;
	flex-direction: column;
	gap: 16px;
}

.contact-log__row {
	display: grid;
	grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
	gap: 16px;
}

.contact-log__field {
	display: flex;
	flex-direction: column;
	gap: 6px;
	min-width: 0;
	margin: 0;
	padding: 0;
	border: 0;
}

.contact-log__pair {
	display: flex;
	flex-wrap: wrap;
	gap: 14px;
}

.contact-log__field--wide {
	flex: 1 1 260px;
}

.contact-log__field--narrow {
	flex: 1 1 200px;
}

.contact-log__label {
	font-size: 14px;
	font-weight: 600;
}

.contact-log__when {
	display: flex;
	gap: 8px;
}

.contact-log__radio {
	display: inline-flex;
	align-items: center;
	gap: 6px;
	margin-inline-end: 16px;
}

.contact-log__hint {
	font-size: 13px;
	color: var(--color-text-maxcontrast);
	margin: 0;
}

.contact-log__parent {
	display: flex;
	align-items: center;
	gap: 10px;
	margin: 0;
	padding: 10px 14px;
	border-radius: var(--cn-board-control-radius, 8px);
	background: var(--cn-board-sunken-ground, var(--color-background-hover));
	font-size: 14px;
}

.contact-log__parent-icon {
	display: inline-flex;
	color: var(--color-text-maxcontrast);
}

.contact-log__field input:not([type='radio']):not(.vs__search),
.contact-log__field select,
.contact-log__field textarea {
	box-sizing: border-box;
	width: 100%;
	min-height: 40px;
	margin: 0;
	border: 1px solid var(--color-border-maxcontrast);
	border-radius: var(--border-radius-element, 8px);
}

.contact-log__field textarea {
	min-height: 118px;
}

/* As specific as the field rule above that sets every input to width 100%,
   and later, so the time input keeps its own width and the row fits. */
.contact-log__field .contact-log__when input[type='date'] {
	flex: 1 1 auto;
	min-width: 0;
}

.contact-log__field .contact-log__when input[type='time'] {
	/* Its own width: "09:41" in one locale, "09:41 AM" in another. */
	width: auto;
	flex: none;
}

.contact-log__client-select {
	width: 100%;
}

.contact-log__client {
	display: flex;
	align-items: center;
	gap: 8px;
}

.contact-log__initials {
	display: inline-flex;
	align-items: center;
	justify-content: center;
	width: 28px;
	height: 28px;
	border-radius: 50%;
	background: var(--color-background-hover);
	font-size: 12px;
	font-weight: 700;
}

.contact-log__draft {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	gap: 10px 14px;
	padding: 12px 14px;
	border-radius: 10px;
	background: var(--cn-board-notice-bg, var(--nl-color-orange-light, #fff4de));
	color: var(--cn-board-notice-ink, var(--color-warning-text, #7a4f00));
	font-size: 14px;
}

.contact-log__draft-icon {
	display: inline-flex;
	flex: none;
}

.contact-log__draft-text {
	flex: 1 1 260px;
	line-height: 1.5;
}

.contact-log__draft-actions {
	display: flex;
	gap: 8px;
}

.contact-log__error {
	color: var(--color-text-error, var(--color-error-text));
	margin: 0;
}
</style>
