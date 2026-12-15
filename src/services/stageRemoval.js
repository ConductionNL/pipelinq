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
	for (const { schemaSlug, columnProperty } of stageMappings(pipeline)) {
		const { objectType, ticketType } = resolveObjectType(schemaSlug)
		const config = objectStore.objectTypeRegistry?.[objectType]
		if (!config) {
			continue
		}
		const query = new URLSearchParams({
			pipeline: pipeline.id,
			[columnProperty]: stageName,
			_limit: '500',
		})
		if (ticketType) {
			query.set('ticketType', ticketType)
		}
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
		const rows = Array.isArray(data?.results) ? data.results : []
		for (const item of rows) {
			if (item && item[columnProperty] === stageName) {
				found.push({ objectType, columnProperty, item })
			}
		}
	}
	return found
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
