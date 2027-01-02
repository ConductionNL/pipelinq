/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2024 Conduction B.V.
 */

import { describe, expect, it } from 'vitest'
import portalActionMixin from '../../src/mixins/portalActionMixin.js'

/**
 * A stand-in for a component using the mixin: its data and bound methods.
 *
 * @return {object} The state and methods.
 */
function makePage() {
	const page = { ...portalActionMixin.data() }
	for (const [name, fn] of Object.entries(portalActionMixin.methods)) {
		page[name] = fn.bind(page)
	}
	return page
}

describe('portalActionMixin', () => {
	it('starts with an empty message and error', () => {
		const page = makePage()
		expect(page.message).toBe('')
		expect(page.error).toBe('')
	})

	it('runPortalAction clears the old message and error, and reports success', async () => {
		const page = makePage()
		page.message = 'old'
		page.error = 'old error'
		const ok = await page.runPortalAction(async () => {}, 'fallback')
		expect(ok).toBe(true)
		expect(page.message).toBe('')
		expect(page.error).toBe('')
	})

	it('runPortalAction shows the failure message of the action', async () => {
		const page = makePage()
		const ok = await page.runPortalAction(async () => {
			throw new Error('Nope')
		}, 'fallback')
		expect(ok).toBe(false)
		expect(page.error).toBe('Nope')
	})

	it('runPortalAction falls back to the given text when the failure has no message', async () => {
		const page = makePage()
		await page.runPortalAction(async () => {
			throw new Error('')
		}, 'fallback')
		expect(page.error).toBe('fallback')
	})

	it('runPortalLoad shows a failure as the page error and keeps the message', async () => {
		const page = makePage()
		page.message = 'kept'
		await page.runPortalLoad(async () => {
			throw new Error('Load failed')
		})
		expect(page.error).toBe('Load failed')
		expect(page.message).toBe('kept')
	})

	it('runPortalLoad leaves the error empty when the loader succeeds', async () => {
		const page = makePage()
		await page.runPortalLoad(async () => {})
		expect(page.error).toBe('')
	})
})
