<!--
SPDX-License-Identifier: EUPL-1.2
SPDX-FileCopyrightText: 2026 Conduction B.V.

"Transcript and summary" on a contact moment (board PqContactmoment,
contact-moments-call-review task 1.5). Shows the summary, which the agent can
correct, and the transcript, which is read only. While the recording is being
written out, or when that could not happen, the card says so and why. Renders
nothing on other tickets and on a contact moment without a recording.

@spec openspec/changes/contact-moments-call-review/specs/call-review/spec.md#requirement-a-recorded-call-is-transcribed-and-summarised-req-crv-001
-->
<template>
	<section v-if="visible" class="call-transcript" data-testid="call-transcript">
		<header class="call-transcript__head">
			<h3 class="call-transcript__title">
				{{ t('pipelinq', 'Transcript and summary') }}
			</h3>
			<span v-if="transcribedLabel" class="call-transcript__meta">
				{{ transcribedLabel }}
			</span>
			<span class="call-transcript__badge">
				{{ t('pipelinq', 'Audio not kept') }}
			</span>
		</header>

		<p v-if="transcriptStatus === 'pending'" class="call-transcript__state" data-testid="call-transcript-pending">
			{{ t('pipelinq', 'The recording is being transcribed. This can take a few minutes for a long call.') }}
		</p>
		<p
			v-else-if="transcriptStatus === 'failed' || transcriptStatus === 'unavailable'"
			class="call-transcript__state call-transcript__state--problem"
			role="status"
			data-testid="call-transcript-problem">
			{{ problemText }}
		</p>

		<template v-if="transcriptStatus === 'done'">
			<div class="call-transcript__summary">
				<h4>{{ t('pipelinq', 'Summary') }}</h4>
				<template v-if="editing">
					<NcTextArea
						v-model="draft"
						:label="t('pipelinq', 'Summary')"
						:maxlength="4000"
						resize="vertical"
						data-testid="call-summary-input" />
					<p v-if="saveError" class="call-transcript__error" role="alert">
						{{ saveError }}
					</p>
					<div class="call-transcript__actions">
						<NcButton
							variant="primary"
							:disabled="saving"
							data-testid="call-summary-save"
							@click="saveSummary">
							{{ t('pipelinq', 'Save summary') }}
						</NcButton>
						<NcButton :disabled="saving" @click="cancelEdit">
							{{ t('pipelinq', 'Cancel') }}
						</NcButton>
					</div>
				</template>
				<template v-else>
					<p v-if="summary" class="call-transcript__summary-text" data-testid="call-summary">
						{{ summary }}
					</p>
					<p v-else class="call-transcript__muted" data-testid="call-summary-empty">
						{{ t('pipelinq', 'No summary yet. Hermiq writes one when it is installed, or you can write it yourself.') }}
					</p>
					<NcButton variant="tertiary" data-testid="call-summary-edit" @click="startEdit">
						{{ summary ? t('pipelinq', 'Correct summary') : t('pipelinq', 'Write summary') }}
					</NcButton>
				</template>
			</div>

			<div v-if="lines.length > 0" class="call-transcript__lines">
				<h4>{{ linesHeading }}</h4>
				<ol class="call-transcript__list" data-testid="call-transcript-lines">
					<li v-for="(line, index) in shownLines" :key="index" class="call-transcript__line">
						<span v-if="line.time" class="call-transcript__time">{{ line.time }}</span>
						<span v-if="line.speaker" class="call-transcript__speaker">{{ line.speaker }}</span>
						<span class="call-transcript__text">{{ line.text }}</span>
					</li>
				</ol>
				<NcButton
					v-if="lines.length > previewCount"
					variant="tertiary"
					:aria-expanded="showAll ? 'true' : 'false'"
					data-testid="call-transcript-toggle"
					@click="showAll = !showAll">
					{{ showAll ? t('pipelinq', 'Show fewer lines') : t('pipelinq', 'Show all lines') }}
				</NcButton>
			</div>
		</template>

		<p class="call-transcript__foot">
			{{ t('pipelinq', 'Made by the speech to text in Nextcloud after the recording was linked to this contact moment. If that fails, it says why here.') }}
		</p>
	</section>
</template>

<script>
import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import { NcButton, NcTextArea } from '@nextcloud/vue'

/** How many transcript lines show before Show all lines. */
const PREVIEW_COUNT = 5

/** A line written as `00:41 Pieter: text`. */
const TIMED_LINE = /^\[?(\d{1,2}:\d{2}(?::\d{2})?)\]?\s+([^:]{1,60}):\s*(.*)$/

/**
 * Split a transcript into lines, reading a time and speaker where the
 * provider wrote them.
 *
 * @param {string} transcript The transcript.
 * @return {Array<{time: string, speaker: string, text: string}>} The lines.
 */
export function transcriptLines(transcript) {
	return String(transcript ?? '')
		.split(/\r?\n/)
		.map((raw) => raw.trim())
		.filter((raw) => raw !== '')
		.map((raw) => {
			const match = TIMED_LINE.exec(raw)
			if (match) {
				return { time: match[1], speaker: match[2].trim(), text: match[3] }
			}
			return { time: '', speaker: '', text: raw }
		})
}

export default {
	name: 'CallTranscriptSection',
	components: { NcButton, NcTextArea },
	props: {
		/** The ticket id (`@objectId`). */
		ticketId: {
			type: String,
			default: '',
		},

		/** The ticket type (`@object.ticketType`): only contact moments carry a transcript. */
		ticketType: {
			type: String,
			default: '',
		},

		/** `@object.transcriptStatus`: pending, done, failed or unavailable. */
		transcriptStatus: {
			type: String,
			default: '',
		},

		/** `@object.transcriptStatusReason`: why there is no transcript. */
		transcriptStatusReason: {
			type: String,
			default: '',
		},

		/** `@object.transcript`. */
		transcript: {
			type: String,
			default: '',
		},

		/** `@object.callSummary`. */
		callSummary: {
			type: String,
			default: '',
		},

		/** `@object.transcribedAt`. */
		transcribedAt: {
			type: String,
			default: '',
		},
	},

	data() {
		return {
			summary: this.callSummary,
			draft: '',
			editing: false,
			saving: false,
			saveError: '',
			showAll: false,
			previewCount: PREVIEW_COUNT,
		}
	},

	computed: {
		/**
		 * Whether this card applies: a contact moment with a transcript status.
		 *
		 * @return {boolean} True to render.
		 */
		visible() {
			return this.ticketType === 'interaction' && this.transcriptStatus !== ''
		},

		/**
		 * The transcript as lines.
		 *
		 * @return {Array<object>} The lines.
		 */
		lines() {
			return transcriptLines(this.transcript)
		},

		/**
		 * The lines on show.
		 *
		 * @return {Array<object>} The first few, or all.
		 */
		shownLines() {
			return this.showAll ? this.lines : this.lines.slice(0, PREVIEW_COUNT)
		},

		/**
		 * "Transcript, 5 of 23 lines".
		 *
		 * @return {string} The heading.
		 */
		linesHeading() {
			if (this.lines.length <= PREVIEW_COUNT || this.showAll) {
				return t('pipelinq', 'Transcript, {count} lines', { count: this.lines.length })
			}
			return t('pipelinq', 'Transcript, {shown} of {count} lines', { shown: PREVIEW_COUNT, count: this.lines.length })
		},

		/**
		 * "Transcribed at 09:20".
		 *
		 * @return {string} The label, or '' without a time.
		 */
		transcribedLabel() {
			const at = new Date(this.transcribedAt)
			if (this.transcribedAt === '' || Number.isNaN(at.getTime())) {
				return ''
			}
			const time = at.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })
			return t('pipelinq', 'Transcribed at {time}', { time })
		},

		/**
		 * Why there is no transcript, in the user's words.
		 *
		 * @return {string} The sentence.
		 */
		problemText() {
			const reasons = {
				'no-provider': t('pipelinq', 'No transcript: no speech-to-text app is installed in Nextcloud.'),
				'recording-expired': t('pipelinq', 'No transcript: the telephony platform had already deleted the recording.'),
				'no-agent': t('pipelinq', 'No transcript: no agent is linked to this contact moment.'),
				'download-failed': t('pipelinq', 'No transcript: the recording could not be fetched from the telephony platform.'),
				'task-failed': t('pipelinq', 'No transcript: speech to text could not process the recording.'),
			}
			return reasons[this.transcriptStatusReason] ?? t('pipelinq', 'No transcript could be made of this recording.')
		},
	},

	watch: {
		/**
		 * Follow a summary that changed on the server.
		 *
		 * @param {string} value The new summary.
		 */
		callSummary(value) {
			if (!this.editing) {
				this.summary = value
			}
		},
	},

	methods: {
		/** Open the summary for correcting. */
		startEdit() {
			this.draft = this.summary
			this.saveError = ''
			this.editing = true
		},

		/** Close the editor without saving. */
		cancelEdit() {
			this.editing = false
			this.saveError = ''
		},

		/**
		 * Save the corrected summary onto the contact moment.
		 *
		 * @return {Promise<void>}
		 */
		async saveSummary() {
			this.saving = true
			this.saveError = ''
			try {
				const value = this.draft.trim()
				await axios.patch(
					generateUrl(`/apps/openregister/api/objects/pipelinq/ticket/${encodeURIComponent(this.ticketId)}`),
					{ callSummary: value },
				)
				this.summary = value
				this.editing = false
			} catch (error) {
				this.saveError = t('pipelinq', 'The summary could not be saved. Try again.')
			} finally {
				this.saving = false
			}
		},
	},
}
</script>

<style scoped>
.call-transcript {
	display: flex;
	flex-direction: column;
	gap: 12px;
}

.call-transcript__head {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	gap: 8px 12px;
}

.call-transcript__title {
	margin: 0;
	font-size: 1.1em;
	font-weight: bold;
}

.call-transcript__meta,
.call-transcript__muted,
.call-transcript__foot {
	color: var(--color-text-maxcontrast);
}

.call-transcript__badge {
	padding: 2px 8px;
	border-radius: var(--border-radius-pill);
	background: var(--color-background-dark);
	color: var(--color-main-text);
	font-size: 0.9em;
}

.call-transcript__state--problem,
.call-transcript__error {
	color: var(--color-error-text);
}

.call-transcript__summary h4,
.call-transcript__lines h4 {
	margin: 0 0 4px;
	font-weight: bold;
}

.call-transcript__summary-text {
	margin: 0 0 4px;
}

.call-transcript__actions {
	display: flex;
	gap: 8px;
	margin-top: 8px;
}

.call-transcript__list {
	margin: 0;
	padding: 0;
	list-style: none;
}

.call-transcript__line {
	display: grid;
	grid-template-columns: auto auto 1fr;
	gap: 4px 12px;
	padding: 4px 0;
	border-bottom: 1px solid var(--color-border);
}

.call-transcript__time {
	color: var(--color-text-maxcontrast);
	font-variant-numeric: tabular-nums;
}

.call-transcript__speaker {
	font-weight: bold;
}

.call-transcript__text {
	grid-column: 3;
}

.call-transcript__foot {
	margin: 0;
	font-size: 0.9em;
}
</style>
