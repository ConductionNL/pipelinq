// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * The walk-in queue actions (openspec/changes/screens-inloop-resource-board).
 */

import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it, vi } from 'vitest'
import {
	createWalkInHandlers,
	ticketBody,
	walkInPath,
} from '../../src/services/walkInQueue.js'

/**
 * Handlers over a fake client.
 *
 * @param {object} [http] Overrides for the client.
 * @return {object} The handlers and their spies.
 */
function setup(http = {}) {
	const deps = {
		generateUrl: (path) => path,
		http: { get: vi.fn(), put: vi.fn().mockResolvedValue({}), ...http },
		showSuccess: vi.fn(),
		showError: vi.fn(),
		translate: (_app, text) => text,
		now: () => new Date('2026-10-07T09:55:00Z'),
	}
	return { deps, handlers: createWalkInHandlers(deps) }
}

describe('walkInPath and ticketBody', () => {
	it('builds the object path', () => {
		expect(walkInPath('a b')).toBe(
			'/apps/openregister/api/objects/pipelinq/walkInTicket/a%20b',
		)
	})

	it('drops the metadata block and applies the values', () => {
		expect(
			ticketBody(
				{ id: '1', status: 'waiting', '@self': {} },
				{ status: 'called' },
			),
		).toEqual({ id: '1', status: 'called' })
	})
})

describe('the row actions', () => {
	it('Help serves the ticket and stamps the time', async () => {
		const { deps, handlers } = setup()
		expect(
			await handlers.walkInServe({ item: { id: 't1', status: 'called' } }),
		).toBe(true)
		expect(deps.http.put).toHaveBeenCalledWith(walkInPath('t1'), {
			id: 't1',
			status: 'served',
			actualServedAt: '2026-10-07T09:55:00.000Z',
		})
	})

	it('Left marks the ticket abandoned and stamps when the customer left', async () => {
		const { deps, handlers } = setup()
		expect(
			await handlers.walkInAbandon({ item: { id: 't1', status: 'waiting' } }),
		).toBe(true)
		expect(deps.http.put).toHaveBeenCalledWith(walkInPath('t1'), {
			id: 't1',
			status: 'abandoned',
			leftAt: '2026-10-07T09:55:00.000Z',
		})
	})

	it('a ticket can name its desk and when the customer left', () => {
		const dir = resolve(__dirname, '../../lib/Settings/register.d')
		const fragment = JSON.parse(
			readFileSync(resolve(dir, '99-zz-walk-in-counter.json'), 'utf8'),
		)
		const schema = fragment.components.schemas.walkInTicket
		expect(schema.version).toBe('1.1.0')
		expect(schema.properties.counter.type).toBe('string')
		expect(schema.properties.leftAt.format).toBe('date-time')
	})

	it('reports a failed write and returns false', async () => {
		const { deps, handlers } = setup({
			put: vi.fn().mockRejectedValue(new Error('x')),
		})
		expect(await handlers.walkInAbandon({ item: { id: 't1' } })).toBe(false)
		expect(deps.showError).toHaveBeenCalled()
	})
})

describe('Call next', () => {
	it('calls the longest waiting customer', async () => {
		const { deps, handlers } = setup({
			get: vi.fn().mockResolvedValue({
				data: { results: [{ id: 'first', status: 'waiting' }] },
			}),
		})
		expect(await handlers.walkInCallNext()).toBe(true)
		expect(deps.http.get.mock.calls[0][1].params).toMatchObject({
			status: 'waiting',
			_limit: 1,
		})
		expect(deps.http.put).toHaveBeenCalledWith(walkInPath('first'), {
			id: 'first',
			status: 'called',
		})
	})

	it('names the queue number of the customer it calls', async () => {
		const { deps } = setup({
			get: vi.fn().mockResolvedValue({
				data: {
					results: [{ id: 'first', status: 'waiting', queueNumber: 1 }],
				},
			}),
		})
		deps.translate = vi.fn((_app, text, vars = {}) =>
			text.replace('{number}', vars.number),
		)
		const numbered = createWalkInHandlers(deps)
		expect(await numbered.walkInCallNext()).toBe(true)
		expect(deps.translate).toHaveBeenCalledWith(
			'pipelinq',
			'Number {number} called.',
			{ number: 1 },
		)
		expect(deps.showSuccess).toHaveBeenCalledWith('Number 1 called.')
	})

	it('falls back to a plain message for a ticket without a number', async () => {
		const { deps, handlers } = setup({
			get: vi.fn().mockResolvedValue({
				data: { results: [{ id: 'first', status: 'waiting' }] },
			}),
		})
		expect(await handlers.walkInCallNext()).toBe(true)
		expect(deps.showSuccess).toHaveBeenCalledWith('Customer called.')
	})

	it('reads only the queue of the office it is given', async () => {
		const { deps, handlers } = setup({
			get: vi.fn().mockResolvedValue({
				data: { results: [{ id: 'near', status: 'waiting' }] },
			}),
		})
		expect(
			await handlers.walkInCallNext({ locationId: 'loc-stadskantoor' }),
		).toBe(true)
		expect(deps.http.get.mock.calls[0][1].params).toMatchObject({
			status: 'waiting',
			locationId: 'loc-stadskantoor',
		})
	})

	it('reads every office when no office is given', async () => {
		const { deps, handlers } = setup({
			get: vi.fn().mockResolvedValue({ data: { results: [] } }),
		})
		await handlers.walkInCallNext()
		expect(deps.http.get.mock.calls[0][1].params).not.toHaveProperty(
			'locationId',
		)
	})

	it('says so when nobody waits', async () => {
		const { deps, handlers } = setup({
			get: vi.fn().mockResolvedValue({ data: { results: [] } }),
		})
		expect(await handlers.walkInCallNext()).toBe(false)
		expect(deps.showError).toHaveBeenCalledWith('Nobody is waiting.')
	})
})

describe('the walk-in queue page', () => {
	it("shows each ticket's queue number first", () => {
		const page = JSON.parse(
			readFileSync(
				resolve(__dirname, '../../src/manifest.d/81-walk-in-queue.json'),
				'utf8',
			),
		).pages[0]
		expect(page.config.columns[0]).toMatchObject({
			key: 'queueNumber',
			label: 'Number',
		})
	})

	it('titles its table card and draws no search field, as PqWalkIn does', () => {
		const page = JSON.parse(
			readFileSync(
				resolve(__dirname, '../../src/manifest.d/81-walk-in-queue.json'),
				'utf8',
			),
		).pages[0]
		expect(page.config.tableTitle).toBe('In the queue')
		expect(page.config.search).toBe(false)
		const nl = JSON.parse(
			readFileSync(resolve(__dirname, '../../l10n/source/nl.json'), 'utf8'),
		).translations
		expect(nl[page.config.tableTitle]).toBe('In de wachtrij')
	})
})
