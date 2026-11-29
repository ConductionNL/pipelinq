<!--
  - SPDX-License-Identifier: EUPL-1.2
  - SPDX-FileCopyrightText: 2026 Conduction B.V.
-->
<template>
	<!-- Board PqIntegrations: the connections this app declares, as
	     integriq checks them. Until the library draws them here, the
	     tab opens the in-app list scoped to this app. -->
	<CnConnectionsPanel
		app="pipelinq"
		appName="Pipelinq"
		:addUrl="integriqUrl"
		:kinds="connectionKinds"
		data-testid="pipelinq-connections" />
</template>

<script>
import { CnConnectionsPanel } from '@conduction/nextcloud-vue'
import { generateUrl } from '@nextcloud/router'
import { INTEGRIQ_CONNECTIONS_PATH } from '../../../services/connectionRegistry.js'

/** The kind and icon of each connection Pipelinq declares, by key. */
const SOCIAL = { kind: 'Social network', icon: 'ShareVariant' }
const CONNECTION_KINDS = {
	cti: { kind: 'Telephony', icon: 'Headset' },
	'social-mastodon': SOCIAL,
	'social-bluesky': SOCIAL,
	'social-linkedin': SOCIAL,
	'social-x': SOCIAL,
	'social-facebook': SOCIAL,
	'social-instagram': SOCIAL,
	'social-threads': SOCIAL,
	berichtenbox: { kind: 'Messages', icon: 'EmailOutline' },
	'mail-provider': { kind: 'Mail', icon: 'EmailFastOutline' },
	matomo: { kind: 'Web analytics', icon: 'ChartLine' },
}

/**
 * The Integraties tab of the admin page (board PqIntegrations): the
 * connections lib/Settings/connections.json declares, as integriq checks them.
 *
 * @spec openspec/changes/archive/2026-11-29-admin-tab-components/specs/admin-settings/spec.md#requirement-the-admin-page-splits-into-tabs
 */
export default {
	name: 'PipelinqAdminIntegrationsTab',
	components: { CnConnectionsPanel },

	computed: {
		/**
		 * Where Add integration and Open integriq go: integriq's connections, scoped to this app.
		 *
		 * @return {string}
		 * @spec openspec/changes/archive/2026-11-24-admin-settings-tabs/specs/admin-settings/spec.md#requirement-the-admin-page-splits-into-tabs
		 */
		integriqUrl() {
			return generateUrl(INTEGRIQ_CONNECTIONS_PATH)
		},

		/**
		 * The kind and icon of each connection lib/Settings/connections.json
		 * declares, which integriq's declaration shape cannot carry.
		 *
		 * @return {object} By connection key.
		 * @spec openspec/changes/archive/2026-11-24-admin-settings-tabs/specs/admin-settings/spec.md#requirement-the-admin-page-splits-into-tabs
		 */
		connectionKinds() {
			return CONNECTION_KINDS
		},
	},
}
</script>
