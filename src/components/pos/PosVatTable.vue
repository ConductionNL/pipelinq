<!--
  - SPDX-License-Identifier: EUPL-1.2
  - SPDX-FileCopyrightText: 2026 Conduction B.V.
  -
  - PosVatTable is the per-rate VAT table of the POS transaction totals: rate,
  - base and VAT per row, optionally with the rate's description (the invoice
  - split), a visually hidden caption and an empty-row text.
  -->
<template>
	<table class="pos-tx-totals__table">
		<caption v-if="caption" class="hidden-visually">
			{{
				caption
			}}
		</caption>
		<thead>
			<tr>
				<th scope="col">{{ t('pipelinq', 'Rate') }}</th>
				<th scope="col" class="num">{{ t('pipelinq', 'Base') }}</th>
				<th scope="col" class="num">{{ t('pipelinq', 'VAT') }}</th>
				<th v-if="withDescription" scope="col">
					{{ t('pipelinq', 'Description') }}
				</th>
			</tr>
		</thead>
		<tbody>
			<tr v-for="row in rows" :key="`${keyPrefix}-${row.rate}`">
				<td>{{ row.rate }}%</td>
				<td class="num">{{ formatEur(row.base) }}</td>
				<td class="num">{{ formatEur(row.tax) }}</td>
				<td v-if="withDescription">{{ rateLabel(row.rate) }}</td>
			</tr>
			<tr v-if="emptyText && rows.length === 0">
				<td :colspan="withDescription ? 4 : 3" class="pos-vat-table__empty">
					{{ emptyText }}
				</td>
			</tr>
		</tbody>
	</table>
</template>

<script>
import { formatEur, rateLabel } from '../../services/posTotals.js'

export default {
	name: 'PosVatTable',

	props: {
		/** The rows as `{ rate, base, tax }`. */
		rows: { type: Array, default: () => [] },
		/** A visually hidden caption naming the table; none when empty. */
		caption: { type: String, default: '' },
		/** Whether a Description column shows each rate's label. */
		withDescription: { type: Boolean, default: false },
		/** The text of the row shown when there are no rows; no row when empty. */
		emptyText: { type: String, default: '' },
		/** Prefix of the row keys, so two tables of one page keep distinct keys. */
		keyPrefix: { type: String, default: 'vat' },
	},

	methods: {
		formatEur,
		rateLabel,
	},
}
</script>

<style scoped>
.pos-tx-totals__table {
	width: 100%;
	border-collapse: collapse;
	font-variant-numeric: tabular-nums;
}

.pos-tx-totals__table th {
	padding: 4px 6px;
	border-bottom: 1px solid var(--color-border);
	font-size: 12px;
	font-weight: 600;
	color: var(--color-text-maxcontrast);
	text-align: start;
}

.pos-tx-totals__table td {
	padding: 6px;
	border-bottom: 1px solid var(--color-border);
}

.pos-tx-totals__table tr:last-child td {
	border-bottom: none;
}

.pos-tx-totals__table .num {
	text-align: end;
}

.pos-vat-table__empty {
	text-align: center;
	color: var(--color-text-maxcontrast);
	font-style: italic;
}
</style>
