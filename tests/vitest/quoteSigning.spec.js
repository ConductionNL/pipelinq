// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

// Capability row portal-sign: sending a quote for signing posts the lead's
// waiting quote to the lead's signing endpoint; filinq mails the link.

import { describe, expect, it, vi } from 'vitest'

const calls = []

vi.mock('@nextcloud/axios', () => ({
	default: {
		post: vi.fn(async (url, body) => {
			calls.push([url, body])
			return {
				data: {
					number: 'OFF-2026-0141',
					signingRequestId: 'sr-1',
					signer: { name: 'Ahmed Yilmaz', email: 'ahmed@example.nl' },
					level: 'SES',
				},
			}
		}),
	},
}))
vi.mock('@nextcloud/router', () => ({ generateUrl: (path) => path }))

const { sendQuoteForSigning } = await import('../../src/services/quotes.js')

describe('sendQuoteForSigning', () => {
	it("posts the quote to the lead's signing endpoint and returns the request", async () => {
		const result = await sendQuoteForSigning('lead 1', 'q-1')
		expect(calls).toEqual([
			['/apps/pipelinq/api/leads/lead%201/quotes/signing', { quoteId: 'q-1' }],
		])
		expect(result.signingRequestId).toBe('sr-1')
		expect(result.signer.email).toBe('ahmed@example.nl')
	})
})
