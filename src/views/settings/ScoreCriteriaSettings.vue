<!--
  - SPDX-License-Identifier: EUPL-1.2
  - SPDX-FileCopyrightText: 2026 Conduction B.V.
-->
<template>
	<!-- Board PqAdmin, Algemeen, Leadbeheer > Scorecriteria: a switch and
	     the points per criterion, the value threshold, the score from which
	     a lead is qualified, and one save button. -->
	<CnSettingsSection
		class="score-criteria"
		:name="t('pipelinq', 'Score criteria')"
		:description="
			t(
				'pipelinq',
				'Switch a criterion on or off and change its points. OpenRegister calculates the score on every save; the lead shows the score with the reasons.',
			)
		">
		<p class="score-criteria__count" data-testid="score-criteria-count">
			{{
				t('pipelinq', '{on} of {all} on', {
					on: enabledCount,
					all: form.criteria.length,
				})
			}}
		</p>
		<table class="score-criteria__table">
			<thead>
				<tr>
					<th scope="col">
						{{ t('pipelinq', 'On') }}
					</th>
					<th scope="col">
						{{ t('pipelinq', 'Criterion') }}
					</th>
					<th scope="col">
						{{ t('pipelinq', 'Points') }}
					</th>
				</tr>
			</thead>
			<tbody>
				<tr v-for="criterion in form.criteria" :key="criterion.id">
					<td>
						<NcCheckboxRadioSwitch
							:modelValue="criterion.enabled"
							type="switch"
							:data-testid="`score-criteria-on-${criterion.id}`"
							:aria-label="
								t('pipelinq', 'Count {criterion}', {
									criterion: labelOf(criterion.id),
								})
							"
							@update:modelValue="criterion.enabled = $event" />
					</td>
					<td>{{ labelOf(criterion.id) }}</td>
					<td>
						<NcTextField
							v-model="criterion.points"
							class="score-criteria__points"
							type="number"
							min="0"
							max="100"
							:data-testid="`score-criteria-points-${criterion.id}`"
							:aria-label="
								t('pipelinq', 'Points for {criterion}', {
									criterion: labelOf(criterion.id),
								})
							"
							:labelOutside="true"
							:error="!isPoints(criterion.points)" />
					</td>
				</tr>
			</tbody>
		</table>

		<div class="score-criteria__grid">
			<NcTextField
				v-model="form.valueThreshold"
				type="number"
				min="0"
				data-testid="score-criteria-threshold"
				:label="t('pipelinq', 'Value threshold (euro)')"
				:error="!!problems.valueThreshold" />
			<NcTextField
				v-model="form.qualifiedFrom"
				type="number"
				min="0"
				max="100"
				data-testid="score-criteria-qualified"
				:label="t('pipelinq', 'Qualified from (points)')"
				:error="!!problems.qualifiedFrom" />
		</div>

		<NcNoteCard v-if="problem" type="warning">
			{{ problemText(problem) }}
		</NcNoteCard>
		<NcNoteCard v-if="error || saved" :type="error ? 'error' : 'success'">
			{{ error || savedText }}
		</NcNoteCard>

		<div class="score-criteria__actions">
			<NcButton
				variant="primary"
				data-testid="score-criteria-save"
				:disabled="saving || problem !== ''"
				@click="save">
				{{ t('pipelinq', 'Save score criteria') }}
			</NcButton>
		</div>
	</CnSettingsSection>
</template>

<script>
import { CnSettingsSection } from '@conduction/nextcloud-vue'
import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import {
	NcButton,
	NcCheckboxRadioSwitch,
	NcNoteCard,
	NcTextField,
} from '@nextcloud/vue'
import {
	criteriaSetFrom,
	criteriaSetProblems,
	criteriaSetToSave,
	CRITERION_DEFINITIONS,
} from '../../services/leadScore.js'

/**
 * The lead score criteria an admin sets (board PqAdmin, Leadbeheer >
 * Scorecriteria). Saving rewrites the score calculation and queues the
 * recalculation of the open leads.
 *
 * @spec openspec/specs/lead-management/spec.md#requirement-an-admin-sets-the-lead-score-criteria-req-lscore-004
 */
export default {
	name: 'ScoreCriteriaSettings',
	components: {
		CnSettingsSection,
		NcButton,
		NcCheckboxRadioSwitch,
		NcNoteCard,
		NcTextField,
	},

	props: {
		/** The app configuration the page read. */
		config: { type: Object, default: () => ({}) },
	},

	emits: ['saved'],

	data() {
		const set = criteriaSetFrom(this.config?.lead_score_criteria)
		return {
			form: {
				criteria: set.criteria.map((c) => ({
					...c,
					points: String(c.points),
				})),

				valueThreshold: String(set.valueThreshold),
				qualifiedFrom: String(set.qualifiedFrom),
			},

			saving: false,
			saved: false,
			recalculation: '',
			error: '',
		}
	},

	computed: {
		/**
		 * @return {number} How many criteria are on.
		 */
		enabledCount() {
			return this.form.criteria.filter((c) => c.enabled).length
		},

		/**
		 * The problems per field and the first one to show.
		 *
		 * @return {{valueThreshold: string, qualifiedFrom: string, first: string}}
		 * @spec openspec/specs/lead-management/spec.md#requirement-an-admin-sets-the-lead-score-criteria-req-lscore-004
		 */
		problems() {
			return criteriaSetProblems(this.form)
		},

		/**
		 * @return {string} The first problem, untranslated ('' when none).
		 */
		problem() {
			return this.problems.first
		},

		/**
		 * @return {string} What saving did, in the reader's language.
		 */
		savedText() {
			return this.recalculation === 'queued'
				? t(
						'pipelinq',
						'Score criteria saved. The open leads are being recalculated.',
					)
				: t(
						'pipelinq',
						'Score criteria saved. A lead gets its new score when it is saved.',
					)
		},
	},

	methods: {
		/**
		 * A criterion's label in the reader's language.
		 *
		 * @param {string} id The criterion.
		 * @return {string}
		 */
		labelOf(id) {
			const definition = CRITERION_DEFINITIONS.find((d) => d.id === id)
			return definition ? t('pipelinq', definition.label) : id
		},

		/**
		 * @param {string} value The typed points.
		 * @return {boolean} Whether they are a whole number from 0 to 100.
		 */
		isPoints(value) {
			return /^\d{1,3}$/.test(String(value).trim()) && Number(value) <= 100
		},

		/**
		 * A problem in the reader's language.
		 *
		 * @param {string} problem The problem as the checks name it.
		 * @return {string}
		 */
		problemText(problem) {
			const texts = {
				'Points are a whole number from 0 to 100.': t(
					'pipelinq',
					'Points are a whole number from 0 to 100.',
				),

				'The criteria that are on add more than 100 points together.': t(
					'pipelinq',
					'The criteria that are on add more than 100 points together.',
				),

				'The value threshold is an amount of 0 or more.': t(
					'pipelinq',
					'The value threshold is an amount of 0 or more.',
				),

				'Qualified from is a whole number from 0 to 100.': t(
					'pipelinq',
					'Qualified from is a whole number from 0 to 100.',
				),
			}
			return texts[problem] || problem
		},

		/**
		 * Save the set; the server rewrites the calculation and queues the recalculation.
		 *
		 * @return {Promise<boolean>} Whether it was saved.
		 * @spec openspec/specs/lead-management/spec.md#requirement-an-admin-sets-the-lead-score-criteria-req-lscore-004
		 */
		async save() {
			if (this.problem !== '') {
				return false
			}
			this.saving = true
			this.saved = false
			this.error = ''
			try {
				const { data } = await axios.put(
					generateUrl('/apps/pipelinq/api/settings/lead-score'),
					criteriaSetToSave(this.form),
				)
				this.recalculation = data?.recalculation || ''
				this.saved = true
				this.$emit('saved', {
					lead_score_criteria: JSON.stringify(criteriaSetFrom(data)),
				})
				return true
			} catch (e) {
				const reason = e?.response?.data?.error
				this.error = reason
					? t('pipelinq', reason)
					: t('pipelinq', 'The score criteria could not be saved.')
				return false
			} finally {
				this.saving = false
			}
		},
	},
}
</script>

<style scoped>
.score-criteria__count {
	color: var(--color-text-maxcontrast);
	margin-bottom: 8px;
}

.score-criteria__table {
	width: 100%;
	border-collapse: collapse;
	margin-bottom: 12px;
}

.score-criteria__table th {
	text-align: start;
	font-weight: 600;
	color: var(--color-text-maxcontrast);
	padding: 6px 8px;
	border-bottom: 1px solid var(--color-border);
}

.score-criteria__table td {
	padding: 4px 8px;
	border-bottom: 1px solid var(--color-border);
	vertical-align: middle;
}

.score-criteria__points {
	max-width: 100px;
}

.score-criteria__grid {
	display: grid;
	grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
	gap: 12px 20px;
}

.score-criteria__actions {
	display: flex;
	justify-content: flex-end;
	margin-top: 12px;
}
</style>
