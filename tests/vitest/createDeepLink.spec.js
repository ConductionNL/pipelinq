/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The create deep link: ?new=1 opens the create dialog and leaves the address clean.
 *
 * @spec openspec/specs/lead-management/spec.md
 */

import { describe, expect, it, vi } from 'vitest'
import { openCreateFromLink, wantsCreate } from '../../src/services/createDeepLink.js'

const setup = (query, extra = {}) => ({
	route: { path: '/leads', query },
	router: { replace: vi.fn(() => Promise.resolve()) },
	index: { openFormDialog: vi.fn() },
	...extra,
})

describe('create deep link', () => {
	it('reads only new=1', () => {
		expect(wantsCreate({ query: { new: '1' } })).toBe(true)
		expect(wantsCreate({ query: { new: '0' } })).toBe(false)
		expect(wantsCreate({ query: {} })).toBe(false)
	})

	it('opens the create dialog and drops new from the address, keeping other query', () => {
		const args = setup({ new: '1', _order: 'x' })
		expect(openCreateFromLink(args)).toBe(true)
		expect(args.index.openFormDialog).toHaveBeenCalledWith(null)
		expect(args.router.replace).toHaveBeenCalledWith({ path: '/leads', query: { _order: 'x' } })
	})

	it('opens nothing without the right to create, but still cleans the address', () => {
		const args = setup({ new: '1' }, { canCreate: false })
		expect(openCreateFromLink(args)).toBe(false)
		expect(args.index.openFormDialog).not.toHaveBeenCalled()
		expect(args.router.replace).toHaveBeenCalled()
	})

	it('does nothing without the parameter', () => {
		const args = setup({})
		expect(openCreateFromLink(args)).toBe(false)
		expect(args.router.replace).not.toHaveBeenCalled()
	})
})
