/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The state an admin list section shares: nothing is being edited or removed,
 * the list is loading, nothing is saving, and no note shows.
 *
 * @spec openspec/specs/client-management/spec.md#requirement-an-admin-manages-the-custom-client-fields-req-ccf-001
 */

import { describe, expect, it } from 'vitest'
import adminEditListMixin from '../../src/mixins/adminEditListMixin.js'

describe('adminEditListMixin', () => {
	it('starts a section loading, with nothing edited, removed or saving and no note', () => {
		expect(adminEditListMixin.data()).toEqual({
			editing: null,
			removing: null,
			loading: true,
			saving: false,
			message: '',
			error: '',
		})
	})

	it('gives every section its own state', () => {
		expect(adminEditListMixin.data()).not.toBe(adminEditListMixin.data())
	})
})
