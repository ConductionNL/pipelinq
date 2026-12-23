<!--
  - SPDX-License-Identifier: EUPL-1.2
  - SPDX-FileCopyrightText: 2026 Conduction B.V.
  -
  - PipelineStageFields is the Pipeline + Stage picker pair of the lead and
  - request forms. The stage picker stays disabled until a pipeline is chosen.
  - The parent owns both values (pipelineStageMixin) and what a pipeline change
  - does to the stage; this component only shows and emits.
  -->
<template>
	<div class="form-group" :data-testid="`${testidPrefix}-pipeline`">
		<label>{{ t('pipelinq', 'Pipeline') }}{{ required ? ' *' : '' }}</label>
		<NcSelect
			:modelValue="pipeline"
			:options="pipelineOptions"
			:aria-label-combobox="t('pipelinq', 'Pipeline')"
			labelOutside
			:clearable="true"
			label="label"
			:reduce="(o) => o.value"
			:placeholder="t('pipelinq', 'Select pipeline')"
			@update:modelValue="(v) => $emit('update:pipeline', v)" />
		<p v-if="error" class="field-error" role="alert">
			{{ error }}
		</p>
	</div>
	<div class="form-group" :data-testid="`${testidPrefix}-stage`">
		<label>{{ t('pipelinq', 'Stage') }}</label>
		<NcSelect
			:modelValue="stage"
			:options="stageOptions"
			:aria-label-combobox="t('pipelinq', 'Stage')"
			labelOutside
			:clearable="true"
			:disabled="!pipeline"
			:placeholder="
				pipeline
					? t('pipelinq', 'Select stage')
					: t('pipelinq', 'Select pipeline first')
			"
			@update:modelValue="(v) => $emit('update:stage', v)" />
	</div>
</template>

<script>
import { NcSelect } from '@nextcloud/vue'

export default {
	name: 'PipelineStageFields',
	components: {
		NcSelect,
	},

	props: {
		/**
		 * The chosen pipeline id, or null.
		 */
		pipeline: {
			type: String,
			default: null,
		},

		/**
		 * The chosen stage, or null.
		 */
		stage: {
			type: String,
			default: null,
		},

		/**
		 * The pipelines as `{ value, label }`.
		 */
		pipelineOptions: {
			type: Array,
			default: () => [],
		},

		/**
		 * The stages of the chosen pipeline.
		 */
		stageOptions: {
			type: Array,
			default: () => [],
		},

		/**
		 * Marks the pipeline label as required.
		 */
		required: {
			type: Boolean,
			default: false,
		},

		/**
		 * The pipeline error to show under its picker; empty shows none.
		 */
		error: {
			type: String,
			default: '',
		},

		/**
		 * Prefix of the two fields' data-testid (`<prefix>-pipeline`, `<prefix>-stage`).
		 */
		testidPrefix: {
			type: String,
			default: 'form',
		},
	},

	emits: ['update:pipeline', 'update:stage'],
}
</script>
