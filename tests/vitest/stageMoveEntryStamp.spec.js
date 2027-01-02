// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * A lead dropped on another stage starts its time in stage again: the save
 * carries a fresh stageEnteredAt. A lead put back where it was, and a ticket,
 * keep what they had.
 *
 * @spec openspec/specs/lead-management/spec.md
 */

import { describe, expect, it } from 'vitest'
import { placeOnStage, stagePayload } from '../../src/views/pipeline/stageMove.js'

/**
 * Drop an item on a stage and build the save the board sends.
 *
 * @param {object} item The board item.
 * @param {object} stored The stored object.
 * @param {string} to The stage name dropped on.
 * @return {object} The payload.
 */
function drop(item, stored, to) {
	const previous = placeOnStage({
		item,
		columnProp: 'stage',
		targetStage: { name: to, order: 1 },
	})
	return stagePayload(stored, {
		item,
		columnProp: 'stage',
		previous,
		ticketType: null,
	})
}

describe('stagePayload stageEnteredAt', () => {
	it('stamps a lead that changes stage', () => {
		const item = {
			id: 'l1',
			_schemaSlug: 'lead',
			stage: 'Qualified',
			stageOrder: 0,
		}
		const stored = {
			id: 'l1',
			stage: 'Qualified',
			stageEnteredAt: '2026-01-01T00:00:00Z',
		}
		const before = Date.now()
		const payload = drop(item, stored, 'Proposal')
		expect(payload.stage).toBe('Proposal')
		expect(new Date(payload.stageEnteredAt).getTime()).toBeGreaterThanOrEqual(
			before,
		)
	})

	it('leaves the stamp of a lead that stays in its stage', () => {
		const item = {
			id: 'l1',
			_schemaSlug: 'lead',
			stage: 'Qualified',
			stageOrder: 0,
		}
		const stored = {
			id: 'l1',
			stage: 'Qualified',
			stageEnteredAt: '2026-01-01T00:00:00Z',
		}
		const payload = drop(item, stored, 'Qualified')
		expect(payload.stageEnteredAt).toBe('2026-01-01T00:00:00Z')
	})

	it('does not add the stamp to other objects', () => {
		const item = {
			id: 't1',
			_schemaSlug: 'request',
			stage: 'New',
			stageOrder: 0,
		}
		const payload = drop(item, { id: 't1', stage: 'New' }, 'Done')
		expect(payload).not.toHaveProperty('stageEnteredAt')
	})
})
