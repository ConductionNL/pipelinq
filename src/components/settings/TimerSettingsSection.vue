<!--
  - SPDX-License-Identifier: EUPL-1.2
  - SPDX-FileCopyrightText: 2026 Conduction B.V.
  -
  - The "Timer" section of pipelinq's user settings dialog: whether the
  - mobile timer adds this device's location to the time you write down
  - (time-entry-mobile-offline 2.4, REQ-004). Per device, like the browser's
  - location permission itself.
  -
  - @spec openspec/changes/archive/2026-11-30-time-entry-mobile-offline/tasks.md#task-2.4
  -->
<template>
	<NcAppSettingsSection id="pipelinq-timer" :name="t('pipelinq', 'Timer')">
		<NcCheckboxRadioSwitch
			:modelValue="on"
			type="switch"
			data-testid="timer-location-switch"
			@update:modelValue="setOn">
			{{
				t(
					'pipelinq',
					'Add my location to the time I write down on this device',
				)
			}}
		</NcCheckboxRadioSwitch>
		<p class="timer-settings__hint">
			{{
				t(
					'pipelinq',
					"Your browser asks once whether Pipelinq may read your location. The coordinates go into the entry's note.",
				)
			}}
		</p>
		<p
			v-if="notKept"
			class="timer-settings__hint"
			role="status"
			data-testid="timer-location-not-kept">
			{{ t('pipelinq', 'This browser does not keep the choice.') }}
		</p>
	</NcAppSettingsSection>
</template>

<script>
import { translate as t } from '@nextcloud/l10n'
import { NcAppSettingsSection, NcCheckboxRadioSwitch } from '@nextcloud/vue'
import { isLocationOn, setLocationOn } from '../../services/timerLocation.js'

export default {
	name: 'TimerSettingsSection',

	components: { NcAppSettingsSection, NcCheckboxRadioSwitch },

	data() {
		return {
			on: isLocationOn(),
			notKept: false,
		}
	},

	methods: {
		t,

		/**
		 * Keep the choice for this device.
		 *
		 * @param {boolean} on Whether to add the location.
		 * @return {void}
		 * @spec openspec/changes/archive/2026-11-30-time-entry-mobile-offline/tasks.md#task-2.4
		 */
		setOn(on) {
			this.notKept = !setLocationOn(on === true)
			this.on = this.notKept ? false : on === true
		},
	},
}
</script>

<style scoped>
.timer-settings__hint {
	color: var(--color-text-maxcontrast);
	margin: 4px 0 0;
}
</style>
