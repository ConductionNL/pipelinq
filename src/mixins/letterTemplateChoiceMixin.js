/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * What the send-quote and letter dialogs share when they make a document from
 * a filinq letter template: the template list and the chosen one, whether
 * filinq answered, the picker options, and the label of the button that ends
 * the dialog.
 *
 * The consumer loads the templates itself (each picks its own default) and
 * owns `result`, set once the document is made.
 *
 * @spec openspec/specs/client-letters/spec.md
 */
export default {
	data() {
		return {
			loading: true,
			available: false,
			templates: [],
			templateId: null,
		}
	},

	computed: {
		/**
		 * @return {Array<{value: string, label: string}>} The templates as select options.
		 * @spec openspec/specs/client-letters/spec.md
		 */
		templateOptions() {
			return this.templates.map((tpl) => ({ value: tpl.id, label: tpl.name }))
		},

		/**
		 * @return {string} Close once the document is made, Cancel before.
		 * @spec openspec/specs/client-letters/spec.md
		 */
		closeLabel() {
			return this.result
				? this.t('pipelinq', 'Close')
				: this.t('pipelinq', 'Cancel')
		},
	},
}
