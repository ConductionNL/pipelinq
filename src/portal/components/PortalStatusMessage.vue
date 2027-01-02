<!--
  - SPDX-License-Identifier: EUPL-1.2
  - SPDX-FileCopyrightText: 2027 Conduction B.V.
  -
  - The confirmation a portal form shows after it did what was asked,
  - announced politely to screen readers. Nothing when there is no message.
  -->
<template>
	<p
		v-if="message"
		role="status"
		aria-live="polite"
		class="portal-success">
		{{ message }}
	</p>
</template>

<script>
export default {
	name: 'PortalStatusMessage',

	props: {
		/** The confirmation to show, or '' for none. */
		message: {
			type: String,
			default: '',
		},
	},
}
</script>
