/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2024 Conduction B.V.
 */

import { beforeEach, describe, expect, it, vi } from 'vitest'

const store = vi.hoisted(() => ({ fetchObject: vi.fn() }))
vi.mock('../../src/store/modules/object.js', () => ({
	useObjectStore: () => store,
}))

const { default: mixin } = await import('../../src/mixins/ticketPageDialogMixin.js')

/**
 * A stand-in for a dialog using the mixin.
 *
 * @param {string|undefined} id The ticket id in the route.
 * @return {object} The state, computed values and bound methods.
 */
function makeDialog(id) {
	const dialog = { $route: { params: { id } }, ...mixin.data() }
	Object.defineProperty(dialog, 'ticketId', {
		get: () => mixin.computed.ticketId.call(dialog),
	})
	for (const [name, fn] of Object.entries(mixin.methods)) {
		dialog[name] = fn.bind(dialog)
	}
	return dialog
}

describe('ticketPageDialogMixin', () => {
	beforeEach(() => {
		store.fetchObject.mockReset()
	})

	it('reads the ticket id from the route, empty when it is not a string', () => {
		expect(makeDialog('t-1').ticketId).toBe('t-1')
		expect(makeDialog(undefined).ticketId).toBe('')
		expect(makeDialog(['a']).ticketId).toBe('')
	})

	it('reads the ticket and hands the store to the follow-up read', async () => {
		store.fetchObject.mockResolvedValue({ id: 't-1', reference: 'PQ-1' })
		const dialog = makeDialog('t-1')
		const afterRead = vi.fn()
		await dialog.readPageTicket(afterRead)
		expect(store.fetchObject).toHaveBeenCalledWith('ticket', 't-1')
		expect(dialog.ticket).toEqual({ id: 't-1', reference: 'PQ-1' })
		expect(afterRead).toHaveBeenCalledWith(store)
	})

	it('reads nothing when the route has no ticket', async () => {
		const dialog = makeDialog(undefined)
		await dialog.readPageTicket()
		expect(store.fetchObject).not.toHaveBeenCalled()
		expect(dialog.ticket).toBeNull()
	})

	it('leaves the ticket empty when the read fails', async () => {
		store.fetchObject.mockRejectedValue(new Error('down'))
		const dialog = makeDialog('t-1')
		await dialog.readPageTicket()
		expect(dialog.ticket).toBeNull()
	})

	it('leaves the ticket empty when the follow-up read fails', async () => {
		store.fetchObject.mockResolvedValue({ id: 't-1' })
		const dialog = makeDialog('t-1')
		await dialog.readPageTicket(async () => {
			throw new Error('down')
		})
		expect(dialog.ticket).toBeNull()
	})
})
