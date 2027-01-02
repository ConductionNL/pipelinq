/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The term New request names (request-term-note): the server's term read,
 * an ISO duration in words on a business or a plain calendar, and the due day.
 *
 * @spec openspec/specs/sla-engine-and-escalation/spec.md#requirement-new-request-names-the-term-the-kind-gets-req-rtn-001
 */

import { beforeAll, beforeEach, describe, expect, it, vi } from 'vitest'

const http = vi.hoisted(() => ({ get: vi.fn() }))

vi.mock('@nextcloud/axios', () => ({ default: http }))
vi.mock('@nextcloud/router', () => ({ generateUrl: (path) => path }))

let service

beforeAll(async () => {
	globalThis.n = (app, one, many, count) =>
		(count === 1 ? one : many).replace('%n', String(count))
	service = await import('../../src/services/requestTerm.js')
})

beforeEach(() => http.get.mockReset())

describe('requestTerm', () => {
	it('reads the term of a kind, none for no kind, no term or a failed read', async () => {
		const term = {
			policy: 'Verzoeken',
			kind: 'resolution',
			duration: 'P2D',
			calendar: 'business',
			dueAt: '2026-10-09T09:00:00+00:00',
		}
		http.get.mockResolvedValueOnce({ data: { term } })
		expect(await service.fetchTerm('request')).toEqual(term)
		expect(http.get).toHaveBeenCalledWith('/apps/pipelinq/api/sla/term', {
			params: { type: 'request' },
		})

		http.get.mockResolvedValueOnce({ data: { term: null } })
		expect(await service.fetchTerm('complaint')).toBeNull()
		http.get.mockRejectedValueOnce(new Error('403'))
		expect(await service.fetchTerm('request')).toBeNull()
		expect(await service.fetchTerm('')).toBeNull()
	})

	it('splits an ISO duration, none for what it cannot name', () => {
		expect(service.durationParts('P2D')).toEqual({
			weeks: 0,
			days: 2,
			hours: 0,
			minutes: 0,
		})
		expect(service.durationParts('P1W2DT4H30M')).toEqual({
			weeks: 1,
			days: 2,
			hours: 4,
			minutes: 30,
		})
		expect(service.durationParts('P1M')).toBeNull()
		expect(service.durationParts('P')).toBeNull()
		expect(service.durationParts('')).toBeNull()
	})

	it('names a term in working days on a business calendar', () => {
		expect(service.termWords('P2D', 'business')).toBe('2 working days')
		expect(service.termWords('P1D', 'business')).toBe('1 working day')
		expect(service.termWords('PT4H', 'business')).toBe('4 working hours')
		expect(service.termWords('P2D', '24x7')).toBe('2 days')
		expect(service.termWords('P6W', '24x7')).toBe('6 weeks')
		expect(service.termWords('PT1H30M', '24x7')).toBe('1 hour 30 minutes')
		expect(service.termWords('nonsense', 'business')).toBe('')
	})

	it('names the due day in the reader language', () => {
		expect(service.dueDayWords('2026-10-09T09:00:00+00:00', 'nl')).toBe(
			'9 oktober',
		)
		expect(service.dueDayWords('2026-10-09T09:00:00+00:00', 'en')).toBe(
			'October 9',
		)
		expect(service.dueDayWords('', 'nl')).toBe('')
		expect(service.dueDayWords('not a date', 'nl')).toBe('')
	})
})
