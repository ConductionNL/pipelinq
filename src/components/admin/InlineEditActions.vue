<!--
  - SPDX-License-Identifier: EUPL-1.2
  - SPDX-FileCopyrightText: 2026 Conduction B.V.
-->
<template>
	<div class="edit-actions">
		<NcButton @click="$emit('cancel')">
			{{ t('pipelinq', 'Cancel') }}
		</NcButton>
		<NcButton variant="primary" @click="$emit('save')">
			{{ t('pipelinq', 'Save') }}
		</NcButton>
	</div>
</template>

<script>
import { NcButton } from '@nextcloud/vue'

/**
 * The Cancel and Save buttons under the form of a row that is edited in place.
 *
 * @spec openspec/specs/admin-settings/spec.md
 */
export default {
	name: 'InlineEditActions',
	components: { NcButton },

	emits: ['cancel', 'save'],
}
</script>
