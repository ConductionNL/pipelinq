// @vitest-environment jsdom
/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * The customer portal's shell: which routes are public and the guard that stops
 * a visitor without a live session at a private route. The session is the real
 * portalApi token in sessionStorage; only the network calls are stubbed.
 *
 * @spec exclude client-side portal session handling; no requirement governs it (customer-portal)
 */

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.hoisted(() => {
	globalThis.t = (app, text) => String(text)
})

vi.mock('@nextcloud/router', () => ({ generateUrl: (path) => '/index.php' + path }))

const remote = vi.hoisted(() => ({}))
vi.mock('../../src/portal/portalApi.js', async (importOriginal) => {
	const actual = await importOriginal()
	return { ...actual, portalApi: remote }
})

const view = (name) => ({ default: { name, render: () => null } })
vi.mock('../../src/views/portal/BookingConfirmationPage.vue', () =>
	view('BookingConfirmationPage'),
)
vi.mock('../../src/views/portal/BookingPortal.vue', () => view('BookingPortal'))
vi.mock('../../src/views/surveys/PublicSurveyForm.vue', () =>
	view('PublicSurveyForm'),
)
)

const { installPortalGuard, isAuthenticated, portalRoutes } =
	await import('../../src/portal/portalRoutes.js')
const { setToken } = await import('../../src/portal/portalApi.js')

const NOW = Date.parse('2026-06-01T12:00:00Z')

/**
 * Run the guard for one route and return where it sends the visitor.
 *
 * @param {object} to the target route
 * @return {*} the `next` argument: undefined to proceed, a path to redirect
 */
function guard(to) {
	let registered
	installPortalGuard({
		beforeEach: (fn) => {
			registered = fn
		},
	})
	let decision = 'not called'
	registered(to, {}, (arg) => {
		decision = arg
	})
	return decision
}

beforeEach(() => {
	vi.useFakeTimers()
	vi.setSystemTime(NOW)
	window.sessionStorage.clear()
})

afterEach(() => {
	vi.useRealTimers()
})

describe('portal routes', () => {
	it('keeps booking and survey public', () => {
		const isPublic = Object.fromEntries(
			portalRoutes
				.filter((r) => r.component)
				.map((r) => [r.path, r.meta?.public === true]),
		)
		expect(isPublic).toEqual({
			'/book/:serviceSlug': true,
			'/booking-confirmation/:bookingId': true,
			'/survey/:token': true,
		})
	})
})

describe('portal session', () => {
	it('is signed in with a token that has not expired, or that has no expiry', () => {
		expect(isAuthenticated()).toBe(false)
		setToken('tok', '2026-06-01T12:00:01Z')
		expect(isAuthenticated()).toBe(true)
		vi.setSystemTime(NOW + 1000)
		expect(isAuthenticated()).toBe(false)
		window.sessionStorage.clear()
		setToken('tok')
		expect(isAuthenticated()).toBe(true)
	})

	it('lets anyone through to a public route', () => {
		expect(guard({ path: '/survey/x', meta: { public: true } })).toBeUndefined()
	})

	it('stops a visitor without a live session at a private route', () => {
		expect(guard({ path: '/private', meta: {} })).toBe(false)
		expect(guard({ path: '/private' })).toBe(false)
		setToken('tok', '2026-06-01T11:59:59Z')
		expect(guard({ path: '/private', meta: {} })).toBe(false)
	})

	it('lets a signed-in visitor through to a private route', () => {
		setToken('tok', '2026-06-02T00:00:00Z')
		expect(guard({ path: '/private', meta: {} })).toBeUndefined()
	})
})
