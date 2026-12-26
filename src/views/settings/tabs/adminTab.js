/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * What every admin tab component shares: the page hands it the configuration
 * and who is viewing, and it hands back what a declared section saved.
 *
 * @spec openspec/changes/archive/2026-11-29-admin-tab-components/specs/admin-settings/spec.md#requirement-the-admin-page-splits-into-tabs
 */

export default {
	inheritAttrs: false,

	props: {
		/** The app configuration the page read. */
		config: { type: Object, required: true },
		/** Whether the viewer is an administrator. */
		isAdmin: { type: Boolean, default: false },
		/** Whether a register is mapped. */
		isConfigured: { type: Boolean, default: false },
	},

	methods: {
		/**
		 * Hand what a declared section saved to the page, so the other
		 * sections do not write an older value back.
		 *
		 * @param {object} sent What the section sent, by setting key.
		 * @spec openspec/specs/admin-settings/spec.md#requirement-the-admin-forms-are-declared-sections
		 */
		onSectionSaved(sent) {
			this.$emit('sectionSaved', sent)
		},
	},
}
