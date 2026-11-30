<!--
  - SPDX-License-Identifier: EUPL-1.2
  - SPDX-FileCopyrightText: 2026 Conduction B.V.
  -
  - The mobile timer (board PqMobiel, row work-time-on-phone): write down
  - hours on a phone, also without a connection. Pick a client or a lead,
  - then Start, Pause and Stop. The timer is the time-tracker leaf's capture
  - widget (nextcloud-vue CnTimeCapture): Stop books the time on the picked
  - record as a TimeManager time entry through OpenRegister
  - (POST .../time-tracker/time), kept in the offline queue `pipelinq-time`
  - until there is a connection, under one idempotency key. Pipelinq keeps no
  - time entry of its own (REQ-001).
  -
  - @spec openspec/changes/time-entry-mobile-offline/tasks.md#task-2.1
  -->
<template>
	<div class="mobile-timer" data-testid="mobile-timer">
		<CnPageHeader
			:title="t('pipelinq', 'Timer')"
			:description="t('pipelinq', 'Write down your hours, also without a connection.')"
			icon="Timer" />

		<CnSegmentedControl
			:modelValue="kind"
			:options="kindOptions"
			:ariaLabel="t('pipelinq', 'Book on')"
			mode="toggle"
			class="mobile-timer__kind"
			@update:modelValue="setKind" />

		<CnResourceSelect
			:key="kind"
			register="pipelinq"
			:schema="kind"
			:labelField="kind === 'lead' ? 'title' : 'name'"
			:modelValue="objectId"
			:inputLabel="kind === 'lead' ? t('pipelinq', 'Lead') : t('pipelinq', 'Client')"
			:placeholder="kind === 'lead' ? t('pipelinq', 'Search a lead') : t('pipelinq', 'Search a client')"
			:allowCreate="false"
			:preload="true"
			class="mobile-timer__target"
			data-testid="mobile-timer-target"
			@update:modelValue="objectId = $event || ''" />

		<NcTextField
			:modelValue="note"
			:label="t('pipelinq', 'What did you work on?')"
			class="mobile-timer__note"
			@update:modelValue="note = $event" />

		<CnTimeCapture
			register="pipelinq"
			:schema="kind"
			:objectId="objectId"
			queue="pipelinq-time"
			:note="noteToSend"
			project="Pipelinq"
			class="mobile-timer__capture"
			@state="onState"
			@captured="onCaptured" />

		<p v-if="lastBooked" class="mobile-timer__booked" role="status" data-testid="mobile-timer-booked">
			{{ lastBooked }}
		</p>
	</div>
</template>

<script>
import { CnPageHeader, CnResourceSelect, CnSegmentedControl, CnTimeCapture } from '@conduction/nextcloud-vue'
import { translate as t } from '@nextcloud/l10n'
import { generateFilePath } from '@nextcloud/router'
import { NcTextField } from '@nextcloud/vue'
import { isLocationOn, locate, noteWithLocation } from '../../services/timerLocation.js'
import { pointManifestAtTimer } from '../../services/timerManifest.js'

export default {
	name: 'MobileTimer',

	components: { CnPageHeader, CnResourceSelect, CnSegmentedControl, CnTimeCapture, NcTextField },

	data() {
		return {
			kind: 'client',
			objectId: '',
			note: '',
			lastBooked: '',
			position: null,
		}
	},

	computed: {
		/**
		 * The note with this device's location when the user switched it on (REQ-004).
		 *
		 * @return {string}
		 * @spec openspec/changes/time-entry-mobile-offline/tasks.md#task-2.4
		 */
		noteToSend() {
			return noteWithLocation(this.note, this.position, t('pipelinq', 'Location'))
		},

		/**
		 * The two kinds of record the hours can be booked on, as PqMobiel draws them.
		 *
		 * @return {Array<{value: string, label: string}>}
		 * @spec openspec/changes/time-entry-mobile-offline/tasks.md#task-2.1
		 */
		kindOptions() {
			return [
				{ value: 'client', label: t('pipelinq', 'Client') },
				{ value: 'lead', label: t('pipelinq', 'Lead') },
			]
		},
	},

	/**
	 * While the timer is open, the page's home screen manifest is the timer's
	 * own, so adding the page to a phone's home screen opens the timer (REQ-003).
	 *
	 * @return {void}
	 * @spec openspec/changes/time-entry-mobile-offline/tasks.md#task-2.3
	 */
	mounted() {
		this.restoreManifest = pointManifestAtTimer(generateFilePath('pipelinq', 'img', 'manifest.webmanifest'))
	},

	/**
	 * Put the app's own manifest back when the timer closes.
	 *
	 * @return {void}
	 * @spec openspec/changes/time-entry-mobile-offline/tasks.md#task-2.3
	 */
	beforeUnmount() {
		if (this.restoreManifest) {
			this.restoreManifest()
		}
	},

	methods: {
		t,

		/**
		 * Book on clients or on leads; the picked record is cleared, it belongs to the other list.
		 *
		 * @param {string} kind `client` or `lead`.
		 * @return {void}
		 * @spec openspec/changes/time-entry-mobile-offline/tasks.md#task-2.1
		 */
		setKind(kind) {
			if (kind !== 'client' && kind !== 'lead') {
				return
			}
			if (kind !== this.kind) {
				this.objectId = ''
			}
			this.kind = kind
		},

		/**
		 * Say what was booked, and clear the note for the next entry.
		 *
		 * @param {{durationMinutes: number}} capture The capture CnTimeCapture kept.
		 * @return {void}
		 * @spec openspec/changes/time-entry-mobile-offline/tasks.md#task-2.2
		 */
		onCaptured(capture) {
			this.lastBooked = t('pipelinq', '{minutes} min written down.', { minutes: capture.durationMinutes })
			this.note = ''
			this.position = null
		},

		/**
		 * When the timer starts and the location is switched on for this device, read it once.
		 *
		 * @param {string} state The timer's state.
		 * @return {Promise<void>}
		 * @spec openspec/changes/time-entry-mobile-offline/tasks.md#task-2.4
		 */
		async onState(state) {
			if (state !== 'running' || this.position !== null || !isLocationOn()) {
				return
			}
			this.position = await locate()
		},
	},
}
</script>

<style scoped>
.mobile-timer {
	display: flex;
	flex-direction: column;
	gap: 16px;
	padding: 8px 16px 24px;
	max-width: 560px;
	margin: 0 auto;
	box-sizing: border-box;
	width: 100%;
	overflow-x: hidden;
}

.mobile-timer__kind,
.mobile-timer__target,
.mobile-timer__note {
	width: 100%;
	max-width: 100%;
}

/*
 * Start, Pause and Stop are touch targets of at least 48 x 48 px (REQ-003,
 * board PqMobiel). CnTimeCapture declares that floor, but NcButton's own
 * `.button-vue` rule has the same specificity, loads later and wins (live at
 * 375 px: 65 x 34 px), so the page restates it one level deeper.
 */
.mobile-timer__capture :deep(.cn-time-capture__button) {
	min-width: 96px;
	min-height: 48px;
}

.mobile-timer__booked {
	margin: 0;
	text-align: center;
	color: var(--color-text-maxcontrast);
}
</style>
