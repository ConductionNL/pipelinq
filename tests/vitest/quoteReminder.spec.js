// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

// Board zuidwaard/PqLead, "Herinnering sturen": the reminder posts the lead's
// waiting quote to the lead's reminder endpoint; the server mails and logs it.

import { describe, expect, it, vi } from 'vitest'

const calls = []

vi.mock('@nextcloud/axios', () => ({
	default: {
		post: vi.fn(async (url, body) => {
			calls.push([url, body])
			return {
				data: {
					number: 'OFF-2026-0141',
					recipient: { email: 'ahmed@example.nl' },
					contactMomentId: 'cm-2',
				},
			}
		}),
	},
}))
vi.mock('@nextcloud/router', () => ({ generateUrl: (path) => path }))

const { sendQuoteReminder } = await import('../../src/services/quotes.js')

describe('sendQuoteReminder', () => {
	it("posts the quote to the lead's reminder endpoint and returns what went out", async () => {
		const result = await sendQuoteReminder('lead 1', 'q-1')
		expect(calls).toEqual([
			[
				'/apps/pipelinq/api/leads/lead%201/quotes/reminder',
				{ quoteId: 'q-1' },
			],
		])
		expect(result.contactMomentId).toBe('cm-2')
	})
})
