<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- SPDX-FileCopyrightText: 2026 Conduction B.V. -->
<!--
  DeleteServiceDialog — confirmation prompt for deleting a Service.
  Extracted to its own file per ADR-004 (modal-isolation).
  @spec openspec/changes/archive/2026-06-14-appointment-booking-11-admin-ui/tasks.md
-->
<template>
	<CnDialog
		width="confirm"
		:name="t('pipelinq', 'Delete service')"
		@closing="$emit('cancel')">
		<p>
			{{
				t(
					'pipelinq',
					'Are you sure you want to delete "{name}"? Future bookings using this service will be left orphaned.',
					{ name },
				)
			}}
		</p>
		<template #actions>
			<NcButton @click="$emit('cancel')">
				{{ t('pipelinq', 'Cancel') }}
			</NcButton>
			<NcButton variant="error" @click="$emit('confirm')">
				{{ t('pipelinq', 'Delete') }}
			</NcButton>
		</template>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import { NcButton } from '@nextcloud/vue'

export default {
	name: 'DeleteServiceDialog',
	components: { NcButton, CnDialog },
	props: {
		name: { type: String, default: '' },
	},

	emits: ['confirm', 'cancel'],
}
</script>
