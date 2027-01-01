/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The create deep link: ?new=1 on a manifest index page with a create modal is rewritten to the library's ?action=create.
 *
 * @spec openspec/specs/lead-management/spec.md
 */

import { describe, expect, it, vi } from 'vitest'
import manifest from '../../src/manifest.json'
import { createLinkRedirect, wantsCreate } from '../../src/services/createDeepLink.js'

describe('create deep link', () => {
	it('reads only new=1', () => {
		expect(wantsCreate({ query: { new: '1' } })).toBe(true)
		expect(wantsCreate({ query: { new: '0' } })).toBe(false)
		expect(wantsCreate({ query: {} })).toBe(false)
	})
})

describe('create link on a manifest index page', () => {
	const page = { id: 'tickets-index', config: { createModal: 'RequestCreateDialog' } }

	it('rewrites ?new=1 to the library form, keeping other query', () => {
		const to = { path: '/tickets', query: { new: '1', _order: 'x' } }
		expect(createLinkRedirect(to, page)).toEqual({
			path: '/tickets',
			query: { _order: 'x', action: 'create' },
			replace: true,
		})
	})

	it('leaves other links alone', () => {
		expect(createLinkRedirect({ path: '/tickets', query: {} }, page)).toBeNull()
		expect(createLinkRedirect({ path: '/tickets', query: { new: '1' } }, { config: {} })).toBeNull()
		expect(createLinkRedirect({ path: '/x', query: { new: '1' } }, undefined)).toBeNull()
		expect(createLinkRedirect({ path: '/tickets', query: { new: '1', action: 'create' } }, page)).toBeNull()
	})

	it('reaches the Leads list and the Tickets list through their manifest create modals', () => {
		const pages = new Map(manifest.pages.map((page) => [page.id, page]))
		expect(createLinkRedirect({ path: '/leads', query: { new: '1' } }, pages.get('Leads'))).toEqual({
			path: '/leads',
			query: { action: 'create' },
			replace: true,
		})
		expect(createLinkRedirect({ path: '/tickets', query: { new: '1' } }, pages.get('Tickets'))).toEqual({
			path: '/tickets',
			query: { action: 'create' },
			replace: true,
		})
	})
})
