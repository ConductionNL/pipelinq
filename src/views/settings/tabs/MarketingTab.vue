<!--
  - SPDX-License-Identifier: EUPL-1.2
  - SPDX-FileCopyrightText: 2026 Conduction B.V.
-->
<template>
	<!-- Board PqBeheerMarketing. -->
	<!-- Marketing intelligence (marketing-search-intelligence): the
	     sources the keyword, Matomo and competitor reads leave through,
	     and the relevance switch. No secret is entered here: the Matomo
	     token lives in the credential broker. -->
	<CnSettingsFieldsSection
		v-if="isAdmin"
		id="section-marketing-intel"
		v-bind="sections.marketingIntel"
		appId="pipelinq"
		@saved="onSectionSaved" />

	<!-- Marketing traffic (marketing-campaign-attribution): campaign
	     parameters on blast links, the Portaliq portal, Search Console. -->
	<MarketingTrafficSettings
		v-if="isAdmin"
		:config="config"
		@saved="onMarketingTrafficSaved" />

	<!-- Mail transports and their SPF/DKIM/DMARC check (marketing-mail-transports). -->
	<DeliverabilitySettings v-if="isAdmin && isConfigured" />

	<!-- Mailing list signup embed (marketing-lists-and-double-opt-in) -->
	<MailingListEmbedSettings v-if="isConfigured" />

	<!-- Website chat channels (requests-web-chat-and-bot) -->
	<WebChatSettings v-if="isAdmin && isConfigured" />

	<!-- Prospect Discovery Settings -->
	<ProspectSettings v-if="isConfigured" />

	<!-- BI Export Configuration -->
	<CnSettingsFieldsSection
		v-if="isAdmin"
		v-bind="sections.exportConfiguration"
		appId="pipelinq"
		@saved="onSectionSaved" />

	<!-- The shared label list (shared-label-list): articles, leads and
	     clients pick from it. A rename rewrites the items that carry
	     the label; a delete leaves them as they are. -->
	<CnChipListManager
		v-if="isAdmin && isConfigured"
		register="pipelinq"
		schema="itemLabel"
		:title="t('pipelinq', 'Labels')"
		:description="t('pipelinq', 'The labels people can pick for articles, leads and clients.')"
		:addLabel="t('pipelinq', 'New label')"
		:placeholder="t('pipelinq', 'Enter a name')"
		:submitLabel="t('pipelinq', 'Add')"
		:note="t('pipelinq', 'Double-click a label to rename it. A deleted label stays on the items that already use it.')"
		:renameUrl="labelRenameUrl" />
</template>

<script>
import { CnChipListManager, CnSettingsFieldsSection } from '@conduction/nextcloud-vue'
import { generateUrl } from '@nextcloud/router'
// marketing-mail-transports: transport list + SPF/DKIM/DMARC panel.
import DeliverabilitySettings from '../DeliverabilitySettings.vue'
import MailingListEmbedSettings from '../MailingListEmbedSettings.vue'
import MarketingTrafficSettings from '../MarketingTrafficSettings.vue'
import ProspectSettings from '../ProspectSettings.vue'
import WebChatSettings from '../WebChatSettings.vue'
import adminSections from '../adminSections.json'

/**
 * The Marketing en gegevens tab of the admin page (board PqBeheerMarketing):
 * marketing intelligence and traffic, mail transports, the signup embed,
 * web chat, prospects, the BI export and the shared labels.
 *
 * @spec openspec/changes/archive/2026-11-29-admin-tab-components/specs/admin-settings/spec.md#requirement-the-admin-page-splits-into-tabs
 */
export default {
	name: 'PipelinqAdminMarketingTab',
	components: {
		CnChipListManager,
		CnSettingsFieldsSection,
		DeliverabilitySettings,
		MailingListEmbedSettings,
		MarketingTrafficSettings,
		ProspectSettings,
		WebChatSettings,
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

	emits: ['configChange', 'sectionSaved'],

	data() {
		return { sections: adminSections }
	},

	computed: {
		/**
		 * Where the Labels card sends a rename, so the items follow it.
		 *
		 * @return {string}
		 * @spec openspec/specs/shared-labels/spec.md#requirement-an-administrator-manages-the-labels-on-beheer-marketing
		 */
		labelRenameUrl() {
			// The card fills {id}; generateUrl would escape the braces.
			return `${generateUrl('/apps/pipelinq/api/labels')}/{id}/rename`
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

		/**
		 * Hand what the marketing traffic section saved to the page, so the
		 * other sections do not overwrite it.
		 *
		 * @param {object} updated The updated config returned by the section.
		 * @spec openspec/specs/marketing-campaign-attribution/spec.md#requirement-marketing-traffic-settings
		 */
		onMarketingTrafficSaved(updated) {
			if (updated) {
				this.$emit('configChange', updated)
			}
		},
	},
}
</script>
