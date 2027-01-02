<!--
  - SPDX-License-Identifier: EUPL-1.2
  - SPDX-FileCopyrightText: 2026 Conduction B.V.
  -
  - My booking link (board PqBookingLink, left half): the signed-in user's
  - personal booking link with copy and send by email, the note that the
  - calendar itself stays private, switching the link off, and what the
  - other person can choose (duration, window, how), and the appointments
  - booked through the link (who, when, how, what about). Whoever opens
  - the link sees only the free slots in the user's calendar (the public page
  - /book/{token}, BookingLinkPageController).
  -
  - @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
  -->
<template>
	<div class="my-booking-link">
		<NcSettingsSection
			:name="t('pipelinq', 'Send a link, let the other person pick a slot')"
			:description="
				t(
					'pipelinq',
					'Whoever opens the link sees only the free slots in your calendar and picks one. The appointment lands in your calendar.',
				)
			">
			<NcLoadingIcon v-if="loading" :size="24" />

			<NcNoteCard v-else-if="failed" type="error">
				{{ t('pipelinq', 'Your booking link could not be loaded.') }}
			</NcNoteCard>

			<div v-else class="my-booking-link__link">
				<label for="my-booking-link-url" class="my-booking-link__label">{{
					t('pipelinq', 'Your link')
				}}</label>
				<div class="my-booking-link__row">
					<input
						id="my-booking-link-url"
						class="my-booking-link__url"
						type="text"
						readonly
						:value="link.pageUrl"
						data-testid="my-booking-link-url"
						@focus="$event.target.select()" />
					<NcButton data-testid="my-booking-link-copy" @click="copy">
						{{ t('pipelinq', 'Copy') }}
					</NcButton>
				</div>
				<p v-if="copied" class="my-booking-link__status" role="status">
					{{ t('pipelinq', 'Link copied.') }}
				</p>
				<p
					class="my-booking-link__private"
					data-testid="my-booking-link-in-reply">
					{{ inReplyHint }}
				</p>
				<div class="my-booking-link__actions">
					<NcButton
						:href="mailto"
						variant="secondary"
						data-testid="my-booking-link-mail">
						{{ t('pipelinq', 'Send by email') }}
					</NcButton>
					<NcButton
						variant="tertiary"
						:disabled="renewing"
						data-testid="my-booking-link-renew"
						@click="renew">
						{{
							t('pipelinq', 'Switch this link off and make a new one')
						}}
					</NcButton>
				</div>
			</div>
		</NcSettingsSection>

		<NcSettingsSection :name="t('pipelinq', 'What the other person can choose')">
			<div
				v-if="!loading && !failed"
				class="my-booking-link__choices"
				data-testid="my-booking-link-choices">
				<fieldset
					v-for="group in choiceGroups"
					:key="group.choice"
					class="my-booking-link__choice">
					<legend class="my-booking-link__label">
						{{ group.label }}
					</legend>
					<NcCheckboxRadioSwitch
						v-for="option in group.options"
						:key="option.value"
						:modelValue="String(choices[group.choice])"
						:value="String(option.value)"
						type="radio"
						:name="'pipelinq-booking-link-' + group.choice"
						:disabled="saving"
						:data-testid="
							'my-booking-link-' + group.choice + '-' + option.value
						"
						@update:modelValue="choose(group.choice, option.value)">
						{{ option.label }}
					</NcCheckboxRadioSwitch>
				</fieldset>
				<p v-if="saveFailed" class="my-booking-link__error" role="alert">
					{{ t('pipelinq', 'Your choice could not be saved.') }}
				</p>
			</div>
			<p class="my-booking-link__private">
				{{
					t(
						'pipelinq',
						'Your calendar itself stays private: the other person only sees which slots are free, never what is already in it.',
					)
				}}
			</p>
		</NcSettingsSection>

		<NcSettingsSection :name="t('pipelinq', 'Booked through the link')">
			<p
				v-if="!loading && booked.length === 0"
				class="my-booking-link__private"
				data-testid="my-booking-link-booked-none">
				{{ t('pipelinq', 'Nobody has booked through your link yet.') }}
			</p>
			<ul
				v-else-if="!loading"
				class="my-booking-link__booked"
				data-testid="my-booking-link-booked">
				<li
					v-for="booking in booked"
					:key="booking.start + booking.name"
					class="my-booking-link__booking"
					:class="{
						'my-booking-link__booking--cancelled':
							booking.status === 'cancelled',
					}">
					<span class="my-booking-link__booker">{{ booking.name }}</span>
					<span
						v-if="booking.status === 'cancelled'"
						class="my-booking-link__cancelled"
						data-testid="my-booking-link-cancelled">
						{{ t('pipelinq', 'cancelled by the booker') }}
					</span>
					<span class="my-booking-link__when"
						>· {{ when(booking.start) }}</span
					>
					<span v-if="detail(booking)" class="my-booking-link__detail">{{
						detail(booking)
					}}</span>
				</li>
			</ul>
		</NcSettingsSection>
	</div>
</template>

<script>
import { getLanguage, translate as t } from '@nextcloud/l10n'
import {
	NcButton,
	NcCheckboxRadioSwitch,
	NcLoadingIcon,
	NcNoteCard,
	NcSettingsSection,
} from '@nextcloud/vue'
import {
	fetchBookedThroughLink,
	fetchBookingLink,
	fetchBookingLinkChoices,
	mailtoFor,
	revokeBookingLink,
	saveBookingLinkChoices,
} from '../../services/bookingLinkApi.js'

/** What a link offers until the user chooses otherwise (lib/Service/BookingLink/BookingLinkChoices.php). */
const DEFAULT_CHOICES = {
	duration: 30,
	window: 'working-hours',
	how: 'phone-or-video',
}

export default {
	name: 'MyBookingLink',

	components: {
		NcButton,
		NcCheckboxRadioSwitch,
		NcLoadingIcon,
		NcNoteCard,
		NcSettingsSection,
	},

	data() {
		return {
			link: { pageUrl: '' },
			loading: true,
			failed: false,
			copied: false,
			renewing: false,
			choices: { ...DEFAULT_CHOICES },
			saving: false,
			saveFailed: false,
			booked: [],
		}
	},

	computed: {
		/**
		 * The three choices as board PqBookingLink draws them.
		 *
		 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
		 * @return {Array<{choice: string, label: string, options: Array<{value: string|number, label: string}>}>} The groups.
		 */
		choiceGroups() {
			return [
				{
					choice: 'duration',
					label: t('pipelinq', 'Duration'),
					options: [15, 30, 60].map((minutes) => ({
						value: minutes,
						label: t('pipelinq', '{minutes} minutes', { minutes }),
					})),
				},
				{
					choice: 'window',
					label: t('pipelinq', 'Within'),
					options: [
						{
							value: 'working-hours',
							label: t('pipelinq', 'working hours, 9:00 to 17:00'),
						},
						{
							value: 'mornings-to-four-no-friday',
							label: t('pipelinq', '9:00 to 16:00, not on Friday'),
						},
					],
				},
				{
					choice: 'how',
					label: t('pipelinq', 'How'),
					options: [
						{
							value: 'phone-or-video',
							label: t(
								'pipelinq',
								'phone or video call, the other person chooses',
							),
						},
						{ value: 'phone', label: t('pipelinq', 'phone only') },
						{ value: 'desk', label: t('pipelinq', 'at the desk') },
					],
				},
			]
		},

		/**
		 * How the link goes into a ticket reply (board PqBookingLink "In een ticketantwoord zetten").
		 *
		 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
		 * @return {string} The hint, naming the saved reply placeholder.
		 */
		inReplyHint() {
			return t(
				'pipelinq',
				'In a ticket reply or an email: pick a saved reply with {placeholder} and your link is filled in.',
				{ placeholder: '{{agent.bookingLink}}' },
			)
		},

		/**
		 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
		 * @return {string} A mailto: address that sends the link.
		 */
		mailto() {
			return mailtoFor(
				this.link.pageUrl,
				t('pipelinq', 'Pick a moment for our appointment'),
				t(
					'pipelinq',
					'Through this link you can pick a free moment in my calendar.',
				),
			)
		},
	},

	mounted() {
		this.load()
	},

	methods: {
		t,

		/**
		 * Read the user's link.
		 *
		 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
		 * @return {Promise<void>} Resolves when the link is shown.
		 */
		async load() {
			this.loading = true
			this.failed = false
			try {
				const [link, choices] = await Promise.all([
					fetchBookingLink(),
					fetchBookingLinkChoices(),
				])
				this.link = link
				this.choices = { ...DEFAULT_CHOICES, ...choices }
			} catch {
				this.failed = true
			} finally {
				this.loading = false
			}
			try {
				this.booked = await fetchBookedThroughLink()
			} catch {
				this.booked = []
			}
		},

		/**
		 * A booking's moment as the board writes it: weekday, day, month and time.
		 *
		 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
		 * @param {string} start ISO-8601.
		 * @return {string} The moment, or the start as given when it is no date.
		 */
		when(start) {
			const moment = new Date(start)
			if (Number.isNaN(moment.getTime())) {
				return start
			}
			return moment.toLocaleString(getLanguage(), {
				weekday: 'short',
				day: 'numeric',
				month: 'short',
				hour: '2-digit',
				minute: '2-digit',
			})
		},

		/**
		 * How the appointment takes place and what it is about, as one line.
		 *
		 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
		 * @param {{channel: string, subject: string}} booking The booking.
		 * @return {string} The line, empty when neither is known.
		 */
		detail(booking) {
			const how = {
				phone: t('pipelinq', 'phone call'),
				video: t('pipelinq', 'video call'),
				desk: t('pipelinq', 'at the desk'),
			}[booking.channel]
			return [how, booking.subject].filter(Boolean).join(' · ')
		},

		/**
		 * Copy the link to the clipboard.
		 *
		 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
		 * @return {Promise<void>} Resolves once copied.
		 */
		async copy() {
			try {
				await navigator.clipboard.writeText(this.link.pageUrl)
				this.copied = true
			} catch {
				this.copied = false
			}
		},

		/**
		 * Save one choice; on failure the previous choice stays shown.
		 *
		 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
		 * @param {string} choice `duration`, `window` or `how`.
		 * @param {string|number} value The option chosen.
		 * @return {Promise<void>} Resolves once saved.
		 */
		async choose(choice, value) {
			const before = { ...this.choices }
			this.choices = { ...this.choices, [choice]: value }
			this.saving = true
			this.saveFailed = false
			try {
				this.choices = await saveBookingLinkChoices({ [choice]: value })
			} catch {
				this.choices = before
				this.saveFailed = true
			} finally {
				this.saving = false
			}
		},

		/**
		 * Switch the current link off and show the new one.
		 *
		 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
		 * @return {Promise<void>} Resolves when the new link is shown.
		 */
		async renew() {
			this.renewing = true
			try {
				await revokeBookingLink()
				this.copied = false
				await this.load()
			} catch {
				this.failed = true
			} finally {
				this.renewing = false
			}
		},
	},
}
</script>

<style scoped>
.my-booking-link__row {
	display: flex;
	gap: 8px;
	align-items: center;
}

.my-booking-link__url {
	flex: 1;
	min-width: 0;
}

.my-booking-link__label {
	display: block;
	margin-bottom: 4px;
	font-weight: bold;
}

.my-booking-link__actions {
	display: flex;
	flex-wrap: wrap;
	gap: 8px;
	margin-top: 12px;
}

.my-booking-link__status,
.my-booking-link__private {
	color: var(--color-text-maxcontrast);
}

.my-booking-link__choice {
	margin: 0 0 12px;
	padding: 0;
	border: 0;
}

.my-booking-link__booked {
	margin: 0;
	padding: 0;
	list-style: none;
}

.my-booking-link__booking {
	padding: 8px 0;
	border-bottom: 1px solid var(--color-border);
}

.my-booking-link__booking--cancelled .my-booking-link__when {
	text-decoration: line-through;
	color: var(--color-text-maxcontrast);
}

.my-booking-link__cancelled {
	margin-inline-start: 4px;
	color: var(--color-text-maxcontrast);
}

.my-booking-link__booker {
	font-weight: bold;
}

.my-booking-link__when,
.my-booking-link__detail {
	color: var(--color-text-maxcontrast);
}

.my-booking-link__detail {
	display: block;
}

.my-booking-link__error {
	color: var(--color-error-text);
}
</style>
