<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- SPDX-FileCopyrightText: 2026 Conduction B.V. -->
<!--
  KccAgentPanel: the contact-centre agent panel, open during a call beside
  the workspace (board PqIncomingCall, section "Gesprekspaneel"). It shows
  who is on the line and their open items in pipelinq and the other apps.

  A custom page because its data is the agent's own call from the call
  mirror (GET /api/kcc/agent-panel), which no user may read as register
  objects; no declarative page type reads that endpoint.

  @spec openspec/specs/kcc-agent-panel/spec.md#requirement-the-panel-shows-the-caller-and-their-open-items
-->
<template>
	<div class="kcc-agent-panel">
		<section
			class="kcc-agent-panel__card"
			:aria-label="t('pipelinq', 'Call panel')">
			<h2 class="kcc-agent-panel__title">
				{{ t('pipelinq', 'Call panel') }}
			</h2>
			<span class="kcc-agent-panel__muted">{{
				t('pipelinq', 'during the call, next to the workspace')
			}}</span>

			<NcLoadingIcon v-if="loading" />
			<p v-else-if="loadError" class="kcc-agent-panel__error" role="alert">
				{{ t('pipelinq', 'The call panel could not be loaded.') }}
			</p>
			<p
				v-else-if="!enabled"
				class="kcc-agent-panel__muted"
				data-test="panel-off">
				{{
					t(
						'pipelinq',
						'Calls are not mirrored on this instance, so there is no call to show.',
					)
				}}
			</p>
			<p
				v-else-if="!call"
				class="kcc-agent-panel__muted"
				data-test="panel-no-call">
				{{
					t(
						'pipelinq',
						'No active call. The panel shows the next call as soon as it rings.',
					)
				}}
			</p>
			<template v-else>
				<div class="kcc-agent-panel__caller" :data-call="call.callId">
					<router-link
						v-if="caller && caller.to"
						:to="caller.to"
						class="kcc-agent-panel__name"
						data-test="caller-name">
						{{ caller.name }}
					</router-link>
					<strong
						v-else
						class="kcc-agent-panel__name"
						data-test="caller-name">
						{{ callerName }}
					</strong>
					<span class="kcc-agent-panel__muted" data-test="caller-line">{{
						callerLine
					}}</span>
				</div>

				<h3 class="kcc-agent-panel__subtitle">
					{{ t('pipelinq', 'Open items') }}
				</h3>
				<ul
					v-if="items.length > 0"
					class="kcc-agent-panel__items"
					data-test="items">
					<li
						v-for="item in items"
						:key="item.key"
						class="kcc-agent-panel__item"
						:data-kind="item.kind">
						<span
							class="kcc-agent-panel__badge"
							:class="['kcc-agent-panel__badge--' + item.kind]"
							>{{ kindLabel(item.kind) }}</span
						>
						<router-link
							v-if="item.to"
							:to="item.to"
							class="kcc-agent-panel__item-title">
							{{ item.title }}
						</router-link>
						<a
							v-else-if="item.href"
							:href="item.href"
							class="kcc-agent-panel__item-title"
							>{{ item.title }}</a
						>
						<span v-else class="kcc-agent-panel__item-title">{{
							item.title
						}}</span>
						<span class="kcc-agent-panel__muted">{{ item.source }}</span>
					</li>
				</ul>
				<p v-else class="kcc-agent-panel__muted" data-test="no-items">
					{{ t('pipelinq', 'No open items for this caller.') }}
				</p>
			</template>
		</section>
	</div>
</template>

<script>
import { translate as t } from '@nextcloud/l10n'
import { NcLoadingIcon } from '@nextcloud/vue'
import { agentPanel, callerOf, panelItems } from '../../services/agentPanelApi.js'
import { focusedCallId } from '../../services/agentPanelLink.js'

/** How often the panel asks again: the call mirror has no live events an agent may read. */
export const PANEL_POLL_MS = 5000

export default {
	name: 'KccAgentPanel',
	components: { NcLoadingIcon },

	data() {
		return {
			answer: null,
			loading: true,
			loadError: false,
			pollTimer: null,
		}
	},

	computed: {
		enabled() {
			return Boolean(this.answer && this.answer.enabled === true)
		},

		call() {
			return this.answer && this.answer.call ? this.answer.call : null
		},

		caller() {
			return callerOf(this.call)
		},

		items() {
			return panelItems(this.call)
		},

		callerName() {
			if (!this.caller) {
				return t('pipelinq', 'Unknown caller')
			}
			if (this.caller.several) {
				return t('pipelinq', 'Several clients or contacts have this number')
			}
			return this.caller.name
		},

		callerLine() {
			if (!this.call) {
				return ''
			}
			const number = this.call.fromNumber || t('pipelinq', 'Number withheld')
			const type = this.caller ? this.caller.type : ''
			if (type === 'client') {
				return t('pipelinq', 'Client · {number}', { number })
			}
			if (type === 'contact') {
				return t('pipelinq', 'Contact · {number}', { number })
			}
			return number
		},

		focus() {
			const query = this.$route && this.$route.query ? this.$route.query : {}
			if (typeof query.callId === 'string') {
				return focusedCallId(new URLSearchParams({ callId: query.callId }))
			}
			return focusedCallId(window.location.search)
		},
	},

	watch: {
		focus() {
			this.refresh()
		},
	},

	async mounted() {
		await this.refresh()
		this.loading = false
		this.pollTimer = setInterval(() => this.refresh(), PANEL_POLL_MS)
	},

	beforeUnmount() {
		clearInterval(this.pollTimer)
		this.pollTimer = null
	},

	methods: {
		t,

		/**
		 * Ask for the agent's calls again. A failed poll keeps what is shown
		 * and only reports when nothing was ever loaded.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/kcc-agent-panel/spec.md#requirement-the-panel-shows-the-caller-and-their-open-items
		 */
		async refresh() {
			try {
				this.answer = await agentPanel(this.focus)
				this.loadError = false
			} catch {
				this.loadError = this.answer === null
			}
		},

		kindLabel(kind) {
			if (kind === 'ticket') {
				return t('pipelinq', 'Ticket')
			}
			if (kind === 'case') {
				return t('pipelinq', 'Case')
			}
			return t('pipelinq', 'Elsewhere')
		},
	},
}
</script>

<style scoped>
.kcc-agent-panel {
	padding: 16px 24px;
	max-width: 640px;
}

.kcc-agent-panel__card {
	display: flex;
	flex-direction: column;
	gap: 8px;
	padding: 20px 22px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large);
	background: var(--color-main-background);
}

.kcc-agent-panel__title {
	margin: 0;
	font-size: 17px;
	font-weight: 700;
}

.kcc-agent-panel__subtitle {
	margin: 8px 0 0;
	font-size: 14px;
	font-weight: 600;
}

.kcc-agent-panel__muted {
	color: var(--color-text-maxcontrast);
	font-size: 14px;
}

.kcc-agent-panel__error {
	color: var(--color-error-text);
}

.kcc-agent-panel__caller {
	display: flex;
	flex-direction: column;
	gap: 2px;
}

.kcc-agent-panel__name {
	font-size: 16px;
	font-weight: 700;
}

.kcc-agent-panel__items {
	list-style: none;
	margin: 0;
	padding: 0;
	display: flex;
	flex-direction: column;
	font-size: 14px;
}

.kcc-agent-panel__item {
	display: flex;
	flex-wrap: wrap;
	gap: 6px 12px;
	align-items: center;
	padding: 8px 0;
	border-top: 1px solid var(--color-border);
}

.kcc-agent-panel__item-title {
	flex: 1 1 160px;
}

.kcc-agent-panel__badge {
	display: inline-block;
	padding: 2px 8px;
	border-radius: var(--border-radius-pill);
	font-size: 12px;
	font-weight: 700;
	background: var(--color-primary-element-light);
	color: var(--color-primary-element-light-text);
}

.kcc-agent-panel__badge--case {
	background: var(--color-background-dark);
	color: var(--color-main-text);
}
</style>
