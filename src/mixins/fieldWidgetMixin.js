// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * What a registered form-field component gets from nextcloud-vue's form
 * (`modelValue`, `field`, `error`, `disabled`) and hands on to the control
 * that draws it, with the label the field gives or the component's own
 * (`defaultLabel`). In the board look the form's own label names the control
 * (`inputId`, `labelOutside`). Writes back with `update:modelValue`.
 *
 * @spec openspec/changes/edit-ticket-selects-in-words/specs/request-management/spec.md#requirement-edit-ticket-picks-category-and-required-skill-by-their-words-req-ets-001
 */
export default {
	inject: {
		/** The app's look (CnAppRoot), as the library's own dialogs read it. */
		cnLook: { default: 'nextcloud' },
	},

	props: {
		modelValue: { type: String, default: '' },
		field: { type: Object, default: () => ({}) },
		error: { type: String, default: '' },
		disabled: { type: Boolean, default: false },
	},

	emits: ['update:modelValue'],

	computed: {
		/**
		 * @return {{modelValue: string, label: string, error: string, disabled: boolean}} The props for the control.
		 * @spec openspec/changes/edit-ticket-selects-in-words/specs/request-management/spec.md#requirement-edit-ticket-picks-category-and-required-skill-by-their-words-req-ets-001
		 */
		control() {
			return {
				modelValue: this.modelValue,
				label: this.field?.label || this.defaultLabel,
				error: this.error,
				disabled: this.disabled,
				inputId: this.field?.key ? `cn-form-${this.field.key}` : undefined,
				labelOutside: this.boardLook,
			}
		},

		/**
		 * In the board look the form draws the field's label above the control
		 * and points it at `cn-form-<key>`, so the control draws none of its own.
		 *
		 * @return {boolean} Whether the app runs in the board look.
		 * @spec openspec/changes/edit-ticket-selects-in-words/specs/request-management/spec.md#requirement-edit-ticket-picks-category-and-required-skill-by-their-words-req-ets-001
		 */
		boardLook() {
			const look = this.cnLook && typeof this.cnLook === 'object' && 'value' in this.cnLook ? this.cnLook.value : this.cnLook
			return look === 'board'
		},
	},
}
