// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * What the report sections share: the colour of each contact channel, and
 * a mixin that reads a setting from the section's workspace and loads the
 * section on mount and whenever its period changes.
 */

import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'

/** The colour of each contact channel; an unknown channel is grey. */
export const CHANNEL_COLORS = {
	telefoon: '#4c84db',
	email: '#f5a623',
	balie: '#7ed321',
	chat: '#9b59b6',
	social: '#e74c3c',
	brief: '#1abc9c',
	unknown: '#95a5a6',
}

/**
 * @param {string} channel The channel.
 * @return {string} Its colour.
 */
export function channelColor(channel) {
	return CHANNEL_COLORS[channel] ?? CHANNEL_COLORS.unknown
}

/**
 * A channel's name in the reader's language; a channel the app does not know
 * keeps its own code, so a report never hides one.
 *
 * @param {string} channel The channel code the report answered.
 * @return {string} Its name.
 */
export function channelLabel(channel) {
	const labels = {
		telefoon: t('pipelinq', 'Phone'),
		email: t('pipelinq', 'Email'),
		balie: t('pipelinq', 'Front desk'),
		chat: t('pipelinq', 'Chat'),
		social: t('pipelinq', 'Social media'),
		brief: t('pipelinq', 'Letter'),
		letter: t('pipelinq', 'Letter'),
		post: t('pipelinq', 'Letter'),
		sms: t('pipelinq', 'SMS'),
		whatsapp: t('pipelinq', 'WhatsApp'),
		web: t('pipelinq', 'Web form'),
		website: t('pipelinq', 'Web form'),
		'web-form': t('pipelinq', 'Web form'),
		webformulier: t('pipelinq', 'Web form'),
		portal: t('pipelinq', 'Online'),
		social_media: t('pipelinq', 'Social media'),
		visit: t('pipelinq', 'Visit'),
		unknown: t('pipelinq', 'Unknown'),
	}
	return labels[channel] ?? channel
}

/**
 * The host defines `effectivePeriod` and `fetchData()`.
 */
export const reportSectionMixin = {
	inject: {
		cnSectionContext: { default: null },
	},

	watch: {
		effectivePeriod() {
			this.fetchData()
		},
	},

	mounted() {
		this.fetchData()
	},

	methods: {
		/**
		 * A setting from the section's workspace (`@workspace`), or a fallback.
		 *
		 * @param {string} key The setting, such as `period`.
		 * @param {string} fallback The value without one.
		 * @return {string} The value.
		 */
		fromWorkspace(key, fallback) {
			const ctx = this.cnSectionContext && this.cnSectionContext.workspace
			return (ctx && ctx[key]) || fallback
		},

		/**
		 * Read one rapportage endpoint for the section's period.
		 *
		 * @param {string} path The endpoint under `/api/rapportage/`, such as `channels`.
		 * @param {object} params Parameters beside the period, such as a granularity.
		 * @return {Promise<object>} The response body.
		 */
		async reportData(path, params = {}) {
			const { data } = await axios.get(
				generateUrl('/apps/pipelinq/api/rapportage/' + path),
				{
					params: { period: this.effectivePeriod, ...params },
				},
			)
			return data
		},

		/**
		 * Fill one data property with what `read` resolves to, showing the
		 * spinner meanwhile; a failure leaves the property an empty list.
		 *
		 * @param {string} key The data property to fill.
		 * @param {function(): Promise<Array<object>|object>} read Resolves to the new value.
		 * @param {Array<object>|object} onFailure What the property holds when the read fails.
		 * @return {Promise<void>}
		 */
		async loadInto(key, read, onFailure = []) {
			this.loading = true
			try {
				this[key] = await read()
			} catch {
				this[key] = onFailure
			} finally {
				this.loading = false
			}
		},
	},
}
