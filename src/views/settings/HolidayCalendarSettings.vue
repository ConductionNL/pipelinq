<!--
  - SPDX-License-Identifier: EUPL-1.2
  - SPDX-FileCopyrightText: 2026 Conduction B.V.
-->
<template>
	<!-- Board PqAdmin, Algemeen, section Feestdagenkalender: the national
	     calendar, the coming days with their kind, own closing days. -->
	<CnSettingsSection
		class="holiday-calendar"
		:name="t('pipelinq', 'Holiday calendar')"
		:description="
			t('pipelinq', 'Deadlines skip these days, as they skip the weekend.')
		">
		<template #actions>
			<NcButton variant="secondary" :disabled="adding" @click="startAdding">
				{{ t('pipelinq', 'Add closing day') }}
			</NcButton>
		</template>

		<div class="holiday-calendar__national">
			<NcSelect
				:modelValue="calendar"
				class="holiday-calendar__select"
				:inputLabel="t('pipelinq', 'National calendar')"
				:options="calendarOptions"
				:reduce="(option) => option.id"
				label="label"
				:clearable="false"
				:disabled="saving"
				@update:modelValue="chooseCalendar" />
		</div>

		<div v-if="adding" class="holiday-calendar__add">
			<NcDateTimePickerNative
				id="holiday-calendar-add-date"
				:modelValue="addForm.date"
				class="holiday-calendar__add-field"
				type="date"
				:label="t('pipelinq', 'Date')"
				@update:modelValue="addForm.date = $event" />
			<NcTextField
				v-model="addForm.name"
				class="holiday-calendar__add-field"
				:label="t('pipelinq', 'Name')"
				@keyup.enter="saveNew" />
			<AddRowActions
				:saving="saving"
				:canAdd="Boolean(addForm.date) && addForm.name.trim() !== ''"
				@add="saveNew"
				@cancel="adding = false" />
		</div>

		<NcLoadingIcon v-if="loading" :size="24" />
		<p v-else-if="days.length === 0" class="holiday-calendar__empty">
			{{
				t(
					'pipelinq',
					'No holidays or closing days in the coming twelve months.',
				)
			}}
		</p>
		<ul v-else class="holiday-calendar__list">
			<li
				v-for="day in days"
				:key="day.date + day.kind + day.name"
				class="holiday-calendar__day">
				<strong class="holiday-calendar__name">{{ day.name }}</strong>
				<span class="holiday-calendar__date">{{ formatDay(day.date) }}</span>
				<span class="holiday-calendar__kind">{{ kindLabel(day.kind) }}</span>
				<span class="holiday-calendar__actions">
					<NcButton
						v-if="day.kind === 'own'"
						variant="tertiary"
						:disabled="saving"
						@click="remove(day)">
						{{ t('pipelinq', 'Remove') }}
					</NcButton>
				</span>
			</li>
		</ul>

		<NcNoteCard v-if="error" type="error">
			{{ error }}
		</NcNoteCard>
	</CnSettingsSection>
</template>

<script>
import { CnSettingsSection } from '@conduction/nextcloud-vue'
import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import {
	NcButton,
	NcDateTimePickerNative,
	NcLoadingIcon,
	NcNoteCard,
	NcSelect,
	NcTextField,
} from '@nextcloud/vue'
import AddRowActions from '../../components/settings/AddRowActions.vue'
import {
	addOwnDay,
	DEFAULT_CALENDAR_KEY,
	isoDay,
	OVERRIDES_KEY,
	removeOwnDay,
} from '../../services/holidayOverrides.js'
import { useSettingsStore } from '../../store/modules/settings.js'

/**
 * The instance's holiday calendar and own closing days (board PqAdmin,
 * Feestdagenkalender). Reads the coming days from the server; writes the
 * two settings keys.
 *
 * @spec openspec/specs/sla-engine-and-escalation/spec.md#requirement-an-admin-keeps-the-closing-days-on-the-admin-page
 */
export default {
	name: 'HolidayCalendarSettings',
	components: {
		AddRowActions,
		CnSettingsSection,
		NcButton,
		NcDateTimePickerNative,
		NcLoadingIcon,
		NcNoteCard,
		NcSelect,
		NcTextField,
	},

	props: {
		/** The app configuration the page read. */
		config: { type: Object, default: () => ({}) },
	},

	emits: ['saved'],

	data() {
		return {
			calendar: 'nl-feestdagen-rijksoverheid',
			overrides: this.config?.[OVERRIDES_KEY] || '',
			days: [],
			loading: false,
			saving: false,
			adding: false,
			addForm: { date: null, name: '' },
			error: '',
		}
	},

	computed: {
		/** @return {Array<{id: string, label: string}>} The national calendars. */
		calendarOptions() {
			return [
				{
					id: 'nl-feestdagen-rijksoverheid',
					label: t('pipelinq', 'The Netherlands, official holidays'),
				},
				{ id: 'none', label: t('pipelinq', 'None') },
			]
		},
	},

	mounted() {
		this.fetchDays()
	},

	methods: {
		/** Read the calendar and the coming days. */
		async fetchDays() {
			this.loading = true
			try {
				const { data } = await axios.get(
					generateUrl('/apps/pipelinq/api/settings/holidays'),
				)
				this.calendar = data.calendar || 'none'
				this.days = Array.isArray(data.days) ? data.days : []
			} catch {
				this.error = t(
					'pipelinq',
					'The holiday calendar could not be loaded.',
				)
			} finally {
				this.loading = false
			}
		},

		/**
		 * @param {string} date YYYY-MM-DD.
		 * @return {string} The date as the board writes it, e.g. 27 apr. 2027.
		 */
		formatDay(date) {
			const [y, m, d] = date.split('-').map(Number)
			return new Date(y, m - 1, d).toLocaleDateString(undefined, {
				day: 'numeric',
				month: 'short',
				year: 'numeric',
			})
		},

		/**
		 * @param {string} kind national or own.
		 * @return {string}
		 */
		kindLabel(kind) {
			return kind === 'own'
				? t('pipelinq', 'own closing day')
				: t('pipelinq', 'national')
		},

		startAdding() {
			this.error = ''
			this.addForm = { date: null, name: '' }
			this.adding = true
		},

		/**
		 * @param {string} id The chosen calendar.
		 */
		async chooseCalendar(id) {
			if (!id || id === this.calendar) return
			if (await this.store({ [DEFAULT_CALENDAR_KEY]: id })) {
				this.calendar = id
				await this.fetchDays()
			}
		},

		/** Add the closing day in the add row. */
		async saveNew() {
			if (!this.addForm.date || !this.addForm.name.trim()) return
			const value = addOwnDay(this.overrides, {
				date: isoDay(new Date(this.addForm.date)),
				name: this.addForm.name,
			})
			if (await this.store({ [OVERRIDES_KEY]: value })) {
				this.overrides = value
				this.adding = false
				await this.fetchDays()
			}
		},

		/**
		 * Remove an own closing day after confirmation.
		 *
		 * @param {{date: string, name: string}} day The day.
		 */
		async remove(day) {
			if (
				!confirm(
					t('pipelinq', 'Remove the closing day "{name}"?', {
						name: day.name,
					}),
				)
			)
				return
			const value = removeOwnDay(this.overrides, day)
			if (await this.store({ [OVERRIDES_KEY]: value })) {
				this.overrides = value
				await this.fetchDays()
			}
		},

		/**
		 * Save settings keys.
		 *
		 * @param {object} data Key -> value.
		 * @return {Promise<boolean>} Whether it was saved.
		 */
		async store(data) {
			this.saving = true
			this.error = ''
			try {
				const settingsStore = useSettingsStore()
				const config = await settingsStore.saveSettings(data)
				if (!config) {
					throw new Error(settingsStore.error || '')
				}
				this.$emit('saved', data)
				return true
			} catch {
				this.error = t(
					'pipelinq',
					'The holiday calendar could not be saved.',
				)
				return false
			} finally {
				this.saving = false
			}
		},
	},
}
</script>

<style scoped>
.holiday-calendar__national {
	max-width: 360px;
}

.holiday-calendar__add {
	display: flex;
	flex-wrap: wrap;
	align-items: flex-end;
	gap: 8px 12px;
	margin-top: 12px;
}

.holiday-calendar__add-field {
	flex: 1 1 180px;
	min-width: 0;
}

.holiday-calendar__list {
	list-style: none;
	margin: 12px 0 0;
	padding: 0;
}

.holiday-calendar__day {
	display: grid;
	grid-template-columns: minmax(0, 2fr) minmax(0, 1fr) minmax(0, 1fr) auto;
	align-items: center;
	gap: 12px;
	padding: 8px 0;
	border-bottom: 1px solid var(--color-border);
}

.holiday-calendar__date,
.holiday-calendar__kind,
.holiday-calendar__empty {
	color: var(--color-text-maxcontrast);
}

.holiday-calendar__actions {
	min-width: 0;
	text-align: end;
}
</style>
