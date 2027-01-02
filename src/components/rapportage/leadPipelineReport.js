// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2027 Conduction B.V.

/**
 * The lead pipeline figures from OpenRegister's report engine: the request
 * for the shipped template `lead-pipeline` as json, and the engine document
 * read back into the shapes the lead analytics widgets draw. Pure functions,
 * so the section only fetches.
 *
 * @spec openspec/specs/commercial-dashboard/spec.md#requirement-the-lead-pipeline-screen-reads-the-engine-template
 */

/** The template pipelinq ships in lib/Settings/register.d/98-lead-pipeline-report.json. */
export const LEAD_PIPELINE_TEMPLATE = 'lead-pipeline'

/** The engine's render route. */
export const REPORT_GENERATE_PATH = '/apps/openregister/api/reports/generate'

/** The aging buckets in the template's order (boundaries 8, 15 and 31 days). */
export const AGING_BUCKETS = ['0-7d', '8-14d', '15-30d', '30d+']

/** The win/loss figures by the widget's name and the template's section key. */
const WIN_LOSS_SECTIONS = {
	wonCount: 'wonCount',
	lostCount: 'lostCount',
	winRate: 'winRate',
	avgWonValue: 'avgWonValue',
	avgLostValue: 'avgLostValue',
	avgDaysToClose: 'daysToClose',
}

/** A period wide enough to hold every lead, for a render without dates. */
export const ALL_TIME = { from: '1970-01-01', to: '2999-12-31' }

/**
 * The body of the render request.
 *
 * @param {object} [options] The period and the optional pipeline: `from` and
 *   `to` as ISO dates (all time when absent) and `pipeline`, which narrows the
 *   stage values.
 * @return {object} The request body.
 */
export function leadPipelineRequest(options = {}) {
	const body = {
		templateId: LEAD_PIPELINE_TEMPLATE,
		format: 'json',
		from: options.from || ALL_TIME.from,
		to: options.to || ALL_TIME.to,
	}
	if (options.pipeline) {
		body.parameters = { pipeline: options.pipeline }
	}
	return body
}

/**
 * The sections of a document, or none.
 *
 * @param {object} document The engine document.
 * @return {Array<object>} The sections.
 */
function sectionsOf(document) {
	return Array.isArray(document?.sections) ? document.sections : []
}

/**
 * The section of the requested period under a key, or null.
 *
 * @param {object} document The engine document.
 * @param {string} key The section's key in the template.
 * @return {object|null} The section.
 */
function section(document, key) {
	return sectionsOf(document).find((s) => s.key === key && !s.comparison) || null
}

/**
 * The rows of a grouped section with several metrics, as objects.
 *
 * @param {object|null} grouped The section.
 * @param {{group: string, names: Array<string>}} shape The name of the group key and the metric names, in the template's order.
 * @return {Array<object>} One object per group.
 */
function tableRows(grouped, shape) {
	const rows = Array.isArray(grouped?.table?.rows) ? grouped.table.rows : []
	return rows.map((row) => {
		const out = { [shape.group]: String(row[0] ?? '') }
		shape.names.forEach((name, i) => {
			out[name] = Number(row[i + 1] ?? 0)
		})
		return out
	})
}

/**
 * The one figure of a metric section, or 0.
 *
 * @param {object|null} metric The section.
 * @return {number} The figure.
 */
function figure(metric) {
	const value = metric?.metric?.value ?? metric?.groups?.[0]?.value ?? 0
	return Number(value)
}

/**
 * The aging buckets in the old labels: a count each and no value, because the
 * engine's histogram sums no metric per bucket.
 *
 * @param {object} document The engine document.
 * @return {Array<object>} One object per bucket.
 */
function agingBuckets(document) {
	const groups = section(document, 'agingBuckets')?.groups || []
	return AGING_BUCKETS.map((bucket, i) => ({
		bucket,
		count: Number(groups[i]?.value ?? 0),
		totalValue: 0,
	}))
}

/**
 * The win/loss figures, one metric section each.
 *
 * @param {object} document The engine document.
 * @return {object} The figures the win/loss widget draws.
 */
function winLoss(document) {
	const out = {}
	for (const [name, key] of Object.entries(WIN_LOSS_SECTIONS)) {
		out[name] = figure(section(document, key))
	}
	return out
}

/**
 * The engine document in the shapes the lead analytics widgets draw.
 *
 * @param {object} document The engine's json document.
 * @return {object} `stageValues`, `sourcePerformance`, `agingBuckets` and `winLoss`.
 */
export function toLeadAnalytics(document) {
	return {
		stageValues: tableRows(section(document, 'stageValues'), { group: 'stage', names: ['count', 'totalValue', 'weightedValue'] }),
		sourcePerformance: tableRows(section(document, 'sourcePerformance'), { group: 'source', names: ['total', 'won', 'conversionRate', 'avgWonValue'] }),
		agingBuckets: agingBuckets(document),
		winLoss: winLoss(document),
	}
}
