// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * The stages of one pipeline, for a stage picked by its name (board
 * PqEditTicket, Fase): a record stores the stage's name and its order.
 */

import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'

/**
 * The pipeline id a form answer holds: a uuid, or a picked object with an id.
 *
 * @param {string|object|null} value The form's `pipeline` answer.
 * @return {string} The id, or '' when there is none.
 * @spec openspec/specs/request-management/spec.md#requirement-edit-ticket-picks-the-stage-from-the-chosen-pipeline-req-ets-002
 */
export function pipelineIdOf(value) {
	if (typeof value === 'string') {
		return value.trim()
	}
	if (value && typeof value === 'object') {
		return String(
			value.id || value.uuid || value.value || value['@self']?.id || '',
		)
	}
	return ''
}

/**
 * Read one pipeline. A failed read answers null, so the form falls back to
 * its free-text field.
 *
 * @param {string} id The pipeline's id.
 * @return {Promise<object|null>} The pipeline object.
 * @spec openspec/specs/request-management/spec.md#requirement-edit-ticket-picks-the-stage-from-the-chosen-pipeline-req-ets-002
 */
export async function fetchPipeline(id) {
	if (!id) {
		return null
	}
	try {
		const response = await axios.get(
			generateUrl('/apps/openregister/api/objects/pipelinq/pipeline/{id}', {
				id,
			}),
		)
		return response?.data && typeof response.data === 'object'
			? response.data
			: null
	} catch {
		return null
	}
}

/**
 * The pipeline's stages in their order, named as stored.
 *
 * @param {object|null} pipeline The pipeline object.
 * @return {Array<{value: string, label: string, order: number}>} The options.
 * @spec openspec/specs/request-management/spec.md#requirement-edit-ticket-picks-the-stage-from-the-chosen-pipeline-req-ets-002
 */
export function stageOptions(pipeline) {
	const stages = Array.isArray(pipeline?.stages) ? pipeline.stages : []
	return stages
		.filter(
			(stage) =>
				stage && typeof stage.name === 'string' && stage.name.trim() !== '',
		)
		.map((stage, index) => ({
			value: stage.name,
			label: stage.name,
			order: Number.isFinite(Number(stage.order))
				? Number(stage.order)
				: index + 1,
		}))
		.sort((a, b) => a.order - b.order)
}

/**
 * The name of the pipeline's first stage that is not closed, in its order.
 *
 * @param {object|null} pipeline The pipeline object.
 * @return {string|null} The stage's name, or null when every stage is closed.
 * @spec openspec/specs/pipeline/spec.md
 */
export function firstOpenStage(pipeline) {
	const closed = new Set(
		(Array.isArray(pipeline?.stages) ? pipeline.stages : [])
			.filter((stage) => stage?.isClosed)
			.map((stage) => stage.name),
	)
	const open = stageOptions(pipeline).find((option) => !closed.has(option.value))
	return open ? open.value : null
}
