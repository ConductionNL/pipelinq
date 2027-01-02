<!--
  - SPDX-License-Identifier: EUPL-1.2
  - SPDX-FileCopyrightText: 2026 Conduction B.V.
  -
  - HeaderDownloadActions is the Download button and the Buildiq edit button in
  - the header of a report page (search queries, send performance). Download is
  - disabled while there is nothing to download. The page owns the download;
  - this only emits.
  -->
<template>
	<NcButton
		variant="secondary"
		:disabled="disabled"
		:data-testid="testid || null"
		@click="$emit('download')">
		<template #icon>
			<Download :size="18" />
		</template>
		{{ t('pipelinq', 'Download') }}
	</NcButton>
	<CnBuildiqEditButton />
</template>

<script>
import { CnBuildiqEditButton } from '@conduction/nextcloud-vue'
import { NcButton } from '@nextcloud/vue'
import Download from 'vue-material-design-icons/Download.vue'

export default {
	name: 'HeaderDownloadActions',
	components: {
		CnBuildiqEditButton,
		Download,
		NcButton,
	},

	props: {
		/**
		 * True while there is nothing to download.
		 */
		disabled: {
			type: Boolean,
			default: false,
		},

		/**
		 * data-testid of the Download button.
		 */
		testid: {
			type: String,
			default: '',
		},
	},

	emits: ['download'],
}
</script>
