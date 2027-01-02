// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

import { useSettingsStore } from '../store/modules/settings.js'

/**
 * What an admin section that keeps a list in one app setting shares when it
 * saves: the busy and error state around one `saveSettings` call, and the
 * `saved` event once the server has kept the value. The host has `saving` and
 * `error` in its data (see adminEditListMixin) and declares `emits: ['saved']`.
 *
 * @spec exclude save plumbing shared by the admin list sections, no behaviour of its own.
 */
export default {
	methods: {
		/**
		 * Save one setting value and tell the page.
		 *
		 * @param {object} save What to save.
		 * @param {string} save.key The app configuration key.
		 * @param {string} save.value The serialised list.
		 * @param {string} save.failedText The line shown when it could not be saved.
		 * @param {Function} save.onSaved Called after the server kept the value, before `saved` is emitted.
		 * @return {Promise<boolean>} Whether it was saved.
		 */
		async persistListSetting({ key, value, failedText, onSaved }) {
			this.saving = true
			this.error = ''
			try {
				const settingsStore = useSettingsStore()
				const config = await settingsStore.saveSettings({ [key]: value })
				if (!config) {
					throw new Error(settingsStore.error || '')
				}
				onSaved()
				this.$emit('saved', { [key]: value })
				return true
			} catch {
				this.error = failedText
				return false
			} finally {
				this.saving = false
			}
		},
	},
}
