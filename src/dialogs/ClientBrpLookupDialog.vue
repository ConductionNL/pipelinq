<!--
SPDX-License-Identifier: EUPL-1.2
Copyright (C) 2026 Conduction B.V.

Look a caller up in the BRP from the new request dialog (board PqNewRequest,
"Opzoeken in de BRP"). The handler gives the BSN, the reason and the purpose
binding the law asks for; POST /api/brp/lookup checks the handler's BRP access,
asks the BRP and writes the audit record. The found person is handed to the
form, which selects or creates the client from the name and address. The BSN
is sent once and kept nowhere.

@spec openspec/changes/request-dialog-client-lookups/specs/request-management/spec.md#requirement-the-new-request-dialog-finds-the-client-or-looks-them-up
-->
<template>
	<CnDialog
		:name="t('pipelinq', 'Look up in the BRP')"
		:subtitle="t('pipelinq', 'Find the caller in the population register')"
		width="form"
		data-testid="client-brp-lookup-dialog"
		@closing="$emit('close')">
		<form class="client-brp" @submit.prevent="lookUp">
			<BrpLookupFields
				v-model:bsn="bsn"
				v-model:verzoekreden="verzoekreden"
				v-model:purposeBinding="purposeBinding"
				testidPrefix="client-brp" />
			<p v-if="error" class="client-brp__error" role="alert">
				{{ error }}
			</p>
		</form>
		<template #actions>
			<NcButton data-testid="client-brp-cancel" @click="$emit('close')">
				{{ t('pipelinq', 'Cancel') }}
			</NcButton>
			<NcButton
				variant="primary"
				:disabled="busy || !validBsn"
				data-testid="client-brp-lookup"
				@click="lookUp">
				{{ t('pipelinq', 'Look up in the BRP') }}
			</NcButton>
		</template>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import axios from '@nextcloud/axios'
import { translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import { NcButton } from '@nextcloud/vue'
import BrpLookupFields, {
	DEFAULT_BINDING,
	DEFAULT_REASON,
} from '../components/BrpLookupFields.vue'

/**
 * Why the BRP found nobody: its own message, else a plain one.
 *
 * @param {object|null} data The BRP's answer.
 * @return {string} The message.
 */
function notFoundMessage(data) {
	return data?.errorMessage || t('pipelinq', 'The BRP did not find this person.')
}

/**
 * Why the BRP could not be asked: the server's message, else a plain one.
 *
 * @param {object} err A caught axios error.
 * @return {string} The message.
 */
function failureMessage(err) {
	const data = err?.response?.data || {}
	return (
		data.errorMessage
		|| data.error
		|| t('pipelinq', 'The BRP could not be asked. Try again.')
	)
}

export default {
	name: 'ClientBrpLookupDialog',
	components: { BrpLookupFields, CnDialog, NcButton },

	props: {
		/** An axios-like client; the specs pass a fake. */
		http: {
			type: [Object, Function],
			default: () => axios,
		},
	},

	emits: ['close', 'found'],

	data() {
		return {
			bsn: '',
			verzoekreden: DEFAULT_REASON,
			purposeBinding: DEFAULT_BINDING,
			busy: false,
			error: '',
		}
	},

	computed: {
		/**
		 * @return {boolean} Whether the BSN has nine digits.
		 * @spec openspec/changes/request-dialog-client-lookups/specs/request-management/spec.md#requirement-the-new-request-dialog-finds-the-client-or-looks-them-up
		 */
		validBsn() {
			return /^\d{9}$/.test(this.bsn)
		},
	},

	methods: {
		t,

		/**
		 * Ask the BRP and hand the found person to the form.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/request-dialog-client-lookups/specs/request-management/spec.md#requirement-the-new-request-dialog-finds-the-client-or-looks-them-up
		 */
		async lookUp() {
			if (this.busy || !this.validBsn) {
				return
			}
			this.busy = true
			this.error = ''
			try {
				const { data } = await this.http.post(
					generateUrl('/apps/pipelinq/api/brp/lookup'),
					{
						bsn: this.bsn,
						verzoekreden: this.verzoekreden,
						purposeBinding: this.purposeBinding,
					},
				)
				this.bsn = ''
				const person = data?.persoon
				if (!person || typeof person !== 'object') {
					this.error = notFoundMessage(data)
					return
				}
				this.$emit('found', person)
			} catch (err) {
				this.error = failureMessage(err)
			} finally {
				this.busy = false
			}
		},
	},
}
</script>

<style scoped>
.client-brp {
	display: flex;
	flex-direction: column;
	gap: 16px;
}

.client-brp__error {
	margin: 0;
	color: var(--color-text-error, var(--color-error-text));
}
</style>
