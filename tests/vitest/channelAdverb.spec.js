/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * How a ticket came in, for the reply dialog's question line (board
 * PqTicketReply: "De vraag, 4 oktober telefonisch"). Both channel
 * vocabularies map to one phrase; an unknown channel gives nothing.
 *
 * @spec openspec/specs/ticket-detail-page/spec.md#REQ-TDP-001
 */

import { describe, expect, it } from 'vitest'
import { channelAdverb } from '../../src/services/channelAdverb.js'

describe('channelAdverb', () => {
	it('maps both vocabularies to one phrase', () => {
		expect(channelAdverb('phone')).toBe('by phone')
		expect(channelAdverb('telefoon')).toBe('by phone')
		expect(channelAdverb('counter')).toBe('at the counter')
		expect(channelAdverb('balie')).toBe('at the counter')
		expect(channelAdverb('post')).toBe('by letter')
		expect(channelAdverb('web')).toBe('via the website')
	})

	it('gives nothing for an unknown or missing channel', () => {
		expect(channelAdverb('chat')).toBe('')
		expect(channelAdverb(null)).toBe('')
	})
})
