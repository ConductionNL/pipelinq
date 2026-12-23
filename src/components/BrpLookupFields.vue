<!--
  - SPDX-License-Identifier: EUPL-1.2
  - SPDX-FileCopyrightText: 2026 Conduction B.V.
  -
  - BrpLookupFields is the BSN, reason and purpose-binding trio of the BRP
  - lookup dialogs (the identity check in a call and the new request dialog's
  - lookup). The parent owns the three values and the lookup itself; this
  - component only shows them and emits update:<field>.
  -->
<template>
	<label class="brp-lookup-fields__field">
		<span class="brp-lookup-fields__label">{{ t('pipelinq', 'BSN') }}</span>
		<input
			:value="bsn"
			type="text"
			inputmode="numeric"
			maxlength="9"
			autocomplete="off"
			:data-testid="`${testidPrefix}-bsn`"
			@input="$emit('update:bsn', $event.target.value)" />
	</label>
	<label class="brp-lookup-fields__field">
		<span class="brp-lookup-fields__label">{{ t('pipelinq', 'Reason') }}</span>
		<select
			:value="verzoekreden"
			:data-testid="`${testidPrefix}-reason`"
			@change="$emit('update:verzoekreden', $event.target.value)">
			<option
				v-for="option in reasons"
				:key="option.value"
				:value="option.value">
				{{ option.label }}
			</option>
		</select>
	</label>
	<label class="brp-lookup-fields__field">
		<span class="brp-lookup-fields__label">{{
			t('pipelinq', 'Purpose binding')
		}}</span>
		<select
			:value="purposeBinding"
			:data-testid="`${testidPrefix}-binding`"
			@change="$emit('update:purposeBinding', $event.target.value)">
			<option
				v-for="option in bindings"
				:key="option.value"
				:value="option.value">
				{{ option.label }}
			</option>
		</select>
	</label>
</template>

<script>
import { translate as t } from '@nextcloud/l10n'

/** The reason a lookup starts with. */
export const DEFAULT_REASON = 'Reguliere verzoekbehandeling'

/** The purpose binding a lookup starts with. */
export const DEFAULT_BINDING = 'Publieke taak — Wet BRP art. 3.3'

export default {
	name: 'BrpLookupFields',

	props: {
		/** The BSN typed so far. */
		bsn: { type: String, default: '' },
		/** The chosen reason (verzoekreden), by its BRP value. */
		verzoekreden: { type: String, default: DEFAULT_REASON },
		/** The chosen purpose binding, by its BRP value. */
		purposeBinding: { type: String, default: DEFAULT_BINDING },
		/** Prefix of the fields' data-testid: `<prefix>-bsn|reason|binding`. */
		testidPrefix: { type: String, default: 'brp-lookup' },
	},

	emits: ['update:bsn', 'update:verzoekreden', 'update:purposeBinding'],

	computed: {
		/**
		 * The reasons for a lookup, as the BRP panel offers them.
		 *
		 * @return {Array<{value: string, label: string}>}
		 * @spec openspec/specs/brp-lookup/spec.md#requirement-a-brp-lookup-can-verify-a-clients-identity
		 */
		reasons() {
			return [
				{
					value: DEFAULT_REASON,
					label: t('pipelinq', 'Regular request handling'),
				},
				{
					value: 'Behandeling AVG-inzageverzoek art. 15',
					label: t('pipelinq', 'Handling GDPR access request art. 15'),
				},
				{ value: 'Overig', label: t('pipelinq', 'Other') },
			]
		},

		/**
		 * The purpose bindings, as the BRP panel offers them.
		 *
		 * @return {Array<{value: string, label: string}>}
		 * @spec openspec/specs/brp-lookup/spec.md#requirement-a-brp-lookup-can-verify-a-clients-identity
		 */
		bindings() {
			return [
				{
					value: DEFAULT_BINDING,
					label: t('pipelinq', 'Public task: Wet BRP art. 3.3'),
				},
				{
					value: 'AVG art. 6 lid 1 sub e',
					label: t('pipelinq', 'GDPR art. 6(1)(e) (public task)'),
				},
				{ value: 'Overig', label: t('pipelinq', 'Other') },
			]
		},
	},

	methods: {
		t,
	},
}
</script>

<style scoped>
.brp-lookup-fields__field {
	display: flex;
	flex-direction: column;
	gap: 6px;
}

.brp-lookup-fields__label {
	font-size: 14px;
	font-weight: 600;
}
</style>
