// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

// Board zuidwaard/PqLead, "Akkoord vastleggen": the lead's waiting quote is
// the newest sent one not yet accepted; recording writes the name and moment
// on it and then runs its accept transition, in that order.

import { beforeEach, describe, expect, it, vi } from 'vitest'

const calls = []

vi.mock('@nextcloud/axios', () => ({
	default: {
		get: vi.fn(async (url, config) => {
			calls.push(['get', url, config])
			return {
				data: {
					results: [
						{
							id: 'q-old',
							status: 'sent',
							sentAt: '2026-11-01T10:00:00Z',
							number: 'OFF-1',
						},
						{
							id: 'q-new',
							status: 'sent',
							sentAt: '2026-11-26T10:00:00Z',
							number: 'OFF-2',
						},
					],
				},
			}
		}),
		patch: vi.fn(async (url, body) => {
			calls.push(['patch', url, body])
			return { data: {} }
		}),
		post: vi.fn(async (url, body) => {
			calls.push(['post', url, body])
			return { data: {} }
		}),
	},
}))
vi.mock('@nextcloud/router', () => ({ generateUrl: (path) => path }))

const { fetchWaitingQuote, recordAcceptance, waitingQuote } =
	await import('../../src/services/quoteAcceptance.js')

describe('quoteAcceptance', () => {
	beforeEach(() => {
		calls.length = 0
	})

	it('waits on the newest sent quote that is not accepted', () => {
		expect(
			waitingQuote([
				{ id: 'a', status: 'draft', sentAt: '2026-12-01' },
				{ id: 'b', status: 'sent', sentAt: '2026-11-20' },
				{
					id: 'c',
					status: 'sent',
					sentAt: '2026-11-30',
					acceptedAt: '2026-12-01',
				},
				{ id: 'd', status: 'accepted', sentAt: '2026-12-02' },
			]).id,
		).toBe('b')
		expect(waitingQuote([])).toBeNull()
		expect(waitingQuote(null)).toBeNull()
	})

	it("reads the lead's sent quotes", async () => {
		const quote = await fetchWaitingQuote('lead-1')
		expect(quote.id).toBe('q-new')
		expect(calls[0][2].params).toMatchObject({ lead: 'lead-1', status: 'sent' })
	})

	it('writes name and moment, then runs accept', async () => {
		const now = new Date('2026-12-05T09:30:00Z')
		const out = await recordAcceptance({ id: 'q-new' }, '  Ahmed Benali ', now)
		expect(out).toEqual({ id: 'q-new', acceptedAt: '2026-12-05T09:30:00.000Z' })
		expect(calls.map((c) => c[0])).toEqual(['patch', 'post'])
		expect(calls[0][1]).toBe(
			'/apps/openregister/api/objects/pipelinq/salesQuote/q-new',
		)
		expect(calls[0][2]).toEqual({
			acceptedAt: '2026-12-05T09:30:00.000Z',
			acceptedName: 'Ahmed Benali',
		})
		expect(calls[1]).toEqual([
			'post',
			'/apps/openregister/api/objects/q-new/transition',
			{ action: 'accept' },
		])
	})

	it('refuses a blank name or a quote without id, writing nothing', async () => {
		await expect(recordAcceptance({ id: 'q-new' }, '   ')).rejects.toThrow(
			'incomplete',
		)
		await expect(recordAcceptance({}, 'Ahmed')).rejects.toThrow('incomplete')
		expect(calls).toEqual([])
	})
})
