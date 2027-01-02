// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * The typing debounce of the knowledge-base search boxes: `refresh()` runs
 * once, 300 ms after the last keystroke.
 *
 * @spec exclude typing debounce plumbing shared by the knowledge-base search boxes, no behaviour of its own.
 */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import debouncedRefreshMixin from '../../src/mixins/debouncedRefreshMixin.js'

/**
 * A stand-in component with the mixin's data and method.
 *
 * @return {object} The host.
 */
function host() {
	return {
		...debouncedRefreshMixin.data(),
		refresh: vi.fn(),
		onSearchInput: debouncedRefreshMixin.methods.onSearchInput,
	}
}

describe('debouncedRefreshMixin', () => {
	beforeEach(() => {
		vi.useFakeTimers()
	})

	afterEach(() => {
		vi.useRealTimers()
	})

	it('starts without a pending timer', () => {
		expect(debouncedRefreshMixin.data().debounceHandle).toBeNull()
	})

	it('does not refresh before 300 ms have passed', () => {
		const search = host()
		search.onSearchInput()
		vi.advanceTimersByTime(299)

		expect(search.refresh).not.toHaveBeenCalled()
	})

	it('refreshes once, 300 ms after the last keystroke', () => {
		const search = host()
		search.onSearchInput()
		vi.advanceTimersByTime(200)
		search.onSearchInput()
		vi.advanceTimersByTime(200)
		expect(search.refresh).not.toHaveBeenCalled()

		vi.advanceTimersByTime(100)
		expect(search.refresh).toHaveBeenCalledTimes(1)
	})
})
