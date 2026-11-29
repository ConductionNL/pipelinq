<!--
  - SPDX-License-Identifier: EUPL-1.2
  - SPDX-FileCopyrightText: 2026 Conduction B.V.
-->
<template>
	<!-- Board PqBeheerKassa. -->
	<!-- Point of Sale configuration. `PaymentSettingsForm` (PSP providers —
	     who processes the money) and `PosTenderTypeList` (tender types — how
	     the customer pays at the register) read as duplicates but are two
	     different things; the labels are what confused them. -->
	<PaymentSettingsForm v-if="isAdmin && isConfigured" />
	<PosTenderTypeManager v-if="isAdmin && isConfigured" />
	<VatRatesSettings v-if="isAdmin" :config="config" />
	<PosRoleManager v-if="isAdmin && isConfigured" />
	<PosStaffManager v-if="isAdmin && isConfigured" />
	<!-- Board PqBeheerKassa: the refund limit below which a till user
	     completes a refund without a manager (pos-refund-limit). -->
	<CnSettingsFieldsSection
		v-if="isAdmin"
		v-bind="sections.posRefunds"
		appId="pipelinq"
		@saved="onSectionSaved" />

	<!-- The till's customer lookup is a page of its own in the app. -->
	<NcSettingsSection
		v-if="isAdmin && isConfigured"
		class="cn-settings-section--wide"
		:name="t('pipelinq', 'Customer lookup at the till')"
		:description="
			t(
				'pipelinq',
				'Search fields, how far back the purchase history goes and consents for the till.',
			)
		">
		<a :href="posCustomerLookupUrl" class="pos-lookup-link">
			{{ t('pipelinq', 'Open customer lookup at the till') }}
		</a>
	</NcSettingsSection>
</template>

<script>
import { CnSettingsFieldsSection } from '@conduction/nextcloud-vue'
import { NcSettingsSection } from '@nextcloud/vue'
import PaymentSettingsForm from '../PaymentSettingsForm.vue'
import PosRoleManager from '../PosRoleManager.vue'
import PosStaffManager from '../PosStaffManager.vue'
import PosTenderTypeManager from '../PosTenderTypeManager.vue'
import VatRatesSettings from '../VatRatesSettings.vue'
import adminSections from '../adminSections.json'

/**
 * The Kassa tab of the admin page (board PqBeheerKassa): payment providers,
 * tender types, VAT rates, till roles and staff, the refund limit and the
 * link to the till's customer lookup.
 *
 * @spec openspec/changes/archive/2026-11-29-admin-tab-components/specs/admin-settings/spec.md#requirement-the-admin-page-splits-into-tabs
 */
export default {
	name: 'PipelinqAdminPosTab',
	components: {
		CnSettingsFieldsSection,
		NcSettingsSection,
		PaymentSettingsForm,
		PosRoleManager,
		PosStaffManager,
		PosTenderTypeManager,
		VatRatesSettings,
	},

	inheritAttrs: false,

	props: {
		/** The app configuration the page read. */
		config: { type: Object, required: true },
		/** Whether the viewer is an administrator. */
		isAdmin: { type: Boolean, default: false },
		/** Whether a register is mapped. */
		isConfigured: { type: Boolean, default: false },
	},

	emits: ['sectionSaved'],

	data() {
		return { sections: adminSections }
	},

	computed: {
		/**
		 * The tab that holds the till's customer lookup settings, as a fragment
		 * the shell follows.
		 *
		 * @return {string}
		 * @spec openspec/changes/archive/2026-11-29-admin-tab-in-fragment/specs/admin-settings/spec.md#requirement-the-admin-page-splits-into-tabs
		 */
		posCustomerLookupUrl() {
			return '#pos-lookup'
		},
	},

	methods: {
		/**
		 * Hand what a declared section saved to the page, so the other
		 * sections do not write an older value back.
		 *
		 * @param {object} sent What the section sent, by setting key.
		 * @spec openspec/specs/admin-settings/spec.md#requirement-the-admin-forms-are-declared-sections
		 */
		onSectionSaved(sent) {
			this.$emit('sectionSaved', sent)
		},
	},
}
</script>

<style scoped>
.pos-lookup-link {
	color: var(--color-primary-element);
	text-decoration: underline;
}
</style>
