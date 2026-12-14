// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

// Board zuidwaard/PqLead, the Signalen card: an opened, not accepted quote and
// an open portal question are derived; the lead's own signals follow.

import { describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/axios', () => ({ default: { get: vi.fn() } }))
vi.mock('@nextcloud/router', () => ({ generateUrl: (path) => path }))

const { openQuestion, openedQuote, signalLines } =
	await import('../../src/services/leadSignals.js')

function t(text, vars = {}) {
	return text.replace(/\{(\w+)\}/g, (_, k) => vars[k] ?? `{${k}}`)
}
const now = new Date(2026, 11, 5, 10, 0)

describe('leadSignals', () => {
	it('picks the opened quote that waits and the open inbound portal question', () => {
		expect(
			openedQuote([
				{
					status: 'sent',
					openedAt: '2026-11-27T19:42:00Z',
					number: 'OFF-1',
				},
				{ status: 'sent', number: 'OFF-2' },
				{
					status: 'sent',
					openedAt: '2026-11-28T10:00:00Z',
					acceptedAt: '2026-11-29T10:00:00Z',
					number: 'OFF-3',
				},
			]).number,
		).toBe('OFF-1')
		expect(
			openQuestion([
				{
					direction: 'inbound',
					status: 'closed',
					occurredAt: '2026-12-01T08:00:00Z',
				},
				{
					direction: 'outbound',
					status: 'new',
					occurredAt: '2026-12-02T08:00:00Z',
				},
				{
					direction: 'inbound',
					status: 'new',
					occurredAt: '2026-12-05T09:12:00',
					title: 'Thuisbatterij',
				},
			]).title,
		).toBe('Thuisbatterij')
		expect(openedQuote([])).toBe(null)
		expect(openQuestion([])).toBe(null)
	})

	it("reads as the board: quote line, question since this morning, then the lead's own lines", () => {
		const lines = signalLines({
			quote: {
				number: 'OFF-2026-0141',
				openedAt: new Date(2026, 10, 27, 19, 42),
			},
			question: { occurredAt: new Date(2026, 11, 5, 9, 12) },
			signals: [
				{ text: 'Panelen op voorraad', tone: 'success' },
				'Thuisbatterij in de prijslijst',
				{ text: ' ' },
			],
			portalName: 'Mijn Zuidwaard',
			t,
			now,
			locale: 'nl',
		})
		expect(lines).toEqual([
			{
				text: 'Quote opened in Mijn Zuidwaard on 27 november, not accepted yet',
				tone: 'info',
			},
			{
				text: 'A new question from the client has been open since this morning',
				tone: 'warning',
			},
			{ text: 'Panelen op voorraad', tone: 'success' },
			{ text: 'Thuisbatterij in de prijslijst', tone: 'info' },
		])
	})

	it('names the day of an older question, says "by the client" without a portal, and is empty with nothing to say', () => {
		const lines = signalLines({
			quote: { number: 'OFF-1', openedAt: new Date(2026, 10, 27, 12, 0) },
			question: { occurredAt: new Date(2026, 11, 3, 15, 0) },
			signals: [],
			portalName: '',
			t,
			now,
			locale: 'nl',
		})
		expect(lines.map((l) => l.text)).toEqual([
			'Quote opened by the client on 27 november, not accepted yet',
			'A question from the client has been open since 3 december',
		])
		expect(
			signalLines({
				quote: null,
				question: null,
				signals: [],
				portalName: '',
				t,
				now,
			}),
		).toEqual([])
	})
})
