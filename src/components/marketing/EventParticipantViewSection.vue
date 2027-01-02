<!--
  SPDX-License-Identifier: EUPL-1.2
  SPDX-FileCopyrightText: 2026 Conduction B.V.

  What an attendee gets: a still preview of the confirmation mail (with its
  calendar file and cancel link), when the reminder follows, and the page the
  cancel link opens once the attendee has cancelled. It shows; it sends
  nothing. Board PqEvent, "Wat een deelnemer krijgt".

  @spec openspec/specs/marketing-events-and-attendees/spec.md#requirement-attendees-get-a-confirmation-a-reminder-and-a-way-to-cancel-req-mev-003
-->
<template>
	<div class="event-preview" data-testid="event-participant-view">
		<strong class="event-preview__title">{{
			t('pipelinq', 'What an attendee gets')
		}}</strong>
		<p class="event-preview__mail" data-testid="event-participant-confirmation">
			{{ confirmation }}
		</p>
		<p class="event-preview__note" data-testid="event-participant-reminder">
			{{ reminder }}
		</p>
		<div class="event-preview__page" data-testid="event-participant-cancelled">
			<strong>{{ t('pipelinq', 'Your registration is cancelled') }}</strong>
			<span>{{
				t(
					'pipelinq',
					'Your registration for {title} is cancelled. Thank you for letting us know.',
					{ title },
				)
			}}</span>
			<span class="event-preview__note">{{
				t(
					'pipelinq',
					'The first on the waiting list then gets the place and a mail.',
				)
			}}</span>
		</div>
	</div>
</template>

<script>
import { getLanguage, translate as t } from '@nextcloud/l10n'

/**
 * A moment in words in the reader's language: "Thursday 12 November, 19:30".
 *
 * @param {string} value An ISO date-time.
 * @return {string} The moment, or '' when it does not parse.
 */
function moment(value) {
	const date = new Date(value)
	if (!value || Number.isNaN(date.getTime())) {
		return ''
	}
	const language = getLanguage()
	const day = date.toLocaleDateString(language, {
		weekday: 'long',
		day: 'numeric',
		month: 'long',
	})
	const time = date.toLocaleTimeString(language, {
		hour: '2-digit',
		minute: '2-digit',
	})
	return `${day} ${time}`
}

export default {
	name: 'EventParticipantViewSection',

	props: {
		/** The event record. */
		event: {
			type: Object,
			default: null,
		},
	},

	computed: {
		/** @return {string} The event's title. */
		title() {
			return String(this.event?.title ?? '')
		},

		/**
		 * The confirmation mail in one line: who, when and where, the
		 * calendar file and the way to cancel.
		 *
		 * @return {string}
		 * @spec openspec/specs/marketing-events-and-attendees/spec.md#requirement-attendees-get-a-confirmation-a-reminder-and-a-way-to-cancel-req-mev-003
		 */
		confirmation() {
			const parts = [
				moment(this.event?.startAt),
				String(this.event?.venue ?? ''),
			].filter((part) => part !== '')
			return t(
				'pipelinq',
				'Confirmation: You are registered for {title}, {when}. Attachment: event.ics. Can you not come? Cancel through the link in this mail.',
				{
					title: this.title,
					when: parts.join(', '),
				},
			)
		},

		/**
		 * When the reminder follows: the event's own reminder moment, else
		 * the default of 24 hours before the start.
		 *
		 * @return {string}
		 * @spec openspec/specs/marketing-events-and-attendees/spec.md#requirement-attendees-get-a-confirmation-a-reminder-and-a-way-to-cancel-req-mev-003
		 */
		reminder() {
			const at = moment(this.event?.reminderAt)
			return at !== ''
				? t('pipelinq', 'A reminder with the same link follows on {when}.', {
						when: at,
					})
				: t(
						'pipelinq',
						'A reminder with the same link follows 24 hours before the start.',
					)
		},
	},

	methods: { t },
}
</script>

<style scoped lang="scss">
.event-preview {
	display: flex;
	flex-direction: column;
	gap: 10px;
	padding: 12px 14px;
	border: 1px dashed var(--color-border-maxcontrast);
	border-radius: var(--border-radius-large);
}

.event-preview__title {
	font-size: 14px;
}

.event-preview__mail {
	margin: 0;
	padding: 10px 12px;
	border-radius: var(--border-radius-element, 8px);
	background: var(--color-primary-element-light);
	color: var(--color-primary-element-light-text);
	font-size: 14px;
	line-height: 1.4;
}

.event-preview__note {
	margin: 0;
	font-size: 13px;
	color: var(--color-text-maxcontrast);
}

.event-preview__page {
	display: flex;
	flex-direction: column;
	gap: 6px;
	padding: 14px;
	border: 1px solid var(--color-border-dark);
	border-radius: var(--border-radius-large);
	background: var(--color-main-background);
	font-size: 14px;
}
</style>
