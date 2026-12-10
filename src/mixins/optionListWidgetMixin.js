// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

import { h } from 'vue'
import OptionListField from '../components/fields/OptionListField.vue'
import fieldWidgetMixin from './fieldWidgetMixin.js'

/**
 * A registered form-field component drawn as one OptionListField: the
 * component gives its `choices` and `defaultLabel`, this draws the control
 * with the form's props (fieldWidgetMixin) and writes back with
 * `update:modelValue`.
 *
 * @spec openspec/changes/edit-ticket-selects-in-words/specs/request-management/spec.md#requirement-edit-ticket-picks-category-and-required-skill-by-their-words-req-ets-001
 */
export default {
	mixins: [fieldWidgetMixin],

	/**
	 * @return {object} The OptionListField for this field.
	 * @spec openspec/changes/edit-ticket-selects-in-words/specs/request-management/spec.md#requirement-edit-ticket-picks-category-and-required-skill-by-their-words-req-ets-001
	 */
	render() {
		return h(OptionListField, {
			...this.control,
			choices: this.choices,
			'onUpdate:modelValue': (value) => this.$emit('update:modelValue', value),
		})
	},
}
