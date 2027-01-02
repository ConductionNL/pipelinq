<!--
  - SPDX-License-Identifier: EUPL-1.2
  - SPDX-FileCopyrightText: 2026 Conduction B.V.
  -
  - LeadSignalsSection is the lead page's Signalen card (board
  - zuidwaard/PqLead): what the adviser should know before the next contact.
  - A sent quote the client opened but did not accept and an open question
  - from the client in the portal are derived; the lead's own `signals` follow.
  - Without any line the card is not drawn.
  -
  - @spec openspec/specs/lead-management/spec.md#requirement-the-lead-page-shows-signals-before-the-next-contact-req-lead-signals-001
  -->
<template>
	<CnDetailCard
		v-if="lines.length > 0"
		:title="t('pipelinq', 'Signals')"
		data-testid="lead-signals">
		<ul class="lead-signals">
			<li
				v-for="(line, index) in lines"
				:key="index"
				class="lead-signals__line"
				data-testid="lead-signal">
				<span
					class="lead-signals__dot"
					:class="[`lead-signals__dot--${line.tone}`]"
					aria-hidden="true" />
				<span>{{ line.text }}</span>
			</li>
		</ul>
	</CnDetailCard>
</template>

<script>
import { CnDetailCard } from '@conduction/nextcloud-vue'
import { getCanonicalLocale } from '@nextcloud/l10n'
import { fetchSignalSources, signalLines } from '../services/leadSignals.js'

export default {
	name: 'LeadSignalsSection',
	components: { CnDetailCard },

	props: {
		/** The lead's id. */
		leadId: {
			type: String,
			default: '',
		},

		/** The lead's own signal lines (`signals`). */
		signals: {
			type: Array,
			default: () => [],
		},

		/** The customer portal's name for the quote line, such as "Mijn Zuidwaard"; empty says "by the client". */
		portalName: {
			type: String,
			default: '',
		},
	},

	data() {
		return {
			quote: null,
			question: null,
		}
	},

	computed: {
		/**
		 * @return {Array<{text: string, tone: string}>} The card's lines.
		 */
		lines() {
			return signalLines({
				quote: this.quote,
				question: this.question,
				signals: this.signals,
				portalName: this.portalName,
				t: (text, vars) => t('pipelinq', text, vars),
				locale: getCanonicalLocale(),
			})
		},
	},

	watch: {
		leadId: {
			immediate: true,
			handler() {
				this.load()
			},
		},
	},

	methods: {
		/** Read the quote and the portal question the derived lines need; a failed read leaves them out. */
		async load() {
			if (!this.leadId) {
				return
			}
			try {
				const { quote, question } = await fetchSignalSources(this.leadId)
				this.quote = quote
				this.question = question
			} catch {
				this.quote = null
				this.question = null
			}
		},
	},
}
</script>

<style scoped>
.lead-signals {
	display: flex;
	flex-direction: column;
	gap: 8px;
	margin: 0;
	padding: 0;
	list-style: none;
	line-height: 1.4;
}

.lead-signals__line {
	display: flex;
	gap: 10px;
	align-items: flex-start;
}

.lead-signals__dot {
	flex: 0 0 auto;
	width: 8px;
	height: 8px;
	margin-top: 6px;
	border-radius: 50%;
	background: var(--color-primary-element);
}

.lead-signals__dot--success {
	background: var(--color-success-text);
}

.lead-signals__dot--warning {
	background: var(--color-warning-text);
}
</style>
