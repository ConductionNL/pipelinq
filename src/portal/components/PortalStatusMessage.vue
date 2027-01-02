<!--
  - SPDX-License-Identifier: EUPL-1.2
  - SPDX-FileCopyrightText: 2027 Conduction B.V.
  -
  - The confirmation a portal form shows after it did what was asked,
  - announced politely to screen readers. Nothing when there is no message
  - and no slot content; the default slot replaces the message text (a link).
  -->
<template>
	<p
		v-if="message || $slots.default"
		role="status"
		aria-live="polite"
		class="portal-success">
		<slot>{{ message }}</slot>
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
