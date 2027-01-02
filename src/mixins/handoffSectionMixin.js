// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

import { sectionObjectId } from '../utils/sectionContext.js'

/**
 * What the detail sections that hand their object to another app share: the
 * object id (the section's own prop, else the page host's context), the
 * loading and busy flags, and loading what the handoff offers for that object
 * whenever the id changes.
 *
 * The section supplies three things: `ownId` (a computed with the id from its
 * own prop), `emptyAvailability()` (what it shows when nothing is on offer) and
 * `fetchAvailability(id)` (what the handoff offers for that object, resolving
 * to the section's availability shape). It may also supply `resetResult()`,
 * called when the object changes, to drop the outcome of an earlier send.
 *
 * @spec openspec/specs/contract-renewal-tracking/spec.md#requirement-contract-to-invoicing-handoff-emit
 */
export default {
	inject: {
		cnSectionContext: { default: null },
	},

	data() {
		return {
			loading: false,
			busy: false,
			availability: this.emptyAvailability(),
		}
	},

	computed: {
		/** The resolved object id: the section's own prop wins, else the injected section context. */
		resolvedId() {
			return this.ownId || sectionObjectId(this.cnSectionContext)
		},
	},

	watch: {
		resolvedId: {
			immediate: true,
			handler() {
				this.resetResult?.()
				this.loadAvailability()
			},
		},
	},

	methods: {
		/**
		 * Fetch what the handoff currently offers for this object.
		 *
		 * @return {Promise<void>}
		 */
		async loadAvailability() {
			if (!this.resolvedId) {
				this.availability = this.emptyAvailability()
				return
			}

			this.loading = true
			try {
				this.availability = await this.fetchAvailability(this.resolvedId)
			} catch {
				this.availability = this.emptyAvailability()
			} finally {
				this.loading = false
			}
		},
	},
}
