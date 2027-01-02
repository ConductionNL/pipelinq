<!--
  - SPDX-License-Identifier: EUPL-1.2
  - SPDX-FileCopyrightText: 2026 Conduction B.V.
  -
  - A sub-head inside a settings card: a 17px title and its line, the actions
  - at the end of the row, as the board draws Providers, Send budgets and
  - Templates on the messaging settings.
  -->
<template>
	<div class="settings-sub-head">
		<div class="settings-sub-head__text">
			<h3>{{ heading }}</h3>
			<p v-if="description">
				{{ description }}
			</p>
		</div>
		<span class="settings-sub-head__actions">
			<!-- @slot The buttons at the end of the row. -->
			<slot />
		</span>
	</div>
</template>

<script>
/**
 * The title, its line and the action buttons above a list in a settings card.
 *
 * @spec openspec/changes/archive/2026-07-06-outbound-messaging-provider-wiring/tasks.md#task-4.1
 */
export default {
	name: 'SettingsSubHead',

	props: {
		/** The title of the list below. */
		heading: {
			type: String,
			required: true,
		},

		/** The line under the title; none when empty. */
		description: {
			type: String,
			default: '',
		},
	},
}
</script>

<style scoped>
.settings-sub-head {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	justify-content: space-between;
	gap: 12px 16px;
}

.settings-sub-head__text {
	flex: 1 1 420px;
	min-width: 0;
}

.settings-sub-head__text h3 {
	margin: 0;
	font-size: 17px;
	font-weight: 700;
}

.settings-sub-head__text p {
	margin: 4px 0 0;
	color: var(--color-text-maxcontrast);
}

.settings-sub-head__actions {
	display: inline-flex;
	flex-wrap: wrap;
	gap: 8px;
}
</style>
