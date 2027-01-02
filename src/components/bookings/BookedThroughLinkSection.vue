<!--
  - SPDX-License-Identifier: EUPL-1.2
  - SPDX-FileCopyrightText: 2027 Conduction B.V.
  -
  - The "Booked through the link" section of the MyBookingLink settings page:
  - the appointments booked through the user's link (who, when, how, what
  - about). A settings section has no endpoint list, so this part stays a
  - registered section component (pipelinq#7000).
  -->
<template>
	<div class="booked-through-link">
		<NcLoadingIcon v-if="loading" :size="24" />
		<p
			v-else-if="booked.length === 0"
			class="booked-through-link__none"
			data-testid="my-booking-link-booked-none">
			{{ t('pipelinq', 'Nobody has booked through your link yet.') }}
		</p>
		<ul v-else class="booked-through-link__list" data-testid="my-booking-link-booked">
			<li
				v-for="booking in booked"
				:key="booking.start + booking.name"
				class="booked-through-link__booking"
				:class="{ 'booked-through-link__booking--cancelled': booking.status === 'cancelled' }">
				<span class="booked-through-link__booker">{{ booking.name }}</span>
				<span
					v-if="booking.status === 'cancelled'"
					class="booked-through-link__cancelled"
					data-testid="my-booking-link-cancelled">
					{{ t('pipelinq', 'cancelled by the booker') }}
				</span>
				<span class="booked-through-link__when">· {{ when(booking.start) }}</span>
				<span v-if="detail(booking)" class="booked-through-link__detail">{{ detail(booking) }}</span>
			</li>
		</ul>
	</div>
</template>

<script>
import { getLanguage, translate as t } from '@nextcloud/l10n'
import { NcLoadingIcon } from '@nextcloud/vue'
import { fetchBookedThroughLink } from '../../services/bookingLinkApi.js'

export default {
	name: 'BookedThroughLinkSection',
	components: {
		NcLoadingIcon,
	},

	data() {
		return {
			loading: true,
			booked: [],
		}
	},

	mounted() {
		this.load()
	},

	methods: {
		t,

		/**
		 * Read the appointments booked through the link; a failed read shows none.
		 * @spec openspec/changes/declarative-pages-mixed-2-my-booking-link/specs/appointment-booking/spec.md#requirement-my-booking-link-is-a-declared-settings-page
		 */
		async load() {
			this.loading = true
			try {
				this.booked = await fetchBookedThroughLink()
			} catch {
				this.booked = []
			} finally {
				this.loading = false
			}
		},

		/**
		 * The start of a booking in the user's language.
		 *
		 * @param {string} start ISO start time.
		 * @return {string} The formatted moment, or the raw value when it is not a date.
		 * @spec openspec/changes/declarative-pages-mixed-2-my-booking-link/specs/appointment-booking/spec.md#requirement-my-booking-link-is-a-declared-settings-page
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
		 * How the appointment takes place and what it is about.
		 *
		 * @param {object} booking The booking.
		 * @return {string} The detail line, or ''.
		 * @spec openspec/changes/declarative-pages-mixed-2-my-booking-link/specs/appointment-booking/spec.md#requirement-my-booking-link-is-a-declared-settings-page
		 */
		detail(booking) {
			const how = {
				phone: t('pipelinq', 'phone call'),
				video: t('pipelinq', 'video call'),
				desk: t('pipelinq', 'at the desk'),
			}[booking.channel]
			return [how, booking.subject].filter(Boolean).join(' · ')
		},
	},
}
</script>

<style scoped>
.booked-through-link__none,
.booked-through-link__when,
.booked-through-link__detail {
	color: var(--color-text-maxcontrast);
}

.booked-through-link__list {
	display: flex;
	flex-direction: column;
	gap: 4px;
}

.booked-through-link__booking--cancelled .booked-through-link__when {
	text-decoration: line-through;
	color: var(--color-text-maxcontrast);
}

.booked-through-link__cancelled {
	margin-inline-start: 4px;
	color: var(--color-text-maxcontrast);
}
</style>
