// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * The scope both XWiki knowledge-base views search in: the wiki space and
 * the tags the articles must carry. Each view adds its own query and limit.
 *
 * @spec openspec/specs/xwiki-widget/spec.md
 */
export default {
	props: {
		/** The wiki space to search in; empty searches every space. */
		space: {
			type: String,
			default: '',
		},

		/** Tags the articles must carry. */
		tags: {
			type: Array,
			default: () => [],
		},
	},
}
