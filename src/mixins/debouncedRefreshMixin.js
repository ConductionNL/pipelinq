// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * What a search box shares when it re-runs its search while the user types:
 * `onSearchInput` waits 300 ms after the last keystroke, then calls the
 * component's own `refresh()`.
 *
 * @spec exclude typing debounce plumbing shared by the knowledge-base search boxes, no behaviour of its own.
 */
export default {
	data() {
		return {
			debounceHandle: null,
		}
	},

	methods: {
		/** Run `refresh()` once the user has stopped typing for 300 ms. */
		onSearchInput() {
			if (this.debounceHandle) clearTimeout(this.debounceHandle)
			this.debounceHandle = setTimeout(() => {
				this.refresh()
			}, 300)
		},
	},
}
