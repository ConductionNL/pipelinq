<!--
SPDX-License-Identifier: EUPL-1.2
SPDX-FileCopyrightText: 2026 Conduction B.V.
-->
<template>
	<div
		v-if="visible"
		class="portal-session-warning"
		role="alert"
		aria-live="polite">
		<span>{{
			n(
				'pipelinq',
				'Your session expires in {seconds} second.',
				'Your session expires in {seconds} seconds.',
				seconds,
				{ seconds },
			)
		}}</span>
		<button class="portal-button-link" @click="logout">
			{{ t('pipelinq', 'Log out') }}
		</button>
		<button class="portal-button-primary" @click="extend">
			{{ t('pipelinq', 'Extend session') }}
		</button>
	</div>
</template>

<script>
import {
	clearToken,
	getExpiry,
	getToken,
	portalApi,
	setToken,
} from '../portalApi.js'

const WARN_AT_SECONDS = 60

export default {
	name: 'PortalSessionWarning',
	data() {
		return { seconds: WARN_AT_SECONDS, visible: false, timer: null }
	},

	mounted() {
		this.timer = window.setInterval(this.tick, 1000)
	},

	beforeUnmount() {
		if (this.timer) {
			window.clearInterval(this.timer)
		}
	},

	methods: {
		/**
		 * Warn a minute before the session lapses and sign out when it has.
		 * An unknown expiry (none stored) is not a lapsed one: the guard
		 * treats it as signed in, so the timer must not sign the client out.
		 *
		 * @return {void}
		 * @spec openspec/specs/customer-portal/spec.md#requirement-a-client-logs-in-to-the-portal-with-an-account-of-their-own
		 */
		tick() {
			if (!getToken() || getExpiry() === 0) {
				this.visible = false
				return
			}
			const remaining = Math.round((getExpiry() - Date.now()) / 1000)
			if (remaining <= 0) {
				this.expire()
				return
			}
			if (remaining <= WARN_AT_SECONDS) {
				this.visible = true
				this.seconds = remaining
			} else {
				this.visible = false
			}
		},

		/**
		 * @spec exclude portal session extension has no owning requirement, see
		 *   PortalApp::logout
		 */
		async extend() {
			try {
				const result = await portalApi.extendSession()
				setToken(getToken(), result.expiresAt)
				this.visible = false
			} catch {
				this.expire()
			}
		},

		/**
		 * @spec exclude portal session handling has no owning requirement, see
		 *   PortalApp::logout
		 */
		async logout() {
			try {
				await portalApi.logout()
			} catch {
				// best-effort
			}
			this.expire()
		},

		expire() {
			clearToken()
			this.visible = false
			if (this.$router.currentRoute.value.path !== '/login') {
				this.$router.push('/login')
			}
		},
	},
}
</script>
