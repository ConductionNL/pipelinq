// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * What the lead page's modals share: the lead they act on, given as a prop
 * or read from the route on a lead page.
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md
 */
export default {
	props: {
		/** The lead; read from the route on a lead page when not given. */
		leadId: {
			type: String,
			default: '',
		},
	},

	emits: ['close'],

	computed: {
		/**
		 * @return {string} The lead: the prop, else the route's id on a lead page.
		 */
		resolvedLeadId() {
			if (this.leadId) {
				return this.leadId
			}
			const path = this.$route?.path || ''
			return path.startsWith('/leads/') ? this.$route?.params?.id || '' : ''
		},
	},
}
