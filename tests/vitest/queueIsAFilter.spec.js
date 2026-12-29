/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * The queue is a filter over tickets, not a record of its own: every open
 * ticket without an assignee, with ticket-type tabs and an empty state.
 *
 * @spec openspec/specs/retire-queue-concept/spec.md#requirement-there-is-one-queue-and-it-is-a-filter
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
function readJson(...parts) {
	return JSON.parse(fs.readFileSync(path.join(ROOT, ...parts), 'utf8'))
}

const queue = readJson('src', 'manifest.json').pages.find(
	(page) => page.id === 'Queue',
)
const ticketStatuses = readJson(
	'lib',
	'Settings',
	'register.d',
	'99-unify-ticket-supertype.json',
).components.schemas.ticket.properties.status.enum

describe('the queue is a filter over tickets (retire-queue-concept)', () => {
	it('lists only unassigned tickets that are still open', () => {
		expect(queue.route).toBe('/queue')
		expect(queue.type).toBe('index')
		expect(queue.config.schema).toBe('ticket')
		expect(queue.config.filter.assignee).toBe('IS NULL')

		const closed = queue.config.filter.status_notIn
		expect(closed).toEqual(
			expect.arrayContaining([
				'resolved',
				'completed',
				'rejected',
				'converted',
				'closed',
			]),
		)
		const open = ticketStatuses.filter((status) => !closed.includes(status))
		expect(open).toEqual(expect.arrayContaining(['new', 'in_progress']))
		expect(open).not.toContain('closed')
		expect(open).not.toContain('resolved')
	})

	it('narrows to complaints on the Complaints tab, on top of the base filter', () => {
		const complaints = queue.config.quickFilters.find(
			(tab) => tab.label === 'Complaints',
		)
		expect(complaints.filter).toEqual({ ticketType: 'complaint' })
		const all = queue.config.quickFilters.find((tab) => tab.default === true)
		expect(all.filter).toEqual({})
	})

	it('says so when nothing is waiting, instead of drawing an empty table', () => {
		expect(queue.config.emptyText).toBe(
			'Nothing is waiting. Every open ticket has someone on it.',
		)
		const nl = readJson('l10n', 'source', 'nl.json').translations
		expect(nl[queue.config.emptyText]).toBeTruthy()
	})
})
