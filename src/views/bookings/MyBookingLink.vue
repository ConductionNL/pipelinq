<!--
  - SPDX-License-Identifier: EUPL-1.2
  - SPDX-FileCopyrightText: 2026 Conduction B.V.
  -
  - My booking link (board PqBoekingslink, left half): the signed-in user's
  - personal booking link with copy and send by email, the note that the
  - calendar itself stays private, and switching the link off. Whoever opens
  - the link sees only the free slots in the user's calendar (the public page
  - /book/{token}, BookingLinkPageController).
  -
  - @spec openspec/changes/specify-capability-rows/tasks.md#task-34.1
  -->
<template>
	<div class="my-booking-link">
		<NcSettingsSection
			:name="t('pipelinq', 'Send a link, let the other person pick a slot')"
			:description="t('pipelinq', 'Whoever opens the link sees only the free slots in your calendar and picks one. The appointment lands in your calendar.')">
			<NcLoadingIcon v-if="loading" :size="24" />

			<NcNoteCard v-else-if="failed" type="error">
				{{ t('pipelinq', 'Your booking link could not be loaded.') }}
			</NcNoteCard>

			<div v-else class="my-booking-link__link">
				<label for="my-booking-link-url" class="my-booking-link__label">{{ t('pipelinq', 'Your link') }}</label>
				<div class="my-booking-link__row">
					<input
						id="my-booking-link-url"
						class="my-booking-link__url"
						type="text"
						readonly
						:value="link.pageUrl"
						data-testid="my-booking-link-url"
						@focus="$event.target.select()">
					<NcButton data-testid="my-booking-link-copy" @click="copy">
						{{ t('pipelinq', 'Copy') }}
					</NcButton>
				</div>
				<p v-if="copied" class="my-booking-link__status" role="status">
					{{ t('pipelinq', 'Link copied.') }}
				</p>
				<div class="my-booking-link__actions">
					<NcButton :href="mailto" variant="secondary" data-testid="my-booking-link-mail">
						{{ t('pipelinq', 'Send by email') }}
					</NcButton>
					<NcButton variant="tertiary" :disabled="renewing" data-testid="my-booking-link-renew" @click="renew">
						{{ t('pipelinq', 'Switch this link off and make a new one') }}
					</NcButton>
				</div>
			</div>
		</NcSettingsSection>

		<NcSettingsSection :name="t('pipelinq', 'What the other person can choose')">
			<ul class="my-booking-link__facts">
				<li>{{ t('pipelinq', 'Duration: 30 minutes') }}</li>
				<li>{{ t('pipelinq', 'Within: working hours, Monday to Friday, 9:00 to 17:00, up to 60 days ahead') }}</li>
				<li>{{ t('pipelinq', 'How: phone or video call, the other person chooses') }}</li>
			</ul>
			<p class="my-booking-link__private">
				{{ t('pipelinq', 'Your calendar itself stays private: the other person only sees which slots are free, never what is already in it.') }}
			</p>
		</NcSettingsSection>
	</div>
</template>

<script>
import { translate as t } from '@nextcloud/l10n'
import { NcButton, NcLoadingIcon, NcNoteCard, NcSettingsSection } from '@nextcloud/vue'
import { fetchBookingLink, mailtoFor, revokeBookingLink } from '../../services/bookingLinkApi.js'

export default {
	name: 'MyBookingLink',

	components: {
		NcButton,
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
		}
	},

	computed: {
		/**
		 * @spec openspec/changes/specify-capability-rows/tasks.md#task-34.1
		 * @return {string} A mailto: address that sends the link.
		 */
		mailto() {
			return mailtoFor(
				this.link.pageUrl,
				t('pipelinq', 'Pick a moment for our appointment'),
				t('pipelinq', 'Through this link you can pick a free moment in my calendar.'),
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
		 * @spec openspec/changes/specify-capability-rows/tasks.md#task-34.1
		 * @return {Promise<void>} Resolves when the link is shown.
		 */
		async load() {
			this.loading = true
			this.failed = false
			try {
				this.link = await fetchBookingLink()
			} catch {
				this.failed = true
			} finally {
				this.loading = false
			}
		},

		/**
		 * Copy the link to the clipboard.
		 *
		 * @spec openspec/changes/specify-capability-rows/tasks.md#task-34.1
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
		 * Switch the current link off and show the new one.
		 *
		 * @spec openspec/changes/specify-capability-rows/tasks.md#task-34.1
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

.my-booking-link__facts {
	margin: 0 0 8px;
	padding-inline-start: 20px;
	list-style: disc;
}
</style>
