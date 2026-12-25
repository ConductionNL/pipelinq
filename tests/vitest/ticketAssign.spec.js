// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * Unit tests for src/services/ticketAssign.js: "Assign to me" on a Queue row
 * (openspec/changes/detail-pages-read-at-a-glance, pipelinq review G1).
 */

import { describe, expect, it, vi } from 'vitest'
import manifest from '../../src/manifest.json'
import {
	assignToMePath,
	createTicketHandlers,
} from '../../src/services/ticketAssign.js'

const ROW = (id) => ({ id, '@self': { id, register: '5', schema: '12' } })

function deps(post) {
	return {
		generateUrl: (path) => `/index.php${path}`,
		http: { post },
		router: { push: vi.fn() },
		showSuccess: vi.fn(),
		showError: vi.fn(),
		translate: (app, text) => text,
	}
}

describe('assignTicketToMe', () => {
	it('runs the declared action through OpenRegister, then opens the ticket', async () => {
		const post = vi.fn().mockResolvedValue({ data: {} })
		const d = deps(post)
		const ok = await createTicketHandlers(d).assignTicketToMe({
			item: ROW('t-1'),
		})

		expect(ok).toBe(true)
		expect(post).toHaveBeenCalledWith(
			'/index.php/apps/openregister/api/objects/5/12/t-1/actions/assign-to-me',
			{ inputs: {} },
		)
		expect(d.router.push).toHaveBeenCalledWith({
			name: 'TicketDetail',
			params: { id: 't-1' },
		})
		expect(d.showSuccess).toHaveBeenCalled()
	})

	it('reports a refusal and stays on the Queue', async () => {
		const post = vi.fn().mockRejectedValue({
			response: { data: { message: 'Somebody already took this ticket.' } },
		})
		const d = deps(post)
		const ok = await createTicketHandlers(d).assignTicketToMe({
			item: ROW('t-2'),
		})

		expect(ok).toBe(false)
		expect(d.showError).toHaveBeenCalledWith(
			'Somebody already took this ticket.',
		)
		expect(d.router.push).not.toHaveBeenCalled()
	})

	it('does nothing without a row id, register or schema', async () => {
		const post = vi.fn()
		const handlers = createTicketHandlers(deps(post))
		expect(await handlers.assignTicketToMe({})).toBe(false)
		expect(await handlers.assignTicketToMe({ item: { id: 't-3' } })).toBe(false)
		expect(post).not.toHaveBeenCalled()
	})

	it('escapes the parts of the path', () => {
		expect(
			assignToMePath({ id: 'a/b', '@self': { register: 'r 1', schema: 's' } }),
		).toBe('/apps/openregister/api/objects/r%201/s/a%2Fb/actions/assign-to-me')
	})
})

describe('the bundled manifest', () => {
	const page = (id) => manifest.pages.find((p) => p.id === id)

	it('offers Assign to me on every Queue row', () => {
		const queue = manifest.pages.filter((p) => p.id === 'Queue').at(-1)
		expect(queue.config.actions).toContainEqual(
			expect.objectContaining({
				id: 'assign-to-me',
				handler: 'assignTicketToMe',
			}),
		)
	})

	it('offers the declared Assign to me on the ticket page', () => {
		const config = page('TicketDetail').config
		expect(config.actionsFrom).toBe('openregister')
		expect(config.actionsInclude).toEqual(['assign-to-me'])
		expect(config.headerActions).not.toContainEqual(
			expect.objectContaining({ id: 'assign-to-me' }),
		)
	})
})
