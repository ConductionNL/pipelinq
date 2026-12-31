/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Three small helpers checked directly: the id of a POS record, the row rules
 * of a resource's working hours and vacations, and the lookups a status
 * lifecycle answers from its own tables.
 *
 * @spec openspec/specs/appointment-booking/spec.md
 */

import { describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/l10n', () => ({ translate: (app, text) => text }))
globalThis.t = (app, text) => text

const { posRecordId } = await import('../../src/services/posRecordId.js')
const { vacationsError, workingHoursError } =
	await import('../../src/utils/resourceValidation.js')
const { PRIORITY_LABELS, statusLifecycle, VALID_PRIORITIES } =
	await import('../../src/services/statusLifecycle.js')

describe('posRecordId', () => {
	it('prefers the @self id, then the id, then the uuid, and is empty without any', () => {
		expect(
			posRecordId({ '@self': { id: 'self-1' }, id: 'id-1', uuid: 'u-1' }),
		).toBe('self-1')
		expect(posRecordId({ id: 'id-1', uuid: 'u-1' })).toBe('id-1')
		expect(posRecordId({ uuid: 'u-1' })).toBe('u-1')
		expect(posRecordId({ '@self': {} })).toBe('')
		expect(posRecordId(null)).toBe('')
		expect(posRecordId(undefined)).toBe('')
	})
})

describe('workingHoursError', () => {
	it('is empty when every row opens before it closes, or has no times to compare', () => {
		expect(
			workingHoursError([
				{ openTime: '09:00', closeTime: '17:00' },
				{ openTime: '', closeTime: '12:00' },
				{},
			]),
		).toBe('')
		expect(workingHoursError(null)).toBe('')
		expect(workingHoursError([])).toBe('')
	})

	it('names a row that closes at or before it opens', () => {
		expect(workingHoursError([{ openTime: '09:00', closeTime: '09:00' }])).toBe(
			'Open time must be before close time.',
		)
		expect(
			workingHoursError([
				{ openTime: '09:00', closeTime: '17:00' },
				{ openTime: '18:00', closeTime: '08:00' },
			]),
		).toBe('Open time must be before close time.')
	})
})

describe('vacationsError', () => {
	it('allows a one-day vacation and rows without both dates', () => {
		expect(
			vacationsError([
				{ startDate: '2026-07-01', endDate: '2026-07-01' },
				{ startDate: '2026-08-01' },
				{},
			]),
		).toBe('')
		expect(vacationsError(undefined)).toBe('')
	})

	it('names a vacation that ends before it starts', () => {
		expect(
			vacationsError([{ startDate: '2026-07-10', endDate: '2026-07-01' }]),
		).toBe('Vacation start date must be on or before the end date.')
	})
})

describe('statusLifecycle', () => {
	const lifecycle = statusLifecycle({
		transitions: {
			open: ['working', 'closed'],
			working: ['closed'],
			closed: [],
		},
		statusLabels: { open: 'Open', working: 'Working' },
		statusColors: { open: '#0a0' },
		priorityColors: { urgent: '#f00' },
	})

	it('lists what follows a status, and treats a status with nothing after it or unknown as terminal', () => {
		expect(lifecycle.getAllowedTransitions('open')).toEqual([
			'working',
			'closed',
		])
		expect(lifecycle.getAllowedTransitions('mystery')).toEqual([])
		expect(lifecycle.isTerminalStatus('closed')).toBe(true)
		expect(lifecycle.isTerminalStatus('mystery')).toBe(true)
		expect(lifecycle.isTerminalStatus('open')).toBe(false)
	})

	it('allows staying put and the listed moves only', () => {
		expect(lifecycle.isValidTransition('open', 'open')).toBe(true)
		expect(lifecycle.isValidTransition('open', 'closed')).toBe(true)
		expect(lifecycle.isValidTransition('working', 'open')).toBe(false)
		expect(lifecycle.isValidTransition('closed', 'open')).toBe(false)
	})

	it('labels and colours a status, falling back to its own value and #999', () => {
		expect(lifecycle.getStatusLabel('working')).toBe('Working')
		expect(lifecycle.getStatusLabel('closed')).toBe('closed')
		expect(lifecycle.getStatusColor('open')).toBe('#0a0')
		expect(lifecycle.getStatusColor('closed')).toBe('#999')
	})

	it('labels and colours a priority from the shared vocabulary, falling back to the muted text colour', () => {
		expect(VALID_PRIORITIES).toEqual(['low', 'normal', 'high', 'urgent'])
		expect(Object.keys(PRIORITY_LABELS)).toEqual(VALID_PRIORITIES)
		expect(lifecycle.getPriorityLabel('urgent')).toBe('Urgent')
		expect(lifecycle.getPriorityLabel('odd')).toBe('odd')
		expect(lifecycle.getPriorityColor('urgent')).toBe('#f00')
		expect(lifecycle.getPriorityColor('low')).toBe(
			'var(--color-text-maxcontrast)',
		)
		expect(lifecycle.isValidPriority('high')).toBe(true)
		expect(lifecycle.isValidPriority('critical')).toBe(false)
	})
})
