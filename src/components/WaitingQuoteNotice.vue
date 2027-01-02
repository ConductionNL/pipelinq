<!--
  - SPDX-License-Identifier: EUPL-1.2
  - SPDX-FileCopyrightText: 2026 Conduction B.V.
  -
  - WaitingQuoteNotice is the line the waiting-quote modals (Send for signing,
  - Send reminder) show before there is a quote to send: still loading, or the
  - lead has no sent quote that waits for the client.
  -->
<template>
	<p v-if="loading">
		{{ t('pipelinq', 'Loading the quote') }}
	</p>
	<p v-else :data-testid="`${testidPrefix}-no-quote`">
		{{ t('pipelinq', 'This lead has no sent quote that waits for the client.') }}
	</p>
</template>

<script>
import { translate as t } from '@nextcloud/l10n'

export default {
	name: 'WaitingQuoteNotice',

	props: {
		/** Whether the quote is still being read. */
		loading: { type: Boolean, default: false },
		/** Prefix of the no-quote line's data-testid: `<prefix>-no-quote`. */
		testidPrefix: { type: String, required: true },
	},

	methods: {
		t,
	},
}
</script>
