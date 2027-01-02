/*!
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The assigned resources of a booking, read once per id for display.
 *
 * @spec openspec/specs/appointment-booking/spec.md
 */

import { describe, expect, it, vi } from 'vitest'
import {
	bookingAssignments,
	readAssignedResources,
} from '../../src/utils/bookingResources.js'

describe('bookingAssignments', () => {
	it('answers the assignments, or an empty list', () => {
		const rows = [{ resourceId: 'r1' }]
		expect(bookingAssignments({ resourceAssignments: rows })).toBe(rows)
		expect(bookingAssignments({ resourceAssignments: 'x' })).toEqual([])
		expect(bookingAssignments({})).toEqual([])
		expect(bookingAssignments(null)).toEqual([])
	})
})

describe('readAssignedResources', () => {
	it('reads each unknown resource once and skips one without a name', async () => {
		const fetchObject = vi.fn(async (_type, id) =>
			id === 'r2' ? null : { name: `Chair ${id}`, type: 'equipment' },
		)
		const read = []

		await readAssignedResources(
			{ fetchObject },
			[
				{ resourceId: 'r1' },
				{ resourceId: 'r1' },
				null,
				{},
				{ resourceId: 'r2' },
				{ resourceId: 'r3' },
			],
			{ r3: 'Known' },
			(id, resource) => read.push([id, resource.name]),
		)

		expect(fetchObject.mock.calls).toEqual([
			['appointmentResource', 'r1'],
			['appointmentResource', 'r2'],
		])
		expect(read).toEqual([['r1', 'Chair r1']])
	})
})
