import { defineStore } from 'pinia'
import {
	addSettingsTag,
	loadSettingsTags,
	removeSettingsTag,
	renameSettingsTag,
	settingsTagsUrl,
} from './settingsTags.js'

const API_BASE = settingsTagsUrl('lead-sources')

export const useLeadSourcesStore = defineStore('leadSources', {
	state: () => ({
		tags: [],
		loading: false,
		error: null,
	}),
	getters: {
		sourceNames: (state) => state.tags.map((t) => t.name),
	},
	actions: {
		/**
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-store/tasks.md#task-29
		 */
		async fetchSources() {
			await loadSettingsTags(this, { url: API_BASE, what: 'lead sources' })
		},

		/**
		 * Create a lead source.
		 *
		 * @param {string} name The source name to add.
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-store/tasks.md#task-28
		 */
		async addSource(name) {
			return addSettingsTag(this, API_BASE, { name, noun: 'source' })
		},

		/**
		 * @param {string} id Identifier of the lead source.
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-store/tasks.md#task-30
		 */
		async removeSource(id) {
			await removeSettingsTag(this, API_BASE, { id, noun: 'source' })
		},

		/**
		 * @param {string} id Identifier of the lead source.
		 * @param {string} name The new name.
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-store/tasks.md#task-31
		 */
		async renameSource(id, name) {
			return renameSettingsTag(this, API_BASE, { id, name, noun: 'source' })
		},
	},
})
