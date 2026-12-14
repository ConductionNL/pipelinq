<!--
  - SPDX-License-Identifier: EUPL-1.2
  - SPDX-FileCopyrightText: 2026 Conduction B.V.
  -
  - Forecast configuration admin section.
  -
  - Reads and persists the forecast feature configuration (commit threshold,
  - generation schedule, accuracy bands, at-risk thresholds, reporting currency
  - and the manager/team groups) via the admin-only /api/settings/forecast
  - endpoint. All forecast math stays server-authoritative (ADR-005); this panel
  - only edits configuration values.
-->
<template>
	<NcSettingsSection
		:name="t('pipelinq', 'Forecast configuration')"
		:description="
			t(
				'pipelinq',
				'Configure the sales forecast: commit threshold, weekly snapshot schedule, accuracy bands, at-risk warnings and the reporting currency.',
			)
		">
		<NcLoadingIcon v-if="loading" :size="24" />

		<div v-else class="forecast-settings">
			<div class="forecast-row">
				<div class="forecast-field">
					<label for="forecast-commit-threshold">{{
						t('pipelinq', 'Commit threshold (in reporting currency)')
					}}</label>
					<input
						id="forecast-commit-threshold"
						v-model.number="form.commit_threshold"
						type="number"
						min="0" />
				</div>
				<div class="forecast-field">
					<label for="forecast-pipeline-target">{{
						t('pipelinq', 'Open pipeline target (in reporting currency)')
					}}</label>
					<input
						id="forecast-pipeline-target"
						v-model.number="form.pipeline_target"
						type="number"
						min="0"
						aria-describedby="forecast-pipeline-target-hint" />
					<p
						id="forecast-pipeline-target-hint"
						class="forecast-field__hint">
						{{
							t(
								'pipelinq',
								'The dashboard compares your open pipeline with this amount. Leave 0 for no target.',
							)
						}}
					</p>
				</div>
				<div class="forecast-field">
					<label for="forecast-currency">{{
						t('pipelinq', 'Reporting currency')
					}}</label>
					<input
						id="forecast-currency"
						v-model="form.reporting_currency"
						type="text"
						maxlength="3" />
				</div>
			</div>

			<div class="forecast-row">
				<div class="forecast-field">
					<label for="forecast-timezone">{{
						t('pipelinq', 'Forecast generation timezone')
					}}</label>
					<input
						id="forecast-timezone"
						v-model="form.generation_timezone"
						type="text" />
				</div>
				<div class="forecast-field">
					<label for="forecast-day">{{
						t('pipelinq', 'Generation day (1 = Monday)')
					}}</label>
					<input
						id="forecast-day"
						v-model.number="form.generation_day"
						type="number"
						min="1"
						max="7" />
				</div>
				<div class="forecast-field">
					<label for="forecast-hour">{{
						t('pipelinq', 'Generation hour (0-23)')
					}}</label>
					<input
						id="forecast-hour"
						v-model.number="form.generation_hour"
						type="number"
						min="0"
						max="23" />
				</div>
			</div>

			<div class="forecast-row">
				<div class="forecast-field">
					<label for="forecast-green">{{
						t('pipelinq', 'Accuracy green threshold (0-1)')
					}}</label>
					<input
						id="forecast-green"
						v-model="form.accuracy_green"
						type="number"
						min="0"
						max="1"
						step="0.01" />
				</div>
				<div class="forecast-field">
					<label for="forecast-amber">{{
						t('pipelinq', 'Accuracy amber threshold (0-1)')
					}}</label>
					<input
						id="forecast-amber"
						v-model="form.accuracy_amber"
						type="number"
						min="0"
						max="1"
						step="0.01" />
				</div>
			</div>

			<div class="forecast-row">
				<div class="forecast-field">
					<label for="forecast-at-risk-percent">{{
						t('pipelinq', 'At-risk attainment threshold (%)')
					}}</label>
					<input
						id="forecast-at-risk-percent"
						v-model.number="form.at_risk_percent"
						type="number"
						min="0"
						max="100" />
				</div>
				<div class="forecast-field">
					<label for="forecast-at-risk-days">{{
						t('pipelinq', 'At-risk days remaining')
					}}</label>
					<input
						id="forecast-at-risk-days"
						v-model.number="form.at_risk_days"
						type="number"
						min="0" />
				</div>
			</div>

			<div class="forecast-row">
				<div class="forecast-field">
					<label for="forecast-manager-group">{{
						t('pipelinq', 'Forecast manager group')
					}}</label>
					<input
						id="forecast-manager-group"
						v-model="form.manager_group"
						type="text" />
				</div>
				<div class="forecast-field">
					<label for="forecast-team-groups">{{
						t('pipelinq', 'Forecast team groups (comma-separated)')
					}}</label>
					<input
						id="forecast-team-groups"
						v-model="form.team_groups"
						type="text" />
				</div>
			</div>

			<fieldset class="forecast-rates" data-testid="forecast-exchange-rates">
				<legend>{{ t('pipelinq', 'Exchange rates') }}</legend>
				<p class="forecast-rates__hint">
					{{
						t(
							'pipelinq',
							'How much one unit of each currency is worth in the reporting currency. A deal in a currency without a rate counts at its face value.',
						)
					}}
				</p>
				<p class="forecast-rates__hint">
					{{
						t(
							'pipelinq',
							'When Shillinq holds a rate for a currency, that rate is used and the rate typed here is the fallback.',
						)
					}}
				</p>
				<div
					v-for="(row, index) in rateRows"
					:key="index"
					class="forecast-rates__row">
					<div class="forecast-field">
						<label :for="`forecast-rate-currency-${index}`">{{
							t('pipelinq', 'Currency')
						}}</label>
						<input
							:id="`forecast-rate-currency-${index}`"
							v-model="row.currency"
							type="text"
							maxlength="3" />
					</div>
					<div class="forecast-field">
						<label :for="`forecast-rate-value-${index}`">{{
							t('pipelinq', 'Rate')
						}}</label>
						<input
							:id="`forecast-rate-value-${index}`"
							v-model="row.rate"
							type="number"
							min="0"
							step="any" />
					</div>
					<NcButton
						:aria-label="t('pipelinq', 'Remove this rate')"
						@click="rateRows.splice(index, 1)">
						{{ t('pipelinq', 'Remove') }}
					</NcButton>
					<p
						v-if="sourceLine(row.currency)"
						class="forecast-rates__source"
						data-testid="forecast-rate-source">
						{{ sourceLine(row.currency) }}
					</p>
				</div>
				<NcButton @click="rateRows.push({ currency: '', rate: '' })">
					{{ t('pipelinq', 'Add a rate') }}
				</NcButton>
				<div class="forecast-field forecast-rates__age">
					<label for="forecast-max-rate-age">{{
						t('pipelinq', 'Mark a rate as out of date after (days)')
					}}</label>
					<input
						id="forecast-max-rate-age"
						v-model.number="form.max_rate_age_days"
						type="number"
						min="1" />
				</div>
			</fieldset>

			<fieldset class="forecast-rates" data-testid="forecast-rate-overrides">
				<legend>{{ t('pipelinq', 'Fixed rates') }}</legend>
				<p class="forecast-rates__hint">
					{{
						t(
							'pipelinq',
							'A fixed rate wins over Shillinq and over the rates above. Use it for a contract rate, and say why.',
						)
					}}
				</p>
				<div
					v-for="(row, index) in overrideRows"
					:key="index"
					class="forecast-rates__row">
					<div class="forecast-field">
						<label :for="`forecast-override-currency-${index}`">{{
							t('pipelinq', 'Currency')
						}}</label>
						<input
							:id="`forecast-override-currency-${index}`"
							v-model="row.currency"
							type="text"
							maxlength="3" />
					</div>
					<div class="forecast-field">
						<label :for="`forecast-override-rate-${index}`">{{
							t('pipelinq', 'Rate')
						}}</label>
						<input
							:id="`forecast-override-rate-${index}`"
							v-model="row.rate"
							type="number"
							min="0"
							step="any" />
					</div>
					<div class="forecast-field">
						<label :for="`forecast-override-reason-${index}`">{{
							t('pipelinq', 'Reason')
						}}</label>
						<input
							:id="`forecast-override-reason-${index}`"
							v-model="row.reason"
							type="text" />
					</div>
					<NcButton
						:aria-label="t('pipelinq', 'Remove this fixed rate')"
						@click="overrideRows.splice(index, 1)">
						{{ t('pipelinq', 'Remove') }}
					</NcButton>
				</div>
				<NcButton
					@click="
						overrideRows.push({ currency: '', rate: '', reason: '' })
					">
					{{ t('pipelinq', 'Add a fixed rate') }}
				</NcButton>
			</fieldset>

			<NcNoteCard v-if="message" :type="messageType">
				{{ message }}
			</NcNoteCard>

			<div class="forecast-actions">
				<NcButton variant="primary" :disabled="saving" @click="save">
					<template #icon>
						<NcLoadingIcon v-if="saving" :size="20" />
					</template>
					{{ saving ? t('pipelinq', 'Saving…') : t('pipelinq', 'Save') }}
				</NcButton>
			</div>
		</div>
	</NcSettingsSection>
</template>

<script>
import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import {
	NcButton,
	NcLoadingIcon,
	NcNoteCard,
	NcSettingsSection,
} from '@nextcloud/vue'
import {
	overridesFromRows,
	rateLine,
	ratesFromRows,
	rateSourceLabel,
	rowsFromOverrides,
	rowsFromRates,
} from '../../services/leadCurrency.js'

/**
 * Why the rate rows do not make a rate table, or '' when they do. A fixed
 * rate without a reason is named first.
 *
 * @param {string} ratesError The exchange rate rows' problem, or ''.
 * @param {string} fixedError The fixed rate rows' problem, or ''.
 * @return {string} The message.
 * @spec openspec/specs/forecast-roll-up-and-categories/spec.md#REQ-FRC-004-05
 */
function rateRowsError(ratesError, fixedError) {
	if (fixedError === 'reason') {
		return t('pipelinq', 'Give a reason for every fixed rate.')
	}
	const failed = ratesError || fixedError
	return failed ? rateValueError(failed) : ''
}

/**
 * @param {string} failed The problem: `code`, or a rate that is not above zero.
 * @return {string} The message.
 * @spec openspec/specs/forecast-roll-up-and-categories/spec.md#REQ-FRC-004-05
 */
function rateValueError(failed) {
	return failed === 'code'
		? t('pipelinq', 'Use a three-letter currency code for every rate.')
		: t('pipelinq', 'Every rate must be a number above zero.')
}

export default {
	name: 'ForecastSettings',
	components: {
		NcButton,
		NcLoadingIcon,
		NcNoteCard,
		NcSettingsSection,
	},

	data() {
		return {
			loading: true,
			saving: false,
			message: '',
			messageType: 'success',
			// The rate table as editable rows (pipelinq#2040); it used to be
			// settable only with occ.
			rateRows: [],
			overrideRows: [],
			form: {
				commit_threshold: 50000,
				pipeline_target: 0,
				generation_timezone: 'UTC',
				generation_day: 1,
				generation_hour: 6,
				accuracy_green: '0.9',
				accuracy_amber: '0.75',
				at_risk_percent: 90,
				at_risk_days: 30,
				reporting_currency: 'EUR',
				exchange_rates: {},
				rate_overrides: {},
				rate_sources: {},
				max_rate_age_days: 7,
				manager_group: '',
				team_groups: '',
			},
		}
	},

	mounted() {
		this.load()
	},

	methods: {
		/**
		 * Which rate a currency converts at now: source, rate and date.
		 *
		 * @param {string} currency The currency of a rate row.
		 * @return {string} The line, or '' when the server has not resolved it.
		 * @spec openspec/changes/pipeline-live-exchange-rates/specs/deal-exchange-rates/spec.md#requirement-an-administrator-can-override-a-rate-on-purpose-req-dxr-003
		 */
		sourceLine(currency) {
			const resolved =
				this.form.rate_sources?.[
					String(currency || '')
						.trim()
						.toUpperCase()
				]
			if (!resolved) {
				return ''
			}
			const parts = [rateSourceLabel(resolved), rateLine(resolved)].filter(
				Boolean,
			)
			if (resolved.stale) {
				parts.push(t('pipelinq', 'out of date'))
			}
			return t('pipelinq', 'Used now: {rate}', { rate: parts.join(', ') })
		},

		/**
		 * Load the current forecast configuration.
		 *
		 * @spec exclude no requirement governs the forecast admin form. pipeline-insights
		 *   defers its config scenario to admin-settings, and admin-settings
		 *   never delivered one. Real spec gap, not plumbing
		 */
		async load() {
			this.loading = true
			try {
				const response = await axios.get(
					generateUrl('/apps/pipelinq/api/settings/forecast'),
				)
				this.form = { ...this.form, ...response.data }
				this.rateRows = rowsFromRates(this.form.exchange_rates)
				this.overrideRows = rowsFromOverrides(this.form.rate_overrides)
			} catch {
				this.message = t(
					'pipelinq',
					'Could not load the forecast configuration.',
				)
				this.messageType = 'error'
			} finally {
				this.loading = false
			}
		},

		/**
		 * Persist the forecast configuration.
		 *
		 * @spec exclude see load(): the forecast config surface has no owning requirement
		 *   in either pipeline-insights or admin-settings
		 */
		async save() {
			const { rates, error } = ratesFromRows(this.rateRows)
			const fixed = overridesFromRows(this.overrideRows)
			const invalid = rateRowsError(error, fixed.error)
			if (invalid) {
				this.showMessage(invalid, 'error')
				return
			}
			this.saving = true
			this.message = ''
			try {
				await this.putSettings(rates, fixed.overrides)
				this.showMessage(
					t('pipelinq', 'Forecast configuration saved.'),
					'success',
				)
			} catch {
				this.showMessage(
					t('pipelinq', 'Could not save the forecast configuration.'),
					'error',
				)
			} finally {
				this.saving = false
			}
		},

		/**
		 * Store the form, without the rate sources it only shows, with the
		 * exchange and fixed rates.
		 *
		 * @param {object} rates The exchange rates per currency.
		 * @param {object} overrides The fixed rates per currency.
		 * @return {Promise} The request.
		 * @spec openspec/specs/forecast-roll-up-and-categories/spec.md#REQ-FRC-004-05
		 */
		putSettings(rates, overrides) {
			const { rate_sources: _sources, ...form } = this.form
			return axios.put(generateUrl('/apps/pipelinq/api/settings/forecast'), {
				...form,
				exchange_rates: rates,
				rate_overrides: overrides,
			})
		},

		/**
		 * @param {string} message The message to show.
		 * @param {string} type Its kind: `success` or `error`.
		 */
		showMessage(message, type) {
			this.message = message
			this.messageType = type
		},
	},
}
</script>

<style scoped>
.forecast-settings {
	display: flex;
	flex-direction: column;
	gap: 12px;
	max-width: 720px;
}

.forecast-row {
	display: flex;
	flex-wrap: wrap;
	gap: 16px;
}

.forecast-field {
	display: flex;
	flex-direction: column;
	gap: 2px;
	flex: 1 1 200px;
}

.forecast-field label {
	font-weight: 600;
	font-size: 13px;
}

.forecast-field input {
	padding: 6px 8px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius);
}

.forecast-field__hint {
	margin: 0;
	color: var(--color-text-maxcontrast);
	font-size: 12px;
}

.forecast-rates {
	display: flex;
	flex-direction: column;
	gap: 8px;
	padding: 8px 12px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius);
}

.forecast-rates__hint {
	color: var(--color-text-maxcontrast);
}

.forecast-rates__row {
	display: flex;
	flex-wrap: wrap;
	gap: 16px;
	align-items: flex-end;
}

.forecast-rates__source {
	flex-basis: 100%;
	margin: 0;
	color: var(--color-text-maxcontrast);
	font-size: 12px;
}

.forecast-rates__age {
	max-width: 320px;
}

.forecast-actions {
	display: flex;
	justify-content: flex-end;
	margin-top: 8px;
}
</style>
