// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * Removing a stage that still holds items (pipeline scenario 19): the items
 * of the pipeline that stand in the stage, the stage they move to, and the
 * move itself.
 *
 * @module services/stageRemoval
 */

import { generateUrl } from '@nextcloud/router'
import { resolveObjectType } from './pipelineUtils.js'
import { jsonRequestHeaders } from './requestHeaders.js'

/**
 * The schemas a pipeline carries, each with the property that names its
 * column: from the pipeline's mappings, else leads and requests on `stage`.
 *
 * @param {object} pipeline The stored pipeline.
 * @return {Array<{schemaSlug: string, columnProperty: string}>} The mappings.
 * @spec openspec/specs/pipeline/spec.md
 */
export function stageMappings(pipeline) {
	const mappings = (pipeline?.propertyMappings || []).filter(
		(m) => m && m.schemaSlug,
	)
	if (mappings.length === 0) {
		return [
			{ schemaSlug: 'lead', columnProperty: 'stage' },
			{ schemaSlug: 'request', columnProperty: 'stage' },
		]
	}
	return mappings.map((m) => ({
		schemaSlug: m.schemaSlug,
		columnProperty: m.columnProperty || 'stage',
	}))
}

/**
 * The stage the items of a removed stage move to: the one before it, or the
 * new first stage when the first stage is removed.
 *
 * @param {Array<object>} stages The stages in their order, the removed one included.
 * @param {number} index The position of the removed stage.
 * @return {object|null} The stage, or null when no other stage is left.
 * @spec openspec/specs/pipeline/spec.md
 */
export function stageToMoveTo(stages, index) {
	if (index > 0) {
		return stages[index - 1] || null
	}
	return stages[1] || null
}

/**
 * The items of the pipeline that stand in one stage.
 *
 * @param {object} objectStore The object store (its type registry).
 * @param {object} pipeline The stored pipeline.
 * @param {string} stageName The stage's name.
 * @return {Promise<Array<{objectType: string, columnProperty: string, item: object}>>} The items.
 * @spec openspec/specs/pipeline/spec.md
 */
export async function itemsInStage(objectStore, pipeline, stageName) {
	const found = []
	for (const mapping of stageMappings(pipeline)) {
		const { objectType, ticketType } = resolveObjectType(mapping.schemaSlug)
		const config = objectStore.objectTypeRegistry?.[objectType]
		if (!config) {
			continue
		}
		const { columnProperty } = mapping
		const rows = await fetchStageRows(
			config,
			stageQuery(pipeline, columnProperty, stageName, ticketType),
			stageName,
		)
		for (const item of rows) {
			if (item && item[columnProperty] === stageName) {
				found.push({ objectType, columnProperty, item })
			}
		}
	}
	return found
}

/**
 * The query that lists the objects of one stage.
 *
 * @param {object} pipeline The pipeline.
 * @param {string} columnProperty The property that holds the stage name.
 * @param {string} stageName The stage.
 * @param {(string|undefined)} ticketType The ticket type to narrow to, if any.
 * @return {URLSearchParams} The query.
 */
function stageQuery(pipeline, columnProperty, stageName, ticketType) {
	const query = new URLSearchParams({
		pipeline: pipeline.id,
		[columnProperty]: stageName,
		_limit: '500',
	})
	if (ticketType) {
		query.set('ticketType', ticketType)
	}
	return query
}

/**
 * Fetch the rows of one object type for a stage; throws when refused.
 *
 * @param {{register: string, schema: string}} config The object type's register and schema.
 * @param {URLSearchParams} query The stage query.
 * @param {string} stageName The stage, for the error message.
 * @return {Promise<Array<object>>} The rows.
 */
async function fetchStageRows(config, query, stageName) {
	const response = await fetch(
		generateUrl(
			`/apps/openregister/api/objects/${config.register}/${config.schema}?${query}`,
		),
		{ headers: jsonRequestHeaders() },
	)
	if (!response.ok) {
		throw new Error(`items of stage ${stageName}: ${response.status}`)
	}
	const data = await response.json()
	return Array.isArray(data?.results) ? data.results : []
}

/**
 * Move the items of a removed stage to another stage, with that stage's
 * order. Stops at the first save that is refused.
 *
 * @param {object} objectStore The object store.
 * @param {Array<{objectType: string, columnProperty: string, item: object}>} items The items to move.
 * @param {{name: string, order: number}} target The stage they move to.
 * @return {Promise<boolean>} Whether every item moved.
 * @spec openspec/specs/pipeline/spec.md
 */
export async function moveItems(objectStore, items, target) {
	for (const { objectType, columnProperty, item } of items) {
		const payload = { ...item, [columnProperty]: target.name }
		if (columnProperty === 'stage' && typeof target.order === 'number') {
			payload.stageOrder = target.order
		}
		const saved = await objectStore.saveObject(objectType, payload)
		if (!saved) {
			return false
		}
	}
	return true
}
