<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- Copyright (C) 2026 Conduction B.V. -->
<!-- @spec openspec/specs/mobile-experience/spec.md#requirement-numbers-addresses-and-mail-are-links-req-mob-001 -->
<!-- @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-36.1 -->
<template>
	<ul
		v-if="links.length"
		class="contact-links"
		:class="{ 'contact-links--buttons': variant === 'buttons' }"
		data-testid="contact-links">
		<li v-for="link in links" :key="link.kind" class="contact-links__item">
			<a
				class="contact-links__link"
				:class="{ button: variant === 'buttons' }"
				:href="link.href"
				:title="variant === 'buttons' ? link.value : null"
				:data-testid="'contact-link-' + link.kind">
				<component
					:is="link.icon"
					:size="variant === 'buttons' ? 16 : 20"
					class="contact-links__icon" />
				<span v-if="variant === 'buttons'" class="contact-links__label">{{
					link.buttonLabel
				}}</span>
				<span v-else class="contact-links__text">
					<span class="contact-links__label">{{ link.label }}</span>
					<span class="contact-links__value">{{ link.value }}</span>
				</span>
			</a>
			<CtiClickToDialButton
				v-if="link.kind === 'phone'"
				:targetNumber="link.href.slice('tel:'.length)"
				:showNumber="false" />
		</li>
	</ul>
</template>

<script>
import EmailOutline from 'vue-material-design-icons/EmailOutline.vue'
import MapMarkerOutline from 'vue-material-design-icons/MapMarkerOutline.vue'
import PhoneOutline from 'vue-material-design-icons/PhoneOutline.vue'
import CtiClickToDialButton from './CtiClickToDialButton.vue'
import { mailtoHref, mapHref, telHref } from '../services/contactLinks.js'

/**
 * Call, mail and directions links for a client or contact, shown at the
 * top of the detail page so they are one tap away on a phone. Each link
 * keeps the value as the user typed it; only the target is normalised.
 * A value that cannot be a link (no digits, not an address) is left out.
 * Beside the number sits the click-to-dial button, shown only when the
 * agent can place a call through the telephony platform.
 *
 * @spec openspec/specs/mobile-experience/spec.md#requirement-numbers-addresses-and-mail-are-links-req-mob-001
 */
export default {
	name: 'ContactLinks',

	components: { CtiClickToDialButton },

	props: {
		/** Phone number as typed. */
		phone: {
			type: String,
			default: '',
		},

		/** Mail address as typed. */
		email: {
			type: String,
			default: '',
		},

		/** Postal address as typed. */
		address: {
			type: String,
			default: '',
		},

		/**
		 * `buttons` draws each link as an outlined button with a verb (Call
		 * them, Email them, Directions) and the value as its tooltip, as the
		 * client page's contact strip draws them (PqCustomer).
		 */
		variant: {
			type: String,
			default: 'links',
		},
	},

	computed: {
		/**
		 * @return {Array<{kind: string, href: string, label: string, value: string, icon: object}>}
		 * @spec openspec/specs/mobile-experience/spec.md#requirement-numbers-addresses-and-mail-are-links-req-mob-001
		 */
		links() {
			const out = []
			const tel = telHref(this.phone)
			if (tel) {
				out.push({
					kind: 'phone',
					href: tel,
					label: t('pipelinq', 'Call'),
					buttonLabel: t('pipelinq', 'Call them'),
					value: this.phone,
					icon: PhoneOutline,
				})
			}
			const mail = mailtoHref(this.email)
			if (mail) {
				out.push({
					kind: 'email',
					href: mail,
					label: t('pipelinq', 'Mail'),
					buttonLabel: t('pipelinq', 'Email them'),
					value: this.email,
					icon: EmailOutline,
				})
			}
			const map = mapHref(this.address)
			if (map) {
				out.push({
					kind: 'address',
					href: map,
					label: t('pipelinq', 'Directions'),
					buttonLabel: t('pipelinq', 'Directions'),
					value: this.address,
					icon: MapMarkerOutline,
				})
			}
			return out
		},
	},
}
</script>

<style scoped>
.contact-links__item {
	display: flex;
	align-items: center;
	gap: 4px;
}

.contact-links--buttons {
	display: flex;
	flex-wrap: wrap;
	gap: 8px;
	margin: 0;
	padding: 0;
}

/* `button` is the class the theme's link rules leave out, so a link drawn
   as a button keeps this ink and no underline. */
.contact-links--buttons .contact-links__link {
	display: inline-flex;
	align-items: center;
	gap: 8px;
	box-sizing: border-box;
	height: 38px;
	min-height: 0;
	margin: 0;
	padding: 0 14px;
	border: 1px solid var(--color-border-maxcontrast);
	border-radius: var(--border-radius-element, 8px);
	background: var(--color-main-background);
	color: var(--color-main-text);
	font-size: 14px;
	font-weight: 600;
	text-decoration: none;
}

.contact-links {
	display: flex;
	flex-wrap: wrap;
	gap: 8px;
	margin: 0 0 12px;
	padding: 0;
	list-style: none;
}

.contact-links li {
	min-width: 0;
	max-width: 100%;
}

.contact-links__link {
	display: inline-flex;
	align-items: center;
	gap: 8px;
	min-height: 44px;
	max-width: 100%;
	padding: 4px 12px;
	border: 1px solid var(--color-border-dark);
	border-radius: var(--border-radius-large);
	color: var(--color-main-text);
	text-decoration: none;
}

.contact-links__link:hover,
.contact-links__link:focus-visible {
	background: var(--color-background-hover);
}

.contact-links__link:focus-visible {
	outline: 2px solid var(--color-main-text);
	outline-offset: 2px;
}

.contact-links__text {
	display: flex;
	flex-direction: column;
	min-width: 0;
}

.contact-links__label {
	font-weight: 600;
}

.contact-links__value {
	overflow-wrap: anywhere;
	color: var(--color-text-maxcontrast);
}
</style>
