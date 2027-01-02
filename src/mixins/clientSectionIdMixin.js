// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

import { sectionObjectId } from '../utils/sectionContext.js'

/**
 * What a client detail section shares for finding its client: the `clientId`
 * prop (token-resolved from `@objectId` by the page host) and `resolvedId`,
 * which is that prop, else the id in the injected section context.
 *
 * @spec exclude id-resolution plumbing shared with every client section, no behaviour of its own.
 */
export default {
	inject: {
		cnSectionContext: { default: null },
	},

	props: {
		/** The client id (resolved from `@objectId`). */
		clientId: {
			type: String,
			default: '',
		},
	},

	computed: {
		/** The client id from the prop or the section context. */
		resolvedId() {
			return this.clientId || sectionObjectId(this.cnSectionContext)
		},
	},
}
