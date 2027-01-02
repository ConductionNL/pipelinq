// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * What an admin section that keeps a list of rows shares: the state of a row
 * being edited, a row being removed, a load or save in flight, and the note
 * that follows. The host adds its own list and form to `data()`.
 *
 * @spec openspec/specs/client-management/spec.md#requirement-an-admin-manages-the-custom-client-fields-req-ccf-001
 */
export default {
	data() {
		return {
			editing: null,
			removing: null,
			loading: true,
			saving: false,
			message: '',
			error: '',
		}
	},
}
