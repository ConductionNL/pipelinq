<!--
  - SPDX-License-Identifier: EUPL-1.2
  - SPDX-FileCopyrightText: 2026 Conduction B.V.
-->
<template>
	<OptionListField
		:modelValue="modelValue"
		:choices="choices"
		:label="field.label || t('pipelinq', 'Required skill')"
		:error="error"
		:disabled="disabled"
		@update:modelValue="(value) => $emit('update:modelValue', value)" />
</template>

<script>
import OptionListField from './OptionListField.vue'
import { useSkillsStore } from '../../store/modules/skills.js'

/**
 * The skill a ticket needs, picked from the active skills an admin keeps
 * (board PqEditTicket, Benodigde vaardigheid); the ticket stores the skill's
 * title, as a call's skill tag does.
 *
 * @spec openspec/changes/edit-ticket-selects-in-words/specs/request-management/spec.md#requirement-edit-ticket-picks-category-and-required-skill-by-their-words-req-ets-001
 */
export default {
	name: 'SkillField',
	components: { OptionListField },

	props: {
		modelValue: { type: String, default: '' },
		field: { type: Object, default: () => ({}) },
		error: { type: String, default: '' },
		disabled: { type: Boolean, default: false },
	},

	emits: ['update:modelValue'],

	computed: {
		/**
		 * @return {Array<{value: string, label: string}>} The active skills by title.
		 * @spec openspec/changes/edit-ticket-selects-in-words/specs/request-management/spec.md#requirement-edit-ticket-picks-category-and-required-skill-by-their-words-req-ets-001
		 */
		choices() {
			return useSkillsStore().activeSkills
				.filter((skill) => skill && skill.title)
				.map((skill) => ({ value: String(skill.title), label: String(skill.title) }))
				.sort((a, b) => a.label.localeCompare(b.label))
		},
	},

	/**
	 * Read the skills when the field opens.
	 *
	 * @spec openspec/changes/edit-ticket-selects-in-words/specs/request-management/spec.md#requirement-edit-ticket-picks-category-and-required-skill-by-their-words-req-ets-001
	 */
	mounted() {
		useSkillsStore().fetchSkills()
	},
}
</script>
