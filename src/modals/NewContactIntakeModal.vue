<!--
  - SPDX-License-Identifier: EUPL-1.2
  - SPDX-FileCopyrightText: 2026 Conduction B.V.
  -
  - NewContactIntakeModal collects the minimal data needed to create a new
  - contact on the back of an unmatched CTI screen-pop, laid out as board
  - PqCallNewContact: the call and its queue over the title, why the form
  - is open, name and phone, e-mail and organisation, notes, and what happens
  - after Create contact. Below the form, the earlier contacts from the
  - caller's number (contact-moments-phone-lookup, REQ-CHP-001).
  -
  - @spec openspec/changes/archive/2026-06-14-cti-screenpop-adapter/tasks.md#task-5.2
  -->
<template>
	<CnDialog
		:name="t('pipelinq', 'New contact from incoming call')"
		:eyebrow="eyebrow"
		:subtitle="subtitle"
		width="form"
		data-testid="cti-intake-dialog"
		@closing="$emit('close')">
		<form class="cti-intake" @submit.prevent="submit">
			<CnNoteCard
				type="warning"
				class="cti-intake__wide"
				:text="
					t(
						'pipelinq',
						'No contact found for {number}. Fill in what the caller tells you; the number is already there.',
						{ number: shownNumber },
					)
				" />
			<div class="cti-intake__field">
				<label for="cti-intake-name" class="cti-intake__label">{{
					t('pipelinq', 'Name')
				}}</label>
				<NcTextField
					id="cti-intake-name"
					v-model="form.name"
					:label="t('pipelinq', 'Name')"
					:placeholder="t('pipelinq', 'Full name')"
					required
					labelOutside
					data-testid="cti-intake-name" />
			</div>
			<div class="cti-intake__field">
				<label for="cti-intake-phone" class="cti-intake__label"
					>{{ t('pipelinq', 'Phone')
					}}<span class="cti-intake__optional"
						>&nbsp;{{ t('pipelinq', '(optional)') }}</span
					></label
				>
				<NcTextField
					id="cti-intake-phone"
					v-model="form.phone"
					:label="t('pipelinq', 'Phone')"
					:placeholder="t('pipelinq', 'Phone number')"
					labelOutside
					data-testid="cti-intake-phone" />
			</div>
			<div class="cti-intake__field">
				<label for="cti-intake-email" class="cti-intake__label"
					>{{ t('pipelinq', 'E-mail')
					}}<span class="cti-intake__optional"
						>&nbsp;{{ t('pipelinq', '(optional)') }}</span
					></label
				>
				<NcTextField
					id="cti-intake-email"
					v-model="form.email"
					:label="t('pipelinq', 'E-mail')"
					type="email"
					:placeholder="t('pipelinq', 'name@example.com')"
					labelOutside
					data-testid="cti-intake-email" />
			</div>
			<div class="cti-intake__field">
				<label for="cti-intake-organisation" class="cti-intake__label"
					>{{ t('pipelinq', 'Organisation')
					}}<span class="cti-intake__optional"
						>&nbsp;{{ t('pipelinq', '(optional)') }}</span
					></label
				>
				<NcTextField
					id="cti-intake-organisation"
					v-model="form.organisation"
					:label="t('pipelinq', 'Organisation')"
					:placeholder="t('pipelinq', 'Company or organisation')"
					labelOutside
					data-testid="cti-intake-organisation" />
			</div>
			<div class="cti-intake__field cti-intake__wide">
				<label for="cti-intake-notes" class="cti-intake__label"
					>{{ t('pipelinq', 'Notes')
					}}<span class="cti-intake__optional"
						>&nbsp;{{ t('pipelinq', '(optional)') }}</span
					></label
				>
				<NcTextArea
					id="cti-intake-notes"
					v-model="form.notes"
					:label="t('pipelinq', 'Notes')"
					:placeholder="
						t('pipelinq', 'Why is this caller getting in touch?')
					"
					rows="3"
					labelOutside
					data-testid="cti-intake-notes" />
			</div>
			<p class="cti-intake__wide cti-intake__hint">
				{{
					t(
						'pipelinq',
						'The new contact opens straight away, with this call as its first contact moment.',
					)
				}}
			</p>
			<section
				class="cti-intake__wide cti-intake__history"
				data-testid="cti-intake-history"
				:aria-busy="historyLoading ? 'true' : 'false'">
				<h3 class="cti-intake__label">
					{{ t('pipelinq', 'Earlier contacts from this number') }}
				</h3>
				<p v-if="historyLoading" class="cti-intake__hint">
					{{ t('pipelinq', 'Looking up earlier contacts…') }}
				</p>
				<p
					v-else-if="historyFailed"
					class="cti-intake__hint"
					data-testid="cti-intake-history-failed">
					{{ t('pipelinq', 'Earlier contacts could not be loaded.') }}
				</p>
				<p
					v-else-if="history.length === 0"
					class="cti-intake__hint"
					data-testid="cti-intake-history-empty">
					{{
						t(
							'pipelinq',
							'There are no earlier contacts from this number.',
						)
					}}
				</p>
				<ul v-else class="cti-intake__history-list">
					<li
						v-for="item in history"
						:key="item.id"
						data-testid="cti-intake-history-item">
						<a
							:href="ticketUrl(item.id)"
							target="_blank"
							rel="noopener"
							>{{ item.title || t('pipelinq', 'Untitled') }}</a
						>
						<span class="cti-intake__optional">{{
							historyLine(item)
						}}</span>
					</li>
				</ul>
			</section>
		</form>
		<template #actions>
			<NcButton data-testid="cti-intake-cancel" @click="$emit('close')">
				{{ t('pipelinq', 'Cancel') }}
			</NcButton>
			<NcButton
				variant="primary"
				:disabled="!valid"
				data-testid="cti-intake-submit"
				@click="submit">
				<template #icon>
					<AccountPlus :size="20" />
				</template>
				{{ t('pipelinq', 'Create contact') }}
			</NcButton>
		</template>
	</CnDialog>
</template>

<script>
import { CnDialog, CnNoteCard } from '@conduction/nextcloud-vue'
import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import { NcButton, NcTextArea, NcTextField } from '@nextcloud/vue'
import AccountPlus from 'vue-material-design-icons/AccountPlusOutline.vue'
import { readablePhone } from '../utils/readablePhone.js'

export default {
	name: 'NewContactIntakeModal',
	components: {
		AccountPlus,
		CnDialog,
		CnNoteCard,
		NcButton,
		NcTextArea,
		NcTextField,
	},

	props: {
		prefillPhone: { type: String, default: '' },
		e164: { type: String, default: '' },
		/** The queue the call came in on, when the platform reported it. */
		queueName: { type: String, default: '' },
	},

	emits: ['close', 'submit'],
	data() {
		return {
			form: {
				name: '',
				phone: readablePhone(this.prefillPhone || this.e164),
				email: '',
				organisation: '',
				notes: '',
			},

			/** Earlier tickets and contact moments from this number (REQ-CHP-001). */
			history: [],
			historyLoading: false,
			historyFailed: false,
		}
	},

	computed: {
		/** @return {string} The caller's number as people read it. */
		shownNumber() {
			return readablePhone(this.prefillPhone || this.e164)
		},

		/** @return {string} "Incoming call · queue Vergunningen". */
		eyebrow() {
			return [t('pipelinq', 'Incoming call'), this.queueLine]
				.filter(Boolean)
				.join(' · ')
		},

		/** @return {string} "Incoming call · 06 41 22 87 90 · queue Vergunningen". */
		subtitle() {
			return [t('pipelinq', 'Incoming call'), this.shownNumber, this.queueLine]
				.filter(Boolean)
				.join(' · ')
		},

		/** @return {string} The queue line, or '' when there is no queue. */
		queueLine() {
			return this.queueName
				? t('pipelinq', 'queue {queue}', { queue: this.queueName })
				: ''
		},

		valid() {
			return this.form.name.trim().length > 1
		},
	},

	created() {
		this.loadHistory()
	},

	methods: {
		/**
		 * Read the earlier contacts from the caller's number, as the agent may
		 * read them, newest first (contact-moments-phone-lookup D4).
		 *
		 * @return {Promise<void>}
		 */
		async loadHistory() {
			const number = this.e164 || this.prefillPhone
			if (!number) {
				return
			}
			this.historyLoading = true
			this.historyFailed = false
			try {
				const { data } = await axios.get(
					generateUrl('/apps/pipelinq/api/tickets/by-phone'),
					{ params: { number } },
				)
				this.history = Array.isArray(data?.results) ? data.results : []
			} catch {
				this.historyFailed = true
				this.history = []
			} finally {
				this.historyLoading = false
			}
		},

		/**
		 * @param {string} id The ticket id.
		 * @return {string} The ticket's page.
		 */
		ticketUrl(id) {
			return generateUrl('/apps/pipelinq/tickets/' + id)
		},

		/**
		 * "12 Oct 2026 · Contact moment · Anna de Vries", and "possible match"
		 * when only the last nine digits agree.
		 *
		 * @param {object} item The ticket.
		 * @return {string}
		 */
		historyLine(item) {
			const when =
				item.occurredAt || item.started_at || item['@self']?.created || ''
			const date = when ? new Date(when).toLocaleDateString() : ''
			const type =
				item.ticketType === 'contactmoment'
					? t('pipelinq', 'Contact moment')
					: t('pipelinq', 'Ticket')
			const parts = [date, type, item.assignee || '']
			if (item._phoneMatch === 'possible') {
				parts.push(t('pipelinq', 'possible match'))
			}
			return parts.filter(Boolean).join(' · ')
		},

		submit() {
			if (!this.valid) {
				return
			}
			this.$emit('submit', {
				...this.form,
				phone: this.form.phone.trim() || this.e164 || this.prefillPhone,
			})
		},
	},
}
</script>

<style scoped lang="scss">
@use '../assets/scss/shared-rules.scss' as *;

.cti-intake__history {
	display: flex;
	flex-direction: column;
	gap: 6px;
}

.cti-intake__history-list {
	display: flex;
	flex-direction: column;
	gap: 4px;
	margin: 0;
	padding: 0;
	list-style: none;
}

.cti-intake__history-list a {
	color: var(--color-primary-element);
	margin-inline-end: 8px;
}

.cti-intake {
	display: grid;
	grid-template-columns: 1fr 1fr;
	gap: 16px;
}

.cti-intake__wide {
	grid-column: 1 / -1;
}

.cti-intake__field {
	display: flex;
	flex-direction: column;
	gap: 6px;
	min-width: 0;
}

.cti-intake__label {
	font-size: 14px;
	font-weight: 600;
}

.cti-intake__optional {
	font-weight: 400;
	color: var(--color-text-maxcontrast);
}

.cti-intake__hint {
	@include muted-hint;
}
</style>
