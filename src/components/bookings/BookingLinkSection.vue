<!--
  - SPDX-License-Identifier: EUPL-1.2
  - SPDX-FileCopyrightText: 2027 Conduction B.V.
  -
  - The "Send a link" section of the MyBookingLink settings page: the signed-in
  - user's personal booking link with Copy, Send by email and switching the
  - link off. A settings field cannot show a read-only link with Copy or a
  - mailto button, so this part stays a registered section component
  - (pipelinq#7000).
  -->
<template>
	<div class="booking-link-section">
		<NcLoadingIcon v-if="loading" :size="24" />
		<NcNoteCard v-else-if="failed" type="error">
			{{ t('pipelinq', 'Your booking link could not be loaded.') }}
		</NcNoteCard>
		<div v-else class="booking-link-section__link">
			<label for="my-booking-link-url" class="booking-link-section__label">{{
				t('pipelinq', 'Your link')
			}}</label>
			<div class="booking-link-section__row">
				<input
					id="my-booking-link-url"
					class="booking-link-section__url"
					type="text"
					readonly
					:value="link.pageUrl"
					data-testid="my-booking-link-url"
					@focus="$event.target.select()">
				<NcButton data-testid="my-booking-link-copy" @click="copy">
					{{ t('pipelinq', 'Copy') }}
				</NcButton>
			</div>
			<p v-if="copied" class="booking-link-section__status" role="status">
				{{ t('pipelinq', 'Link copied.') }}
			</p>
			<p class="booking-link-section__private" data-testid="my-booking-link-in-reply">
				{{ inReplyHint }}
			</p>
			<div class="booking-link-section__actions">
				<NcButton :href="mailto" variant="secondary" data-testid="my-booking-link-mail">
					{{ t('pipelinq', 'Send by email') }}
				</NcButton>
				<NcButton
					variant="tertiary"
					:disabled="renewing"
					data-testid="my-booking-link-renew"
					@click="renew">
					{{ t('pipelinq', 'Switch this link off and make a new one') }}
				</NcButton>
			</div>
		</div>
	</div>
</template>

<script>
import { translate as t } from '@nextcloud/l10n'
import { NcButton, NcLoadingIcon, NcNoteCard } from '@nextcloud/vue'
import { fetchBookingLink, mailtoFor, revokeBookingLink } from '../../services/bookingLinkApi.js'

export default {
	name: 'BookingLinkSection',
	components: {
		NcButton,
		NcLoadingIcon,
		NcNoteCard,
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
		 * How to put the link in a saved reply.
		 *
		 * @return {string} The hint.
		 * @spec openspec/changes/declarative-pages-mixed-2-my-booking-link/specs/appointment-booking/spec.md#requirement-my-booking-link-is-a-declared-settings-page
		 */
		inReplyHint() {
			return t(
				'pipelinq',
				'In a ticket reply or an email: pick a saved reply with {placeholder} and your link is filled in.',
				{ placeholder: '{{agent.bookingLink}}' },
			)
		},

		/**
		 * The mailto link that sends the booking link.
		 *
		 * @return {string} The mailto URL.
		 * @spec openspec/changes/declarative-pages-mixed-2-my-booking-link/specs/appointment-booking/spec.md#requirement-my-booking-link-is-a-declared-settings-page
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
		 * Read the user's booking link.
		 * @spec openspec/changes/declarative-pages-mixed-2-my-booking-link/specs/appointment-booking/spec.md#requirement-my-booking-link-is-a-declared-settings-page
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
		 * @spec openspec/changes/declarative-pages-mixed-2-my-booking-link/specs/appointment-booking/spec.md#requirement-my-booking-link-is-a-declared-settings-page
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
		 * Switch the link off; the next read makes a new one.
		 * @spec openspec/changes/declarative-pages-mixed-2-my-booking-link/specs/appointment-booking/spec.md#requirement-my-booking-link-is-a-declared-settings-page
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
.booking-link-section__row {
	display: flex;
	gap: 8px;
	align-items: center;
}

.booking-link-section__url {
	flex: 1;
}

.booking-link-section__actions {
	display: flex;
	flex-wrap: wrap;
	gap: 8px;
}

.booking-link-section__private,
.booking-link-section__status {
	color: var(--color-text-maxcontrast);
}
</style>
