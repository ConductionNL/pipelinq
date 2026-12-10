<!--
  - SPDX-License-Identifier: EUPL-1.2
  - SPDX-FileCopyrightText: 2026 Conduction B.V.
-->
<script>
import { h } from 'vue'
import OptionListField from './OptionListField.vue'
import fieldWidgetMixin from '../../mixins/fieldWidgetMixin.js'
import { fetchPipeline, pipelineIdOf, stageOptions } from '../../services/pipelineStages.js'

/**
 * A ticket's stage on the edit form, picked by name from the stages of the
 * pipeline the form has chosen (board PqEditTicket, Fase). The ticket stores
 * the stage's name, and its order goes with it (`stageOrder`). Without a
 * pipeline, or one without stages, it stays the free-text field it was.
 *
 * @spec openspec/changes/edit-ticket-selects-in-words/specs/request-management/spec.md#requirement-edit-ticket-picks-the-stage-from-the-chosen-pipeline-req-ets-002
 */
export default {
	name: 'PipelineStageField',

	mixins: [fieldWidgetMixin],

	props: {
		/** Every answer of the form; the stages follow its `pipeline`. */
		formData: { type: Object, default: () => ({}) },
	},

	emits: ['update:modelValue', 'setField'],

	data() {
		return { stages: [] }
	},

	computed: {
		/**
		 * @return {string} The label when the field gives none.
		 * @spec openspec/changes/edit-ticket-selects-in-words/specs/request-management/spec.md#requirement-edit-ticket-picks-the-stage-from-the-chosen-pipeline-req-ets-002
		 */
		defaultLabel() {
			return t('pipelinq', 'Stage')
		},

		/**
		 * @return {string} The id of the pipeline the form has chosen.
		 * @spec openspec/changes/edit-ticket-selects-in-words/specs/request-management/spec.md#requirement-edit-ticket-picks-the-stage-from-the-chosen-pipeline-req-ets-002
		 */
		pipelineId() {
			return pipelineIdOf(this.formData?.pipeline)
		},
	},

	watch: {
		pipelineId: {
			immediate: true,
			/**
			 * Read the chosen pipeline's stages; a later answer wins.
			 *
			 * @param {string} id The pipeline's id.
			 * @spec openspec/changes/edit-ticket-selects-in-words/specs/request-management/spec.md#requirement-edit-ticket-picks-the-stage-from-the-chosen-pipeline-req-ets-002
			 */
			async handler(id) {
				const stages = id ? stageOptions(await fetchPipeline(id)) : []
				if (id === this.pipelineId) {
					this.stages = stages
				}
			},
		},
	},

	methods: {
		/**
		 * Write the stage, and its order beside it.
		 *
		 * @param {string} value The stage's name.
		 * @spec openspec/changes/edit-ticket-selects-in-words/specs/request-management/spec.md#requirement-edit-ticket-picks-the-stage-from-the-chosen-pipeline-req-ets-002
		 */
		pick(value) {
			this.$emit('update:modelValue', value)
			const stage = this.stages.find((option) => option.value === value)
			if (stage) {
				this.$emit('setField', { key: 'stageOrder', value: stage.order })
			}
		},
	},

	/**
	 * @return {object} The OptionListField for this field.
	 * @spec openspec/changes/edit-ticket-selects-in-words/specs/request-management/spec.md#requirement-edit-ticket-picks-the-stage-from-the-chosen-pipeline-req-ets-002
	 */
	render() {
		return h(OptionListField, {
			...this.control,
			choices: this.stages.map(({ value, label }) => ({ value, label })),
			'onUpdate:modelValue': (value) => this.pick(value),
		})
	},
}
</script>
