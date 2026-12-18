<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- SPDX-FileCopyrightText: 2026 Conduction B.V. -->
<!--
  PortalAccountDialog: give a contact a portal account on their client's
  portal, or send the invitation again (client-portal-account). Opened from
  the contacts list on the client page.

  Staff never see a password: portaliq mails the contact a link to set their
  own. The dialog shows the account's state (none, invited, active) and the
  one action that fits it.

  @spec openspec/changes/client-portal-account/specs/client-detail/spec.md#requirement-a-clerk-gives-a-contact-a-portal-account-from-the-client-page-req-cpa-002
-->
<template>
	<CnDialog
		width="confirm"
		:name="t('pipelinq', 'Portal account')"
		@closing="$emit('close')">
		<p v-if="loading" class="portal-account-dialog__text">
			{{ t('pipelinq', 'Checking the portal account…') }}
		</p>
		<template v-else>
			<p
				class="portal-account-dialog__text"
				data-testid="portal-account-state">
				{{ stateText }}
			</p>
			<p
				v-if="message"
				class="portal-account-dialog__message"
				:class="{ 'portal-account-dialog__message--error': !ok }"
				role="status">
				{{ message }}
			</p>
		</template>
		<template #actions>
			<NcButton data-testid="portal-account-close" @click="$emit('close')">
				{{ t('pipelinq', 'Close') }}
			</NcButton>
			<NcButton
				v-if="canCreate"
				variant="primary"
				data-testid="portal-account-create"
				:disabled="busy"
				@click="create">
				{{ t('pipelinq', 'Create portal account') }}
			</NcButton>
			<NcButton
				v-if="canResend"
				variant="primary"
				data-testid="portal-account-resend"
				:disabled="busy"
				@click="resend">
				{{ t('pipelinq', 'Send invitation again') }}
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
import { createPortalAccountActions } from '../services/portalAccountActions.js'
import { clientPortal, portalSlug } from '../services/portalAccountGate.js'

export default {
	name: 'PortalAccountDialog',
	components: { NcButton, CnDialog },
	props: {
		/** The contact's object id. */
		contactId: { type: String, default: '' },
		/** The contact's e-mail address; it becomes the login name. */
		email: { type: String, default: '' },
		/** The client's portal slug (`client.portal`). */
		portal: { type: String, default: '' },
		/** The client's id: its portal is read when `portal` did not resolve. */
		clientId: { type: String, default: '' },
	},

	emits: ['close'],

	data() {
		return {
			loading: true,
			slug: portalSlug(this.portal),
			busy: false,
			available: false,
			state: 'none',
			message: '',
			ok: true,
		}
	},

	computed: {
		actions() {
			return createPortalAccountActions({
				get: (url, config) => axios.get(url, config),
				post: (url, body) => axios.post(url, body),
				generateUrl,
				translate: (text, vars) => t('pipelinq', text, vars),
			})
		},

		canCreate() {
			return (
				!this.loading
				&& this.available
				&& this.state === 'none'
				&& this.email !== ''
			)
		},

		canResend() {
			return !this.loading && this.available && this.state === 'invited'
		},

		stateText() {
			if (this.slug === '') {
				return t('pipelinq', 'This client has no portal.')
			}
			if (!this.available) {
				return t(
					'pipelinq',
					'You cannot give portal accounts for this portal.',
				)
			}
			if (this.email === '') {
				return t('pipelinq', 'This contact has no e-mail address.')
			}
			if (this.state === 'active') {
				return t(
					'pipelinq',
					'{email} signs in to the portal with this address.',
					{ email: this.email },
				)
			}
			if (this.state === 'invited') {
				return t(
					'pipelinq',
					'{email} is invited and has not set a password yet.',
					{ email: this.email },
				)
			}
			return t(
				'pipelinq',
				'{email} gets an e-mail with a link to set a password, then signs in to the portal with this address.',
				{ email: this.email },
			)
		},
	},

	async mounted() {
		if (this.slug === '') {
			this.slug = await clientPortal(
				{ get: (url) => axios.get(url), generateUrl },
				portalSlug(this.clientId),
			)
		}
		const answer = await this.actions.availability(this.slug, this.email)
		this.available = answer.available
		this.state = answer.state
		this.loading = false
	},

	methods: {
		async create() {
			this.busy = true
			const answer = await this.actions.create({
				object: {
					id: this.contactId,
					register: 'pipelinq',
					schema: 'contact',
					email: this.email,
				},
				portal: this.slug,
			})
			this.ok = answer.ok
			this.message = answer.message
			if (answer.ok) {
				this.state = answer.state || 'invited'
			}
			this.busy = false
		},

		async resend() {
			this.busy = true
			const answer = await this.actions.resend(this.slug, this.email)
			this.ok = answer.ok
			this.message = answer.message
			this.busy = false
		},
	},
}
</script>

<style scoped>
.portal-account-dialog__text,
.portal-account-dialog__message {
	margin: 0 0 8px;
}

.portal-account-dialog__message--error {
	color: var(--color-error-text, var(--color-error));
}
</style>
