// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * What a registered form-field component gets from nextcloud-vue's form
 * (`modelValue`, `field`, `error`, `disabled`) and hands on to the control
 * that draws it, with the label the field gives or the component's own
 * (`defaultLabel`). Writes back with `update:modelValue`.
 *
 * @spec openspec/changes/edit-ticket-selects-in-words/specs/request-management/spec.md#requirement-edit-ticket-picks-category-and-required-skill-by-their-words-req-ets-001
 */
export default {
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
			return { modelValue: this.modelValue, label: this.field?.label || this.defaultLabel, error: this.error, disabled: this.disabled }
		},
	},
}
