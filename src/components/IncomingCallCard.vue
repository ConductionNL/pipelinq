<!--
  - SPDX-License-Identifier: EUPL-1.2
  - SPDX-FileCopyrightText: 2026 Conduction B.V.
  -
  - The incoming-call card of board PqIncomingCall. It asks the server which
  - call is on the agent's own line, looks the caller up with the screen pop,
  - and opens the matched record, the chooser or the new-contact form.
  -
  - With no telephony platform configured the first answer says so, and the
  - card stops: nothing is shown, nothing is polled and nothing errors.
  -
  - `?callPreview=<number>` in the address shows the card for that number
  - without a call on the line, so the card, the chooser
  - (`&callPreviewOpen=chooser`) and the new-contact form
  - (`&callPreviewOpen=intake`) and the wrap-up after the call
  - (`&callPreviewOpen=disposition`) can be seen and checked against their boards.
  - The preview only looks the number up; it writes nothing until the agent
  - saves a new contact or opens a record, as with a real call.
  -
  - @spec openspec/changes/archive/2026-11-28-screen-pop-incoming-call/specs/cti-screenpop-adapter/spec.md#requirement-the-incoming-call-card-opens-the-screen-pop-req-cti-012
  -->
<template>
	<div v-if="active" class="incoming-call-host">
		<div
			v-if="cardShown"
			class="incoming-call"
			role="dialog"
			aria-modal="false"
			aria-labelledby="incoming-call-title"
			data-testid="incoming-call-card">
			<div class="incoming-call__header">
				<span class="incoming-call__icon" aria-hidden="true">
					<PhoneIncoming :size="22" />
				</span>
				<span class="incoming-call__heading">
					<strong id="incoming-call-title">{{
						t('pipelinq', 'Incoming call')
					}}</strong>
					<span data-testid="incoming-call-line">{{ lineSummary }}</span>
				</span>
				<span
					class="incoming-call__timer"
					data-testid="incoming-call-timer"
					>{{ elapsed }}</span
				>
				<NcButton
					class="incoming-call__close"
					variant="tertiary-no-background"
					:aria-label="t('pipelinq', 'Close')"
					:title="t('pipelinq', 'Close')"
					data-testid="incoming-call-close"
					@click="dismiss">
					<template #icon>
						<Close :size="20" />
					</template>
				</NcButton>
			</div>
			<div class="incoming-call__body" aria-live="polite">
				<NcLoadingIcon v-if="looking" :size="24" />
				<template v-else-if="singleMatch">
					<span class="incoming-call__found">{{
						t('pipelinq', 'Found on the number, 1 client')
					}}</span>
					<div
						class="incoming-call__match"
						data-testid="incoming-call-match">
						<span class="incoming-call__initials" aria-hidden="true">{{
							initials(singleMatch)
						}}</span>
						<span class="incoming-call__names">
							<strong>{{ displayName(singleMatch) }}</strong>
							<span v-if="matchLine(singleMatch)">{{
								matchLine(singleMatch)
							}}</span>
						</span>
					</div>
					<dl
						v-if="facts"
						class="incoming-call__facts"
						data-testid="incoming-call-facts">
						<div class="incoming-call__fact">
							<dt>{{ t('pipelinq', 'Open') }}</dt>
							<dd data-testid="incoming-call-fact-open">
								{{ openLabel }}
							</dd>
						</div>
						<div class="incoming-call__fact">
							<dt>{{ t('pipelinq', 'Last contact') }}</dt>
							<dd data-testid="incoming-call-fact-last">
								{{ lastContactLabel }}
							</dd>
						</div>
						<div class="incoming-call__fact">
							<dt>{{ t('pipelinq', 'Waiting') }}</dt>
							<dd data-testid="incoming-call-fact-waiting">
								{{ waitingLabel }}
							</dd>
						</div>
					</dl>
				</template>
				<span
					v-else-if="manyMatches"
					class="incoming-call__found"
					data-testid="incoming-call-many"
					>{{
						t('pipelinq', 'Found on the number, {count} contacts', {
							count: pop.matches.length,
						})
					}}</span
				>
				<span
					v-else
					class="incoming-call__found"
					data-testid="incoming-call-none"
					>{{ t('pipelinq', 'No client found on this number') }}</span
				>
				<p class="incoming-call__help">
					{{
						t(
							'pipelinq',
							'This call is logged as a contact moment. Open the client to see their requests and earlier contact.',
						)
					}}
				</p>
			</div>
			<div class="incoming-call__actions">
				<template v-if="singleMatch">
					<NcButton
						data-testid="incoming-call-reject"
						@click="rejected = true">
						{{ t('pipelinq', 'Not this client') }}
					</NcButton>
					<span class="incoming-call__spacer" />
					<NcButton
						variant="primary"
						data-testid="incoming-call-open"
						@click="openMatch(singleMatch)">
						<template #icon>
							<AccountOutline :size="16" />
						</template>
						{{ t('pipelinq', 'Answer and open') }}
					</NcButton>
				</template>
				<template v-else-if="manyMatches">
					<span class="incoming-call__spacer" />
					<NcButton
						variant="primary"
						data-testid="incoming-call-choose"
						@click="chooserOpen = true">
						{{ t('pipelinq', 'Choose contact') }}
					</NcButton>
				</template>
				<template v-else-if="!looking">
					<span class="incoming-call__spacer" />
					<NcButton
						variant="primary"
						data-testid="incoming-call-new"
						@click="intakeOpen = true">
						{{ t('pipelinq', 'New contact') }}
					</NcButton>
				</template>
			</div>
		</div>
		<ScreenPopModal
			v-if="chooserOpen"
			:matches="pop.matches"
			:e164="pop.e164 || ''"
			:rawNumber="pop.rawNumber || call.fromNumber"
			@close="chooserOpen = false"
			@select="openMatch"
			@intake="openIntake" />
		<NewContactIntakeModal
			v-if="intakeOpen"
			:e164="pop && pop.e164 ? pop.e164 : ''"
			:prefillPhone="call ? call.fromNumber : ''"
			:queueName="call && call.queueName ? call.queueName : ''"
			@close="intakeOpen = false"
			@submit="createContact" />
		<CtiDispositionModal
			v-if="wrapUp"
			:number="wrapUp.number"
			:clientName="wrapUp.clientName"
			:durationSeconds="wrapUp.durationSeconds"
			:recordedAs="wrapUp.recordedAs"
			:recordedHref="wrapUp.recordedHref"
			:saving="savingWrapUp"
			:queueOptions="queueOptions"
			@close="wrapUp = null"
			@submit="saveWrapUp" />
	</div>
</template>

<script>
import { showError } from '@nextcloud/dialogs'
import { loadState } from '@nextcloud/initial-state'
import { getLanguage, translatePlural as n } from '@nextcloud/l10n'
import { NcButton, NcLoadingIcon } from '@nextcloud/vue'
import AccountOutline from 'vue-material-design-icons/AccountOutline.vue'
import Close from 'vue-material-design-icons/Close.vue'
import PhoneIncoming from 'vue-material-design-icons/PhoneIncoming.vue'
import CtiDispositionModal from '../modals/CtiDispositionModal.vue'
import NewContactIntakeModal from '../modals/NewContactIntakeModal.vue'
import ScreenPopModal from '../modals/ScreenPopModal.vue'
import {
	customerSummary,
	escalationQueues,
	incomingCall,
	screenPop,
	submitDisposition,
} from '../services/ctiApi.js'
import { useObjectStore } from '../store/modules/object.js'
import { readablePhone } from '../utils/readablePhone.js'

/** How often the card asks again when no live event arrives. */
export const POLL_MS = 15000

/**
 * Whether the settings answer the page carried says that no screen pop can
 * be on for this install (no telephony platform and no call mirror, or the
 * screen pop switched off). The card then asks the server nothing.
 *
 * @return {boolean} True only when the page says so.
 * @spec openspec/specs/cti-screenpop-adapter/spec.md#requirement-the-incoming-call-card-opens-the-screen-pop-req-cti-012
 */
export function screenPopRuledOut() {
	try {
		const settings = loadState('pipelinq', 'settings', null)
		return (
			settings !== null
			&& typeof settings === 'object'
			&& settings.screenPopPossible === false
		)
	} catch {
		return false
	}
}

/**
 * The screen pop for a lookup result: a failed or empty lookup reads as
 * an intake without matches.
 *
 * @param {object|null} result The lookup result.
 * @return {{action: string, matches: Array, e164: string, rawNumber: string}} The pop.
 * @spec openspec/changes/archive/2026-11-28-screen-pop-incoming-call/specs/cti-screenpop-adapter/spec.md#requirement-the-incoming-call-card-opens-the-screen-pop-req-cti-012
 */
function popFrom(result) {
	const found = result || {}
	return {
		action: found.action || 'intake',
		matches: Array.isArray(found.matches) ? found.matches : [],
		e164: found.e164 || '',
		rawNumber: found.rawNumber || '',
	}
}

/**
 * The three facts the card draws under one match, from the client's 360
 * summary: its open requests, complaints and meldingen (contact moments are
 * logged interactions, not open work), when it was last in contact, and how
 * many of its tickets wait for the client.
 *
 * @param {object|null} summary The answer of `GET /api/customer-360/summary`.
 * @return {{open: number, byType: {request: number, complaint: number, melding: number}, lastContactAt: string, waiting: number}|null} The facts, or null without a summary.
 * @spec openspec/changes/archive/2026-11-28-screen-pop-incoming-call/tasks.md#task-2.3
 */
export function factsFrom(summary) {
	if (!summary || typeof summary !== 'object') {
		return null
	}
	const byType =
		summary.openTicketsByType && typeof summary.openTicketsByType === 'object'
			? summary.openTicketsByType
			: {}
	const open = Object.entries(byType)
		.filter(([type]) => type !== 'interaction')
		.reduce((total, [, count]) => total + countOf(count), 0)
	return {
		open,
		byType: {
			request: countOf(byType.request),
			complaint: countOf(byType.complaint),
			melding: countOf(byType.melding),
		},
		lastContactAt:
			typeof summary.lastActivityAt === 'string' ? summary.lastActivityAt : '',
		waiting: countOf(summary.awaitingCustomerCount),
	}
}

/**
 * A count from the summary, 0 when it is missing or not a number.
 *
 * @param {number|string|null|undefined} value The count.
 * @return {number} The count.
 */
function countOf(value) {
	return Number(value) || 0
}

/**
 * The client whose summary the card reads for a match: a client match is
 * that client, a contact match is the client it belongs to.
 *
 * @param {object} match The matched record.
 * @return {string} The client id, or '' when the match has none.
 * @spec openspec/changes/archive/2026-11-28-screen-pop-incoming-call/tasks.md#task-2.3
 */
export function summaryClientId(match) {
	if (match._matchType === 'client') {
		return match.id || match.uuid || ''
	}
	return typeof match.client === 'string' ? match.client : ''
}

/**
 * Whole seconds since a moment, or -1 when the moment cannot be read.
 *
 * @param {string} startedAt When the call started.
 * @return {number} The seconds.
 * @spec openspec/changes/archive/2026-06-14-cti-screenpop-adapter/tasks.md#task-5.4
 */
function secondsSince(startedAt) {
	const started = Date.parse(startedAt)
	return Number.isNaN(started)
		? -1
		: Math.max(0, Math.round((Date.now() - started) / 1000))
}

/**
 * The contact to store from the new-contact form: the name and phone, and
 * the e-mail address when one was typed.
 *
 * @param {object} form What the agent typed in the new-contact form.
 * @return {object} The contact.
 * @spec openspec/changes/archive/2026-11-28-screen-pop-incoming-call/specs/cti-screenpop-adapter/spec.md#requirement-the-incoming-call-card-opens-the-screen-pop-req-cti-012
 */
function contactFromIntake(form) {
	const contact = { name: form.name.trim(), phone: form.phone.trim() }
	if (form.email && form.email.trim() !== '') {
		contact.email = form.email.trim()
	}
	return contact
}

/**
 * The organisation and notes from the new-contact form, one per line.
 *
 * @param {object} form What the agent typed in the new-contact form.
 * @return {string} The notes, or ''.
 * @spec openspec/changes/archive/2026-11-28-screen-pop-incoming-call/specs/cti-screenpop-adapter/spec.md#requirement-the-incoming-call-card-opens-the-screen-pop-req-cti-012
 */
function intakeNotes(form) {
	return [form.organisation, form.notes]
		.map((part) => (part || '').trim())
		.filter(Boolean)
		.join('\n')
}

/**
 * The id of a stored object, or undefined when nothing was stored.
 *
 * @param {object|null} saved The stored object.
 * @return {string|undefined} Its id or uuid.
 * @spec exclude reads an id, no behaviour of its own.
 */
function savedId(saved) {
	return saved ? saved.id || saved.uuid : undefined
}

export default {
	name: 'IncomingCallCard',

	components: {
		AccountOutline,
		CtiDispositionModal,
		Close,
		NcButton,
		NcLoadingIcon,
		NewContactIntakeModal,
		PhoneIncoming,
		ScreenPopModal,
	},

	data() {
		return {
			/** False until the server says telephony is on for this agent. */
			active: false,
			/** The open call on the agent's line, or null. */
			call: null,
			/** The screen pop's answer for that call's number, or null. */
			pop: null,
			looking: false,
			/** Open, last contact and waiting for the one match, or null. */
			facts: null,
			/** The agent said the single match is not the caller. */
			rejected: false,
			/** The call the agent closed or opened: its card stays away. */
			handledCallId: '',
			/** The call whose screen-pop delay has passed. */
			revealedCallId: '',
			chooserOpen: false,
			intakeOpen: false,
			/** The call the agent wraps up after it ended, or null. */
			wrapUp: null,
			savingWrapUp: false,
			/** The escalation queues the wrap-up offers; loaded when a wrap-up opens. */
			queues: [],
			queuesLoaded: false,
			now: Date.now(),
			pollTimer: null,
			tickTimer: null,
			revealTimer: null,
			liveHandle: null,
			destroyed: false,
		}
	},

	computed: {
		/**
		 * The escalation queues as the wrap-up's select options.
		 *
		 * @return {Array<{value: string, label: string}>}
		 * @spec openspec/specs/cti-screenpop-adapter/spec.md#requirement-the-agent-chooses-the-escalation-queue-at-wrap-up
		 */
		queueOptions() {
			return this.queues.map((queue) => ({
				value: queue.id,
				label: queue.label,
			}))
		},

		/**
		 * @return {object} The shared object store, used for live hints and for
		 *   linking the call to the record the agent opens.
		 * @spec openspec/changes/archive/2026-11-28-screen-pop-incoming-call/specs/cti-screenpop-adapter/spec.md#requirement-the-incoming-call-card-opens-the-screen-pop-req-cti-012
		 */
		objectStore() {
			return useObjectStore()
		},

		/**
		 * @return {boolean} Whether the card is on screen.
		 * @spec openspec/changes/archive/2026-11-28-screen-pop-incoming-call/specs/cti-screenpop-adapter/spec.md#requirement-the-incoming-call-card-opens-the-screen-pop-req-cti-012
		 */
		cardShown() {
			return (
				this.call !== null
				&& this.call.id !== this.handledCallId
				&& this.call.id === this.revealedCallId
			)
		},

		/**
		 * @return {object|null} The one matched caller, unless the agent rejected it.
		 * @spec openspec/changes/archive/2026-11-28-screen-pop-incoming-call/specs/cti-screenpop-adapter/spec.md#requirement-the-incoming-call-card-opens-the-screen-pop-req-cti-012
		 */
		singleMatch() {
			if (this.rejected || !this.pop || this.pop.action !== 'navigate') {
				return null
			}
			return this.pop.matches[0] || null
		},

		/**
		 * @return {boolean} Whether more than one record matched.
		 * @spec openspec/changes/archive/2026-11-28-screen-pop-incoming-call/specs/cti-screenpop-adapter/spec.md#requirement-the-incoming-call-card-opens-the-screen-pop-req-cti-012
		 */
		manyMatches() {
			return (
				!this.rejected
				&& !!this.pop
				&& this.pop.action === 'chooser'
				&& this.pop.matches.length > 1
			)
		},

		/**
		 * The line under the title: number, queue and extension, each only
		 * when the platform reported it.
		 *
		 * @return {string} The summary.
		 * @spec openspec/changes/archive/2026-11-28-screen-pop-incoming-call/specs/cti-screenpop-adapter/spec.md#requirement-the-incoming-call-card-opens-the-screen-pop-req-cti-012
		 */
		lineSummary() {
			const parts = [
				readablePhone(
					(this.pop && this.pop.rawNumber) || this.call.fromNumber,
				),
			]
			if (this.call.queueName) {
				parts.push(
					this.t('pipelinq', 'queue {queue}', {
						queue: this.call.queueName,
					}),
				)
			}
			if (this.call.extension) {
				parts.push(
					this.t('pipelinq', 'line {line}', { line: this.call.extension }),
				)
			}
			return parts.filter(Boolean).join(' · ')
		},

		/**
		 * @return {string} Time since the call started, as m:ss.
		 * @spec openspec/changes/archive/2026-11-28-screen-pop-incoming-call/specs/cti-screenpop-adapter/spec.md#requirement-the-incoming-call-card-opens-the-screen-pop-req-cti-012
		 */
		elapsed() {
			const started = Date.parse(this.call.startedAt)
			const seconds = Number.isNaN(started)
				? 0
				: Math.max(0, Math.floor((this.now - started) / 1000))
			return `${Math.floor(seconds / 60)}:${String(seconds % 60).padStart(2, '0')}`
		},

		/**
		 * The client's open work in words, as board PqIncomingCall writes it
		 * ("1 verzoek, 1 klacht"), or that nothing is open.
		 *
		 * @return {string} The open work.
		 * @spec openspec/changes/archive/2026-11-28-screen-pop-incoming-call/tasks.md#task-2.3
		 */
		openLabel() {
			const byType = this.facts.byType || {}
			const parts = [
				byType.request
					? n('pipelinq', '%n request', '%n requests', byType.request)
					: '',
				byType.complaint
					? n(
							'pipelinq',
							'%n complaint',
							'%n complaints',
							byType.complaint,
						)
					: '',
				byType.melding
					? n('pipelinq', '%n report', '%n reports', byType.melding)
					: '',
			].filter(Boolean)
			if (parts.length > 0) {
				return parts.join(', ')
			}
			return this.facts.open > 0
				? n('pipelinq', '%n ticket', '%n tickets', this.facts.open)
				: this.t('pipelinq', 'Nothing open')
		},

		/**
		 * How many of the client's tickets wait for them, in words.
		 *
		 * @return {string} "1 ticket", or "Nothing" when none waits.
		 * @spec openspec/changes/archive/2026-11-28-screen-pop-incoming-call/tasks.md#task-2.3
		 */
		waitingLabel() {
			return this.facts.waiting > 0
				? n('pipelinq', '%n ticket', '%n tickets', this.facts.waiting)
				: this.t('pipelinq', 'Nothing')
		},

		/**
		 * The day of the match's last contact as board PqIncomingCall writes
		 * it ("4 okt"), in the Nextcloud language rather than the browser's,
		 * with the year only when it is not this year.
		 *
		 * @return {string} The day of the match's last contact, or that there was none.
		 * @spec openspec/changes/archive/2026-11-28-screen-pop-incoming-call/tasks.md#task-2.3
		 */
		lastContactLabel() {
			const date = new Date(this.facts.lastContactAt)
			if (this.facts.lastContactAt === '' || Number.isNaN(date.getTime())) {
				return this.t('pipelinq', 'No contact yet')
			}
			const options = { day: 'numeric', month: 'short' }
			if (date.getFullYear() !== new Date(this.now).getFullYear()) {
				options.year = 'numeric'
			}
			return date.toLocaleDateString(getLanguage(), options)
		},

		/**
		 * @return {number} The store's last live event, watched as a refetch hint.
		 * @spec openspec/changes/archive/2026-11-28-screen-pop-incoming-call/specs/cti-screenpop-adapter/spec.md#requirement-the-incoming-call-card-opens-the-screen-pop-req-cti-012
		 */
		liveLastEventAt() {
			return this.objectStore.liveLastEventAt
		},
	},

	watch: {
		/**
		 * @spec openspec/changes/archive/2026-11-28-screen-pop-incoming-call/specs/cti-screenpop-adapter/spec.md#requirement-the-incoming-call-card-opens-the-screen-pop-req-cti-012
		 */
		liveLastEventAt() {
			if (this.active) {
				this.refresh()
			}
		},

		/**
		 * A wrap-up opened: load the escalation queues it offers, once.
		 *
		 * @param {object|null} wrapUp The call being wrapped up.
		 * @spec openspec/specs/cti-screenpop-adapter/spec.md#requirement-the-agent-chooses-the-escalation-queue-at-wrap-up
		 */
		async wrapUp(wrapUp) {
			if (!wrapUp || this.queuesLoaded) {
				return
			}
			this.queuesLoaded = true
			try {
				this.queues = await escalationQueues()
			} catch {
				// Without the list the dialog leaves the choice out; the server falls back to the first queue.
				this.queuesLoaded = false
			}
		},
	},

	/**
	 * @spec openspec/changes/archive/2026-11-28-screen-pop-incoming-call/specs/cti-screenpop-adapter/spec.md#requirement-the-incoming-call-card-opens-the-screen-pop-req-cti-012
	 */
	mounted() {
		// A previewed call still shows; otherwise a page that says no screen
		// pop can be on spares the read whose answer would be "not enabled".
		if (this.previewCall() === null && screenPopRuledOut()) {
			this.stop()
			return
		}
		this.refresh()
	},

	/**
	 * @spec openspec/changes/archive/2026-11-28-screen-pop-incoming-call/specs/cti-screenpop-adapter/spec.md#requirement-the-incoming-call-card-opens-the-screen-pop-req-cti-012
	 */
	beforeUnmount() {
		this.destroyed = true
		this.stop()
	},

	methods: {
		/**
		 * Ask which call is on the agent's line. The first answer decides
		 * whether the card watches at all: a refusal, an error or "not
		 * enabled" stops it for good, silently.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-11-28-screen-pop-incoming-call/specs/cti-screenpop-adapter/spec.md#requirement-the-incoming-call-card-opens-the-screen-pop-req-cti-012
		 */
		async refresh() {
			if (this.showPreview()) {
				return
			}
			let answer
			try {
				answer = await incomingCall()
			} catch {
				this.stop()
				return
			}
			if (this.destroyed) {
				return
			}
			this.takeAnswer(answer)
		},

		/**
		 * Show the call the address previews, once, instead of asking the
		 * server.
		 *
		 * @return {boolean} Whether the address previews a call.
		 * @spec openspec/changes/archive/2026-11-28-screen-pop-incoming-call/specs/cti-screenpop-adapter/spec.md#requirement-the-incoming-call-card-opens-the-screen-pop-req-cti-012
		 */
		showPreview() {
			const preview = this.previewCall()
			if (preview === null) {
				return false
			}
			if (this.call === null) {
				this.active = true
				this.receive(preview, 0)
			}
			return true
		},

		/**
		 * Act on the server's first answer: watch on when the card is
		 * enabled, stop for good otherwise.
		 *
		 * @param {object|null} answer The server's answer.
		 * @spec openspec/changes/archive/2026-11-28-screen-pop-incoming-call/specs/cti-screenpop-adapter/spec.md#requirement-the-incoming-call-card-opens-the-screen-pop-req-cti-012
		 */
		takeAnswer(answer) {
			if (!answer || answer.enabled !== true) {
				this.stop()
				return
			}
			this.watch()
			this.receive(answer.call || null, Number(answer.delayMs) || 0)
		},

		/**
		 * Take the server's answer. A new call starts one caller lookup; the
		 * same call again changes nothing; no call clears the card.
		 *
		 * @param {object|null} call The open call, or null.
		 * @param {number} delayMs How long to wait before the card shows.
		 * @spec openspec/changes/archive/2026-11-28-screen-pop-incoming-call/specs/cti-screenpop-adapter/spec.md#requirement-the-incoming-call-card-opens-the-screen-pop-req-cti-012
		 */
		receive(call, delayMs) {
			if (call === null) {
				if (this.call !== null && this.call.id === this.handledCallId) {
					this.wrapUp = this.wrapUpFor(this.call)
				}
				this.clearCall()
				return
			}
			if (this.call !== null && this.call.id === call.id) {
				this.call = call
				return
			}
			this.clearCall()
			this.call = call
			this.tickTimer = setInterval(() => {
				this.now = Date.now()
			}, 1000)
			this.revealTimer = setTimeout(() => {
				this.revealedCallId = call.id
			}, delayMs)
			this.lookUp(call)
		},

		/**
		 * Look the caller up by the call's number. A failed lookup reads as
		 * "no client found": the agent can still add the caller.
		 *
		 * @param {object} call The call to look up.
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-11-28-screen-pop-incoming-call/specs/cti-screenpop-adapter/spec.md#requirement-the-incoming-call-card-opens-the-screen-pop-req-cti-012
		 */
		async lookUp(call) {
			this.looking = true
			const result = await screenPop(call.fromNumber).catch(() => null)
			if (this.call === null || this.call.id !== call.id) {
				return
			}
			this.pop = popFrom(result)
			this.looking = false
			this.openPreview(call)
			if (this.pop.action === 'navigate' && this.pop.matches.length === 1) {
				await this.loadFacts(call, this.pop.matches[0])
			}
		},

		/**
		 * Read the match's open work, last contact and waiting tickets. A
		 * match without a client, a refusal or a failed read shows no facts:
		 * the card still names the caller.
		 *
		 * @param {object} call The call the match belongs to.
		 * @param {object} match The one matched record.
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-11-28-screen-pop-incoming-call/tasks.md#task-2.3
		 */
		async loadFacts(call, match) {
			const clientId = summaryClientId(match)
			if (clientId === '') {
				return
			}
			const summary = await customerSummary(clientId).catch(() => null)
			if (this.call === null || this.call.id !== call.id) {
				return
			}
			this.facts = factsFrom(summary)
		},

		/**
		 * Open the part of the card the address previews: the chooser when
		 * there is more than one match, the intake, or the wrap-up.
		 *
		 * @param {object} call The call that was looked up.
		 * @spec openspec/changes/archive/2026-11-28-screen-pop-incoming-call/specs/cti-screenpop-adapter/spec.md#requirement-the-incoming-call-card-opens-the-screen-pop-req-cti-012
		 */
		openPreview(call) {
			if (call.previewOpen === 'chooser' && this.pop.matches.length > 1) {
				this.chooserOpen = true
			}
			if (call.previewOpen === 'intake') {
				this.intakeOpen = true
			}
			if (call.previewOpen === 'disposition') {
				this.wrapUp = this.wrapUpFor(call)
			}
		},

		/**
		 * The previewed call named in the address (`callPreview`,
		 * `callPreviewOpen`), or null when there is none.
		 *
		 * @return {object|null} A call without a line behind it.
		 * @spec openspec/changes/archive/2026-11-28-screen-pop-incoming-call/specs/cti-screenpop-adapter/spec.md#requirement-the-incoming-call-card-opens-the-screen-pop-req-cti-012
		 */
		previewCall() {
			const params = new URLSearchParams(window.location.search)
			const number = (params.get('callPreview') || '').trim()
			if (number === '') {
				return null
			}
			return {
				id: 'preview',
				fromNumber: number,
				startedAt: new Date().toISOString(),
				previewOpen: params.get('callPreviewOpen') || '',
			}
		},

		/**
		 * Start watching once: live events on tickets as a hint, and a slow
		 * poll for an instance without live updates.
		 *
		 * @spec openspec/changes/archive/2026-11-28-screen-pop-incoming-call/specs/cti-screenpop-adapter/spec.md#requirement-the-incoming-call-card-opens-the-screen-pop-req-cti-012
		 */
		async watch() {
			if (this.active) {
				return
			}
			this.active = true
			this.pollTimer = setInterval(() => this.refresh(), POLL_MS)
			if (typeof this.objectStore.subscribe !== 'function') {
				return
			}
			try {
				const handle = await this.objectStore.subscribe('ticket')
				if (this.destroyed || !this.active) {
					this.objectStore.unsubscribe(handle)
					return
				}
				this.liveHandle = handle
			} catch {
				// The poll covers an instance without live updates.
			}
		},

		/**
		 * Stop watching and clear the card.
		 *
		 * @spec openspec/changes/archive/2026-11-28-screen-pop-incoming-call/specs/cti-screenpop-adapter/spec.md#requirement-the-incoming-call-card-opens-the-screen-pop-req-cti-012
		 */
		stop() {
			this.active = false
			clearInterval(this.pollTimer)
			this.pollTimer = null
			if (this.liveHandle !== null) {
				this.objectStore.unsubscribe(this.liveHandle)
				this.liveHandle = null
			}
			this.clearCall()
		},

		/**
		 * Forget the current call and everything shown for it.
		 *
		 * @spec openspec/changes/archive/2026-11-28-screen-pop-incoming-call/specs/cti-screenpop-adapter/spec.md#requirement-the-incoming-call-card-opens-the-screen-pop-req-cti-012
		 */
		clearCall() {
			clearInterval(this.tickTimer)
			clearTimeout(this.revealTimer)
			this.tickTimer = null
			this.revealTimer = null
			this.call = null
			this.pop = null
			this.facts = null
			this.looking = false
			this.rejected = false
			this.chooserOpen = false
			this.intakeOpen = false
		},

		/**
		 * What the wrap-up shows for a call: its number, who called (when the
		 * screen pop found one), how long it took and the contact moment.
		 *
		 * @param {object} call The call that ended.
		 * @return {object} The wrap-up.
		 * @spec openspec/changes/archive/2026-06-14-cti-screenpop-adapter/tasks.md#task-5.4
		 */
		wrapUpFor(call) {
			const reference = call.reference || ''
			return {
				callId: call.id,
				preview: call.id === 'preview',
				number: this.wrapUpNumber(call),
				clientName: this.wrapUpClientName(),
				durationSeconds: secondsSince(call.startedAt),
				recordedAs: reference
					? this.t('pipelinq', 'Contact moment at {reference}', {
							reference,
						})
					: this.t('pipelinq', 'Contact moment'),

				recordedHref:
					call.id === 'preview'
						? ''
						: this.$router.resolve({
								name: 'TicketDetail',
								params: { id: call.id },
							}).href,
			}
		},

		/**
		 * The number the wrap-up shows: as the screen pop read it, else the
		 * call's own.
		 *
		 * @param {object} call The call that ended.
		 * @return {string} The number, or ''.
		 * @spec openspec/changes/archive/2026-06-14-cti-screenpop-adapter/tasks.md#task-5.4
		 */
		wrapUpNumber(call) {
			return (this.pop && this.pop.rawNumber) || call.fromNumber || ''
		},

		/**
		 * The caller's name when the screen pop found exactly one match.
		 *
		 * @return {string} The name, or ''.
		 * @spec openspec/changes/archive/2026-06-14-cti-screenpop-adapter/tasks.md#task-5.4
		 */
		wrapUpClientName() {
			const match =
				this.pop && this.pop.matches.length === 1
					? this.pop.matches[0]
					: null
			return match ? this.displayName(match) : ''
		},

		/**
		 * Record the wrap-up on the call's contact moment. A previewed call
		 * has none, so its wrap-up only closes.
		 *
		 * @param {object} form Subject, outcome and notes.
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-06-14-cti-screenpop-adapter/tasks.md#task-5.4
		 */
		async saveWrapUp(form) {
			if (!this.wrapUp || this.wrapUp.preview) {
				this.wrapUp = null
				return
			}
			this.savingWrapUp = true
			try {
				await submitDisposition(this.wrapUp.callId, form)
				this.wrapUp = null
			} catch {
				showError(
					this.t('pipelinq', 'The call outcome is not saved. Try again.'),
				)
			} finally {
				this.savingWrapUp = false
			}
		},

		/**
		 * Close the card for this call. The next call shows again.
		 *
		 * @spec openspec/changes/archive/2026-11-28-screen-pop-incoming-call/specs/cti-screenpop-adapter/spec.md#requirement-the-incoming-call-card-opens-the-screen-pop-req-cti-012
		 */
		dismiss() {
			this.handledCallId = this.call.id
		},

		/**
		 * From the chooser to the new-contact form.
		 *
		 * @spec openspec/changes/archive/2026-11-28-screen-pop-incoming-call/specs/cti-screenpop-adapter/spec.md#requirement-the-incoming-call-card-opens-the-screen-pop-req-cti-012
		 */
		openIntake() {
			this.chooserOpen = false
			this.intakeOpen = true
		},

		/**
		 * Open the matched record and link the call to it.
		 *
		 * @param {object} match A matched client or contact.
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-11-28-screen-pop-incoming-call/specs/cti-screenpop-adapter/spec.md#requirement-the-incoming-call-card-opens-the-screen-pop-req-cti-012
		 */
		async openMatch(match) {
			const type = match._matchType === 'client' ? 'client' : 'contact'
			const id = match.id || match.uuid
			const callId = this.call.id
			this.chooserOpen = false
			this.handledCallId = callId
			await this.linkCall(callId, { [type]: id })
			this.$router.push({
				name: type === 'client' ? 'ClientDetail' : 'ContactDetail',
				params: { id },
			})
		},

		/**
		 * Store the caller as a new contact, link the call and open them.
		 *
		 * @param {object} form What the agent typed in the new-contact form.
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-11-28-screen-pop-incoming-call/specs/cti-screenpop-adapter/spec.md#requirement-the-incoming-call-card-opens-the-screen-pop-req-cti-012
		 */
		async createContact(form) {
			const callId = this.call.id
			const saved = await this.objectStore
				.saveObject('contact', contactFromIntake(form))
				.catch(() => null)
			const id = savedId(saved)
			if (!id) {
				showError(this.t('pipelinq', 'The contact is not saved. Try again.'))
				return
			}
			this.intakeOpen = false
			this.handledCallId = callId
			const notes = intakeNotes(form)
			await this.linkCall(
				callId,
				notes ? { contact: id, notes } : { contact: id },
			)
			this.$router.push({ name: 'ContactDetail', params: { id } })
		},

		/**
		 * Write the chosen record onto the call's contact moment. The agent
		 * is on the phone, so a failed link never blocks opening the record:
		 * it is logged and the agent can link the contact moment by hand.
		 *
		 * @param {string} callId The call's contact moment.
		 * @param {object} fields The fields to set on it.
		 * @return {Promise<boolean>} Whether the link was written.
		 * @spec openspec/changes/archive/2026-11-28-screen-pop-incoming-call/specs/cti-screenpop-adapter/spec.md#requirement-the-incoming-call-card-opens-the-screen-pop-req-cti-012
		 */
		async linkCall(callId, fields) {
			// A call from the call mirror has no contact moment in Pipelinq,
			// so there is nothing to write the record onto.
			if (this.call && this.call.source === 'mirror') {
				return false
			}
			try {
				const current = await this.objectStore.fetchObject('ticket', callId)
				if (!current) {
					return false
				}
				const saved = await this.objectStore.saveObject('ticket', {
					...current,
					id: callId,
					...fields,
				})
				return !!saved
			} catch (e) {
				console.warn(
					'[IncomingCallCard] the call is not linked:',
					e?.message ?? e,
				)
				return false
			}
		},

		/**
		 * @param {object} match A matched client or contact.
		 * @return {string} The name to show.
		 * @spec openspec/changes/archive/2026-11-28-screen-pop-incoming-call/specs/cti-screenpop-adapter/spec.md#requirement-the-incoming-call-card-opens-the-screen-pop-req-cti-012
		 */
		displayName(match) {
			return (
				match.displayName
				|| match.name
				|| `${match.firstName || ''} ${match.lastName || ''}`.trim()
				|| this.t('pipelinq', 'Unknown contact')
			)
		},

		/**
		 * Only words that start with a letter count, so "[Demo] Anna Jansen"
		 * reads "AJ", not "[J".
		 *
		 * @param {object} match A matched client or contact.
		 * @return {string} Up to two initials for the avatar.
		 * @spec openspec/changes/archive/2026-11-28-screen-pop-incoming-call/specs/cti-screenpop-adapter/spec.md#requirement-the-incoming-call-card-opens-the-screen-pop-req-cti-012
		 */
		initials(match) {
			return this.displayName(match)
				.split(/\s+/)
				.filter((word) => /^\p{L}/u.test(word))
				.map((word) => word[0].toUpperCase())
				.filter(
					(letter, index, all) => index === 0 || index === all.length - 1,
				)
				.join('')
		},

		/**
		 * The line under a match's name: the preferred name they asked for,
		 * and the organisation a contact person belongs to.
		 *
		 * @param {object} match A matched client or contact.
		 * @return {string} The line, or ''.
		 * @spec openspec/changes/archive/2026-11-28-screen-pop-incoming-call/specs/cti-screenpop-adapter/spec.md#requirement-the-incoming-call-card-opens-the-screen-pop-req-cti-012
		 */
		matchLine(match) {
			const preferred =
				typeof match.preferredName === 'string'
					? match.preferredName.trim()
					: ''
			return [
				preferred !== '' && preferred !== this.displayName(match)
					? preferred
					: '',
				match.clientName || match.organisation || '',
			]
				.filter(Boolean)
				.join(' · ')
		},
	},
}
</script>

<style scoped>
.incoming-call {
	position: fixed;
	top: calc(var(--header-height, 50px) + 34px);
	inset-inline-end: 24px;
	z-index: 2000;
	width: min(400px, calc(100vw - 32px));
	display: flex;
	flex-direction: column;
	background: var(--color-main-background);
	color: var(--color-main-text);
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large, 12px);
	box-shadow: 0 12px 40px var(--color-box-shadow);
}

.incoming-call__header {
	display: flex;
	gap: 12px;
	align-items: center;
	padding: 16px 18px;
	border-radius: var(--border-radius-large, 12px) var(--border-radius-large, 12px)
		0 0;
	background: var(--color-primary-element);
	color: var(--color-primary-element-text);
}

.incoming-call__icon {
	width: 40px;
	height: 40px;
	flex: none;
	display: flex;
	align-items: center;
	justify-content: center;
	border-radius: 50%;
	background: var(--color-primary-element-text);
	color: var(--color-primary-element);
}

.incoming-call__heading {
	flex: 1;
	min-width: 0;
	display: flex;
	flex-direction: column;
}

.incoming-call__timer {
	font-weight: 600;
	font-variant-numeric: tabular-nums;
}

.incoming-call__close {
	color: var(--color-primary-element-text);
}

.incoming-call__body {
	display: flex;
	flex-direction: column;
	gap: 12px;
	padding: 16px 18px;
}

.incoming-call__found,
.incoming-call__help,
.incoming-call__names span {
	color: var(--color-text-maxcontrast);
}

.incoming-call__help {
	margin: 0;
}

.incoming-call__match {
	display: flex;
	gap: 12px;
	align-items: center;
}

.incoming-call__facts {
	display: flex;
	flex-direction: column;
	gap: 4px;
	margin: 0;
}

/* Label and value side by side, as board PqIncomingCall draws the facts. */
.incoming-call__fact {
	display: grid;
	grid-template-columns: 8em minmax(0, 1fr);
	gap: 8px;
	min-width: 0;
}

.incoming-call__fact dt,
.incoming-call__fact dd {
	/* Nextcloud's server.css pads every dt and dd 12px and gives dt a
	   130px end-aligned, non-wrapping width; the facts read as compact rows. */
	margin: 0;
	padding: 0;
}

.incoming-call__fact dt {
	width: auto;
	text-align: start;
	white-space: normal;
	color: var(--color-text-maxcontrast);
	font-size: var(--font-size-small, 13px);
}

.incoming-call__fact dd {
	margin: 0;
	overflow-wrap: anywhere;
}

.incoming-call__initials {
	width: 40px;
	height: 40px;
	flex: none;
	display: inline-flex;
	align-items: center;
	justify-content: center;
	border-radius: 50%;
	background: var(--color-background-dark);
	font-weight: 700;
}

.incoming-call__names {
	display: flex;
	flex-direction: column;
}

.incoming-call__actions {
	display: flex;
	flex-wrap: wrap;
	gap: 8px;
	padding: 14px 18px;
	border-top: 1px solid var(--color-border);
}

.incoming-call__spacer {
	flex: 1;
}
</style>
