<template>
	<ConfirmDialog
		:name="t('pipelinq', 'Delete pipeline')"
		:confirmLabel="t('pipelinq', 'Delete')"
		@cancel="$emit('cancel')"
		@confirm="$emit('confirm')">
		<p>
			{{
				t('pipelinq', 'Are you sure you want to delete "{title}"?', {
					title: pipeline.title,
				})
			}}
		</p>
		<p v-if="affectedCount > 0" class="delete-warning">
			{{
				n(
					'pipelinq',
					'{count} lead or request is on this pipeline. It will be removed from the pipeline but not deleted.',
					'{count} leads/requests are on this pipeline. They will be removed from the pipeline but not deleted.',
					affectedCount,
					{ count: affectedCount },
				)
			}}
		</p>
		<p
			v-if="pipeline.stages && pipeline.stages.length > 0"
			class="delete-warning">
			{{
				n(
					'pipelinq',
					'This pipeline has {count} stage. All stage configuration will be lost.',
					'This pipeline has {count} stages. All stage configuration will be lost.',
					pipeline.stages.length,
					{ count: pipeline.stages.length },
				)
			}}
		</p>
	</ConfirmDialog>
</template>

<script>
import ConfirmDialog from './ConfirmDialog.vue'

export default {
	name: 'DeletePipelineDialog',
	components: { ConfirmDialog },

	props: {
		/**
		 * The pipeline pending deletion.
		 */
		pipeline: {
			type: Object,
			required: true,
		},

		/**
		 * Number of leads/requests currently on the pipeline.
		 */
		affectedCount: {
			type: Number,
			default: 0,
		},
	},

	emits: ['cancel', 'confirm'],
}
</script>
