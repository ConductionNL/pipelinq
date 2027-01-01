// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2027 Conduction B.V.

/**
 * The lead pipeline figures from OpenRegister's report engine: the request
 * for the shipped template `lead-pipeline` as json, and the engine document
 * read back into the shapes the lead analytics widgets draw. Pure functions,
 * so the section only fetches.
 *
 * @spec openspec/changes/lead-pipeline-report-engine/specs/commercial-dashboard/spec.md
 */

/** The template pipelinq ships in lib/Settings/register.d/98-lead-pipeline-report.json. */
export const LEAD_PIPELINE_TEMPLATE = 'lead-pipeline'

/** The engine's render route. */
export const REPORT_GENERATE_PATH = '/apps/openregister/api/reports/generate'

/** The aging buckets in the template's order (boundaries 8, 15 and 31 days). */
export const AGING_BUCKETS = ['0-7d', '8-14d', '15-30d', '30d+']

/** A period wide enough to hold every lead, for a render without dates. */
export const ALL_TIME = { from: '1970-01-01', to: '2999-12-31' }

/**
 * The body of the render request.
 *
 * @param {object} options The period and the optional pipeline.
 * @param {string|null} [options.from] The first day, ISO date; all time when absent.
 * @param {string|null} [options.to] The last day, ISO date; all time when absent.
 * @param {string|null} [options.pipeline] The pipeline that narrows the stage values.
 * @return {object} The request body.
 */
export function leadPipelineRequest({ from = null, to = null, pipeline = null } = {}) {
	const body = {
		templateId: LEAD_PIPELINE_TEMPLATE,
		format: 'json',
		from: from || ALL_TIME.from,
		to: to || ALL_TIME.to,
	}
	if (pipeline) {
		body.parameters = { pipeline }
	}
	return body
}

/**
 * The section of the requested period under a key, or null.
 *
 * @param {object} document The engine document.
 * @param {string} key The section's key in the template.
 * @return {object|null} The section.
 */
function section(document, key) {
	const sections = (document && Array.isArray(document.sections)) ? document.sections : []
	return sections.find((s) => s.key === key && !s.comparison) || null
}

/**
 * The rows of a grouped section with several metrics, as objects.
 *
 * @param {object|null} grouped The section.
 * @param {string} groupName The name the group key gets.
 * @param {Array<string>} names The metric names, in the template's order.
 * @return {Array<object>} One object per group.
 */
function tableRows(grouped, groupName, names) {
	const rows = (grouped && grouped.table && Array.isArray(grouped.table.rows)) ? grouped.table.rows : []
	return rows.map((row) => {
		const out = { [groupName]: String(row[0] ?? '') }
		names.forEach((name, i) => {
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
	if (!metric) {
		return 0
	}
	if (metric.metric && metric.metric.value !== undefined && metric.metric.value !== null) {
		return Number(metric.metric.value)
	}
	const first = Array.isArray(metric.groups) ? metric.groups[0] : null
	return first ? Number(first.value ?? 0) : 0
}

/**
 * The engine document in the shapes the lead analytics widgets draw.
 *
 * The aging buckets count leads; the engine's histogram carries no value per
 * bucket, so `totalValue` is 0 there.
 *
 * @param {object} document The engine's json document.
 * @return {object} `stageValues`, `sourcePerformance`, `agingBuckets` and `winLoss`.
 */
export function toLeadAnalytics(document) {
	const aging = section(document, 'agingBuckets')
	const groups = (aging && Array.isArray(aging.groups)) ? aging.groups : []

	return {
		stageValues: tableRows(section(document, 'stageValues'), 'stage', ['count', 'totalValue', 'weightedValue']),
		sourcePerformance: tableRows(section(document, 'sourcePerformance'), 'source', ['total', 'won', 'conversionRate', 'avgWonValue']),
		agingBuckets: AGING_BUCKETS.map((bucket, i) => ({
			bucket,
			count: Number((groups[i] && groups[i].value) ?? 0),
			totalValue: 0,
		})),
		winLoss: {
			wonCount: figure(section(document, 'wonCount')),
			lostCount: figure(section(document, 'lostCount')),
			winRate: figure(section(document, 'winRate')),
			avgWonValue: figure(section(document, 'avgWonValue')),
			avgLostValue: figure(section(document, 'avgLostValue')),
			avgDaysToClose: figure(section(document, 'daysToClose')),
		},
	}
}
