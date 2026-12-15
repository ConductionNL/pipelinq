<!--
  - SPDX-License-Identifier: EUPL-1.2
  - SPDX-FileCopyrightText: 2026 Conduction B.V.
-->
<script>
import { h } from 'vue'
import OptionListField from './OptionListField.vue'
import fieldWidgetMixin from '../../mixins/fieldWidgetMixin.js'
import {
	fetchPipeline,
	firstOpenStage,
	pipelineIdOf,
	stageOptions,
} from '../../services/pipelineStages.js'

/**
 * A ticket's stage on the edit form, picked by name from the stages of the
 * pipeline the form has chosen (board PqEditTicket, Fase). The ticket stores
 * the stage's name, and its order goes with it (`stageOrder`). Without a
 * pipeline, or one without stages, it stays the free-text field it was.
 *
 * @spec openspec/specs/request-management/spec.md#requirement-edit-ticket-picks-the-stage-from-the-chosen-pipeline-req-ets-002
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
		 * @spec openspec/specs/request-management/spec.md#requirement-edit-ticket-picks-the-stage-from-the-chosen-pipeline-req-ets-002
		 */
		defaultLabel() {
			return t('pipelinq', 'Stage')
		},

		/**
		 * @return {string} The id of the pipeline the form has chosen.
		 * @spec openspec/specs/request-management/spec.md#requirement-edit-ticket-picks-the-stage-from-the-chosen-pipeline-req-ets-002
		 */
		pipelineId() {
			return pipelineIdOf(this.formData?.pipeline)
		},
	},

	watch: {
		pipelineId: {
			immediate: true,
			/**
			 * Read the chosen pipeline's stages; a later answer wins. A pipeline
			 * the form picks after it opened puts the record on its first open
			 * stage (pipeline scenario 41).
			 *
			 * @param {string} id The pipeline's id.
			 * @param {string|undefined} previousId The pipeline before, undefined when the form opens.
			 * @spec openspec/specs/request-management/spec.md#requirement-edit-ticket-picks-the-stage-from-the-chosen-pipeline-req-ets-002
			 */
			async handler(id, previousId) {
				const pipeline = id ? await fetchPipeline(id) : null
				if (id !== this.pipelineId) {
					return
				}
				this.stages = stageOptions(pipeline)
				if (id && previousId !== undefined) {
					this.placeOnFirstOpenStage(pipeline)
				}
			},
		},
	},

	methods: {
		/**
		 * A newly chosen pipeline puts the record on its first stage that is
		 * not closed, so it lands in a column of the new board instead of
		 * keeping a stage name the pipeline does not have.
		 *
		 * @param {object|null} pipeline The chosen pipeline.
		 * @spec openspec/specs/pipeline/spec.md
		 */
		placeOnFirstOpenStage(pipeline) {
			const firstOpen = firstOpenStage(pipeline)
			if (firstOpen !== null) {
				this.pick(firstOpen)
			}
		},

		/**
		 * Write the stage, and its order beside it.
		 *
		 * @param {string} value The stage's name.
		 * @spec openspec/specs/request-management/spec.md#requirement-edit-ticket-picks-the-stage-from-the-chosen-pipeline-req-ets-002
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
	 * @spec openspec/specs/request-management/spec.md#requirement-edit-ticket-picks-the-stage-from-the-chosen-pipeline-req-ets-002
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
