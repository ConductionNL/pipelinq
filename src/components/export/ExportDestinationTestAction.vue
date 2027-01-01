<!--
  - SPDX-License-Identifier: EUPL-1.2
  - SPDX-FileCopyrightText: 2027 Conduction B.V.
  -
  - The Test connection button of the export destination form page. The page
  - itself is manifest config (type "form"); this is the one action it cannot
  - declare, because it calls the export controller's test endpoint for the
  - destination in the route.
  -->
<template>
	<NcButton
		v-if="destinationId"
		variant="tertiary"
		:disabled="busy"
		@click="testConnection">
		{{ t('pipelinq', 'Test connection') }}
	</NcButton>
</template>

<script>
import { showError, showSuccess } from '@nextcloud/dialogs'
import { NcButton } from '@nextcloud/vue'
import { exportApi } from '../../services/exportApi.js'

export default {
	name: 'ExportDestinationTestAction',
	components: {
		NcButton,
	},

	data() {
		return {
			busy: false,
		}
	},

	computed: {
		/**
		 * The destination in the route; empty on the new-destination page.
		 *
		 * @return {string} The destination UUID, or ''.
		 * @spec openspec/specs/bi-export-and-data-warehouse-sink/spec.md#requirement-destination-configuration-and-validation-req-bie-001
		 */
		destinationId() {
			return this.$route?.params?.id || ''
		},
	},

	methods: {
		/**
		 * Test connectivity to the saved destination.
		 *
		 * @spec openspec/specs/bi-export-and-data-warehouse-sink/spec.md#requirement-destination-configuration-and-validation-req-bie-001
		 */
		async testConnection() {
			this.busy = true
			try {
				const result = await exportApi.testDestination(this.destinationId)
				if (result && result.valid) {
					showSuccess(this.t('pipelinq', 'Connection valid'))
				} else {
					showError(this.t('pipelinq', 'Connection failed'))
				}
			} catch {
				showError(this.t('pipelinq', 'Connection test failed'))
			} finally {
				this.busy = false
			}
		},
	},
}
</script>
