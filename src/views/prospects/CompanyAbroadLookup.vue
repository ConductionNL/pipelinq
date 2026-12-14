<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- SPDX-FileCopyrightText: 2026 Conduction B.V. -->
<!--
  CompanyAbroadLookup: "Bedrijf in het buitenland opzoeken" under the
  prospect list (board PqProspects). The handler types a name, picks the
  country, and the country's company register answers through OpenCorporates;
  Create organisation makes the company an organisation in Relations with its
  name, address, registration number and country.

  @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-7.1
-->
<template>
	<section
		class="company-abroad"
		:aria-labelledby="headingId"
		data-testid="company-abroad">
		<h2 :id="headingId" class="company-abroad__title">
			{{ t('pipelinq', 'Look up a company abroad') }}
		</h2>
		<form class="company-abroad__form" @submit.prevent="search">
			<NcTextField
				v-model="name"
				class="company-abroad__name"
				:label="t('pipelinq', 'Name')"
				data-testid="company-abroad-name" />
			<NcSelect
				v-model="country"
				class="company-abroad__country"
				:inputLabel="t('pipelinq', 'Country')"
				:options="countries"
				:reduce="(option) => option.id"
				label="label"
				:clearable="false"
				data-testid="company-abroad-country" />
			<NcButton
				type="submit"
				variant="primary"
				:disabled="busy || name.trim() === '' || !country"
				data-testid="company-abroad-search">
				{{ t('pipelinq', 'Search') }}
			</NcButton>
		</form>
		<p v-if="error" class="company-abroad__error" role="alert">
			{{ error }}
		</p>
		<p
			v-else-if="searched && !busy && results.length === 0"
			class="company-abroad__muted"
			data-testid="company-abroad-none">
			{{ t('pipelinq', 'No company found in this register.') }}
		</p>
		<table
			v-if="results.length > 0"
			class="company-abroad__table"
			data-testid="company-abroad-results">
			<thead>
				<tr>
					<th scope="col">
						{{ t('pipelinq', 'Company') }}
					</th>
					<th scope="col">
						{{ t('pipelinq', 'Register') }}
					</th>
					<th scope="col">
						{{ t('pipelinq', 'Status') }}
					</th>
					<th scope="col">
						<span class="hidden-visually">{{
							t('pipelinq', 'Actions')
						}}</span>
					</th>
				</tr>
			</thead>
			<tbody>
				<tr
					v-for="company in results"
					:key="company.country + company.registrationNumber"
					:data-number="company.registrationNumber">
					<td>{{ company.name }}</td>
					<td>{{ registerLine(company) }}</td>
					<td>
						{{
							company.active
								? t('pipelinq', 'active')
								: t('pipelinq', 'inactive')
						}}
					</td>
					<td class="company-abroad__action">
						<NcButton
							:disabled="creating !== null"
							:data-testid="`company-abroad-create-${company.registrationNumber}`"
							@click="create(company)">
							{{ t('pipelinq', 'Create organisation') }}
						</NcButton>
					</td>
				</tr>
			</tbody>
		</table>
		<p class="company-abroad__muted">
			{{
				t(
					'pipelinq',
					'Source: OpenCorporates. Creating fills in the name, address, registration number and country of a new organisation.',
				)
			}}
		</p>
	</section>
</template>

<script>
import { showError, showSuccess } from '@nextcloud/dialogs'
import { translate as t } from '@nextcloud/l10n'
import { NcButton, NcSelect, NcTextField } from '@nextcloud/vue'
import {
	clientFromCompanyAbroad,
	countryOptions,
	registerLine,
	searchCompanyAbroad,
} from '../../services/companyAbroad.js'
import { createWithContact } from '../../services/contactSyncApi.js'

export default {
	name: 'CompanyAbroadLookup',
	components: { NcButton, NcSelect, NcTextField },

	emits: ['created'],

	data() {
		return {
			name: '',
			country: 'DE',
			countries: countryOptions(),
			results: [],
			busy: false,
			searched: false,
			error: '',
			creating: null,
			headingId: `company-abroad-${Math.random().toString(36).slice(2, 8)}`,
		}
	},

	methods: {
		t,
		registerLine,

		/**
		 * Search the chosen country's register for the typed name.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-7.1
		 */
		async search() {
			if (this.name.trim() === '' || !this.country) {
				return
			}
			this.busy = true
			this.error = ''
			try {
				this.results = await searchCompanyAbroad(
					this.name.trim(),
					this.country,
				)
			} catch (e) {
				this.results = []
				this.error =
					e?.response?.data?.message
					|| t('pipelinq', 'The company register could not be searched.')
			} finally {
				this.busy = false
				this.searched = true
			}
		},

		/**
		 * Make the company an organisation in Relations and open it.
		 *
		 * @param {object} company The company to create.
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-7.1
		 */
		async create(company) {
			this.creating = company.registrationNumber
			try {
				const created = await createWithContact(
					'client',
					clientFromCompanyAbroad(company),
				)
				if (!created?.id) {
					showError(t('pipelinq', 'Could not create the organisation'))
					return
				}
				showSuccess(
					t('pipelinq', 'Created {name} as an organisation', {
						name: company.name,
					}),
				)
				this.$emit('created', created)
				if (this.$router) {
					this.$router.push({
						name: 'ClientDetail',
						params: { id: created.id },
					})
				}
			} catch (e) {
				showError(
					e?.response?.data?.error
						|| t('pipelinq', 'Could not create the organisation'),
				)
			} finally {
				this.creating = null
			}
		},
	},
}
</script>

<style scoped>
.company-abroad {
	display: flex;
	flex-direction: column;
	gap: 10px;
	margin: 16px 0;
	padding: 18px 22px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large);
	background: var(--color-main-background);
}

.company-abroad__title {
	margin: 0;
	font-size: 17px;
	font-weight: 700;
}

.company-abroad__form {
	display: flex;
	flex-wrap: wrap;
	align-items: flex-end;
	gap: 8px 12px;
}

.company-abroad__name {
	flex: 1 1 240px;
}

.company-abroad__country {
	flex: 0 1 220px;
	min-width: 180px;
}

.company-abroad__table {
	width: 100%;
	border-collapse: collapse;
	font-size: 14px;
}

.company-abroad__table th,
.company-abroad__table td {
	padding: 10px 8px;
	text-align: start;
	border-bottom: 1px solid var(--color-border);
}

.company-abroad__action {
	text-align: end;
}

.company-abroad__muted {
	margin: 0;
	color: var(--color-text-maxcontrast);
	font-size: 14px;
}

.company-abroad__error {
	margin: 0;
	color: var(--color-error-text);
}
</style>
