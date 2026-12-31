<!--
  - SPDX-License-Identifier: EUPL-1.2
  - SPDX-FileCopyrightText: 2026 Conduction B.V.
  -
  - BrpDoelbindingModal collects the verzoekreden, doelbinding (wettelijke grondslag),
  - and an optional aanvullende toelichting before a BRP lookup may proceed.
  - Compliance: REQ-BSN-002 (lookup requires doelbinding).
  -
  - @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md
  - @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-002
  -->
<template>
	<CnDialog
		width="form"
		:name="t('pipelinq', 'Request purpose limitation')"
		size="normal"
		@closing="$emit('close')">
		<form class="brp-doelbinding" @submit.prevent="submit">
			<NcSelect
				v-model="form.verzoekreden"
				:options="reasonOptions"
				:inputLabel="t('pipelinq', 'Request reason')"
				:placeholder="t('pipelinq', 'Choose a request reason')"
				:reduce="(o) => o.value"
				label="label"
				required />
			<NcSelect
				v-model="form.purposeBinding"
				:options="bindingOptions"
				:inputLabel="t('pipelinq', 'Purpose limitation / legal basis')"
				:placeholder="t('pipelinq', 'Choose a legal basis')"
				:reduce="(o) => o.value"
				label="label"
				required />
			<NcTextArea
				v-model="form.toelichting"
				:label="t('pipelinq', 'Additional notes')"
				:placeholder="
					t('pipelinq', 'Optional: at least 20 characters recommended')
				"
				rows="3" />
			<NcCheckboxRadioSwitch v-model="form.vogScreening" type="checkbox">
				{{ t('pipelinq', 'VOG screening (extra Justis flag)') }}
			</NcCheckboxRadioSwitch>
		</form>
		<template #actions>
			<NcButton @click="$emit('close')">
				{{ t('pipelinq', 'Cancel') }}
			</NcButton>
			<NcButton variant="primary" :disabled="!valid" @click="submit">
				{{ t('pipelinq', 'Retrieve') }}
			</NcButton>
		</template>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import {
	NcButton,
	NcCheckboxRadioSwitch,
	NcSelect,
	NcTextArea,
} from '@nextcloud/vue'

const VOG_REASON = 'VOG-screening'
const VOG_PURPOSE = 'VOG-screening — Wet Justitiele Gegevens art. 9'

export default {
	name: 'BrpDoelbindingModal',
	components: {
		NcButton,
		CnDialog,
		NcSelect,
		NcTextArea,
		NcCheckboxRadioSwitch,
	},

	emits: ['close', 'submit'],
	data() {
		return {
			form: {
				verzoekreden: '',
				purposeBinding: '',
				toelichting: '',
				vogScreening: false,
			},
		}
	},

	computed: {
		/**
		 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md
		 */
		reasonOptions() {
			return [
				{
					value: 'Behandeling AVG-inzageverzoek art. 15',
					label: this.t(
						'pipelinq',
						'Handling GDPR access request art. 15',
					),
				},
				{
					value: 'Behandeling AVG-verwijderverzoek art. 17',
					label: this.t(
						'pipelinq',
						'Handling GDPR erasure request art. 17',
					),
				},
				{
					value: 'VOG-screening',
					label: this.t('pipelinq', 'VOG screening'),
				},
				{
					value: 'Reguliere verzoekbehandeling',
					label: this.t('pipelinq', 'Regular request handling'),
				},
				{ value: 'Overig', label: this.t('pipelinq', 'Other') },
			]
		},

		/**
		 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md
		 */
		legalBindingOptions() {
			return [
				{
					value: 'Publieke taak — Wet BRP art. 3.3',
					label: this.t('pipelinq', 'Public task: Wet BRP art. 3.3'),
				},
				{
					value: 'AVG art. 6 lid 1 sub e',
					label: this.t('pipelinq', 'GDPR art. 6(1)(e) (public task)'),
				},
			]
		},

		/**
		 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md
		 */
		vogBindingOption() {
			return {
				value: VOG_PURPOSE,
				label: this.t(
					'pipelinq',
					'VOG screening: Wet justitiële gegevens art. 9',
				),
			}
		},

		/**
		 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md
		 */
		bindingOptions() {
			return [
				...this.legalBindingOptions,
				{
					value: 'Rechtmatig belang',
					label: this.t('pipelinq', 'Legitimate interest'),
				},
				this.vogBindingOption,
				{ value: 'Overig', label: this.t('pipelinq', 'Other') },
			]
		},

		/**
		 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md
		 */
		valid() {
			return (
				Boolean(this.form.verzoekreden) && Boolean(this.form.purposeBinding)
			)
		},
	},

	watch: {
		/**
		 * A VOG reason fills the statutory purpose and the Justis flag; leaving it drops the flag
		 * and the VOG purpose, but keeps a purpose the employee chose.
		 *
		 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#scenario-vog-verwerking-gemarkeerd-req-bsn-007-01
		 * @param {string} reason The chosen request reason.
		 * @param {string} previous The reason before.
		 * @return {void}
		 */
		'form.verzoekreden': function (reason, previous) {
			if (reason === VOG_REASON) {
				this.form.purposeBinding = VOG_PURPOSE
				this.form.vogScreening = true
				return
			}

			if (previous === VOG_REASON) {
				this.form.vogScreening = false
				if (this.form.purposeBinding === VOG_PURPOSE) {
					this.form.purposeBinding = ''
				}
			}
		},
	},

	methods: {
		/**
		 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md
		 */
		submit() {
			if (!this.valid) return
			const reden =
				this.form.toelichting && this.form.toelichting.length >= 20
					? `${this.form.verzoekreden} — ${this.form.toelichting}`
					: this.form.verzoekreden
			this.$emit('submit', {
				verzoekreden: reden,
				purposeBinding: this.form.purposeBinding,
				basis: this.form.purposeBinding,
				vogScreening: this.form.vogScreening,
			})
		},
	},
}
</script>

<style scoped>
.brp-doelbinding {
	display: flex;
	flex-direction: column;
	gap: var(--default-grid-baseline, 8px);
	padding: var(--default-grid-baseline, 8px) 0;
}
</style>
