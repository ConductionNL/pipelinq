<!--
SPDX-License-Identifier: EUPL-1.2
SPDX-FileCopyrightText: 2026 Conduction B.V.
-->
<template>
	<div class="portal-login">
		<h1>{{ t('pipelinq', 'Sign in to the portal') }}</h1>
		<form @submit.prevent="onSubmit">
			<div class="portal-field">
				<label for="portal-email">{{
					t('pipelinq', 'Email address')
				}}</label>
				<input
					id="portal-email"
					v-model="email"
					type="email"
					autocomplete="email"
					required
					:aria-describedby="error ? 'portal-login-error' : null" />
			</div>
			<div class="portal-field">
				<label for="portal-password">{{ t('pipelinq', 'Password') }}</label>
				<input
					id="portal-password"
					v-model="password"
					type="password"
					autocomplete="current-password"
					required />
			</div>
			<div
				v-if="enrolment"
				class="portal-field portal-mfa-enrolment"
				data-testid="portal-mfa-enrolment">
				<p>
					{{
						t(
							'pipelinq',
							'Add this account to your authenticator app with the key below, then enter the code it shows.',
						)
					}}
				</p>
				<p>
					<code data-testid="portal-mfa-secret">{{
						enrolment.secret
					}}</code>
				</p>
				<p>
					<a :href="enrolment.otpauthUri" data-testid="portal-mfa-link">{{
						t('pipelinq', 'Open in your authenticator app')
					}}</a>
				</p>
			</div>
			<div v-if="mfaRequired" class="portal-field">
				<label for="portal-totp">{{
					t('pipelinq', 'Verification code')
				}}</label>
				<input
					id="portal-totp"
					v-model="totpCode"
					type="text"
					inputmode="numeric"
					autocomplete="one-time-code"
					maxlength="6" />
			</div>
			<p
				v-if="error"
				id="portal-login-error"
				role="alert"
				class="portal-error">
				{{ error }}
			</p>
			<button type="submit" :disabled="loading" class="portal-button-primary">
				{{ t('pipelinq', 'Sign in') }}
			</button>
		</form>
		<p>
			<a href="#/password-reset">{{
				t('pipelinq', 'Forgotten your password?')
			}}</a>
		</p>
	</div>
</template>

<script>
import { portalApi, setToken } from '../portalApi.js'

export default {
	name: 'PortalLogin',
	data() {
		return {
			email: '',
			password: '',
			totpCode: '',
			mfaRequired: false,
			enrolment: null,
			error: '',
			loading: false,
		}
	},

	methods: {
		/**
		 * Sign the client in and open their profile, or ask for the second
		 * factor when the tenant requires it.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/customer-portal/spec.md#requirement-a-client-logs-in-to-the-portal-with-an-account-of-their-own
		 */
		async onSubmit() {
			this.error = ''
			this.loading = true
			try {
				const result = await portalApi.login({
					email: this.email,
					password: this.password,
					totpCode: this.totpCode || null,
				})
				if (result.status === 'authenticated' && result.token) {
					setToken(result.token, result.expiresAt)
					this.$router.push('/profile')
					return
				}
				if (result.mfaRequired) {
					this.mfaRequired = true
					// First enrolment: the key to add to an authenticator app
					// comes with the answer, once; the next sign-in sends its code.
					if (result.mfaSecret) {
						this.enrolment = {
							secret: result.mfaSecret,
							otpauthUri: result.otpauthUri || '',
						}
					}
					this.error =
						result.status === 'mfa-enrollment-required'
							? t(
									'pipelinq',
									'Two-factor authentication setup is required.',
								)
							: t('pipelinq', 'Enter your verification code.')
				}
			} catch (e) {
				this.error =
					e.message || t('pipelinq', 'Email or password is incorrect.')
			} finally {
				this.loading = false
			}
		},
	},
}
</script>
