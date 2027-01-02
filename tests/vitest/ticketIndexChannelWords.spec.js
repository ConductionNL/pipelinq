/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Every list of tickets names the channel in words ("Telefoon", "Balie"),
 * as boards PqTicketsSelection and PqQueue do.
 *
 * THE FAILURE THIS GUARDS: as a bare schema column the channel printed the
 * stored code. pipelinq#4825 fixed the Tickets list; the Queue kept printing
 * "phone" (live pixel pass live-pipelinq-7, 7 Dec 2026). The test reads every
 * index page over the ticket schema, so a new one cannot ship with codes.
 *
 * @spec openspec/specs/board-look/spec.md#REQ-BL-001
 */

import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'

const manifest = JSON.parse(
	readFileSync(resolve(__dirname, '../../src/manifest.json'), 'utf8'),
)

const ticketIndexes = manifest.pages.filter(
	(page) =>
		page.type === 'index' && page.config && page.config.schema === 'ticket',
)

describe('ticket lists name the channel in words', () => {
	it('finds the ticket lists', () => {
		const ids = ticketIndexes.map((page) => page.id)
		expect(ids).toContain('Tickets')
		expect(ids).toContain('Queue')
	})

	it.each(ticketIndexes.map((page) => [page.id, page]))(
		'%s formats its channel column as a label',
		(_id, page) => {
			const col = (page.config.columns || []).find(
				(c) => (typeof c === 'string' ? c : c.key) === 'channel',
			)
			if (col === undefined) {
				return
			}
			expect(typeof col).toBe('object')
			expect(col.formatter).toBe('enumLabel')
		},
	)
})
