// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * What the knowledge-base widgets share: the `space` and `tags` filters and
 * the search they run against the xWiki store. A component supplies its own
 * `store` (from `setup()`) and its own query and limit.
 *
 * @spec exclude filter props and one store call shared by the knowledge-base widgets, no behaviour of its own.
 */
export default {
	props: {
		/** Only articles of this space. */
		space: {
			type: String,
			default: '',
		},

		/** Only articles with these tags. */
		tags: {
			type: Array,
			default: () => [],
		},
	},

	methods: {
		/**
		 * Search the store for `q` within this component's space and tags.
		 *
		 * @param {string} q The search term.
		 * @param {number} limit The most articles to fetch.
		 */
		async searchArticles(q, limit) {
			await this.store.search({
				q,
				space: this.space,
				tags: this.tags,
				limit,
			})
		},
	},
}
