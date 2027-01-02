import { defineStore } from 'pinia'
import {
	addSettingsTag,
	loadSettingsTags,
	removeSettingsTag,
	renameSettingsTag,
	settingsTagsUrl,
} from './settingsTags.js'

const API_BASE = settingsTagsUrl('request-channels')

export const useRequestChannelsStore = defineStore('requestChannels', {
	state: () => ({
		tags: [],
		loading: false,
		error: null,
	}),
	getters: {
		channelNames: (state) => state.tags.map((t) => t.name),
	},
	actions: {
		/**
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-store/tasks.md#task-40
		 */
		async fetchChannels() {
			await loadSettingsTags(this, { url: API_BASE, what: 'request channels' })
		},

		/**
		 * Create a request channel.
		 *
		 * @param {string} name The channel name to add.
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-store/tasks.md#task-39
		 */
		async addChannel(name) {
			return addSettingsTag(this, API_BASE, { name, noun: 'channel' })
		},

		/**
		 * @param {string} id Identifier of the request channel.
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-store/tasks.md#task-41
		 */
		async removeChannel(id) {
			await removeSettingsTag(this, API_BASE, { id, noun: 'channel' })
		},

		/**
		 * @param {string} id Identifier of the request channel.
		 * @param {string} name The new name.
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-store/tasks.md#task-42
		 */
		async renameChannel(id, name) {
			return renameSettingsTag(this, API_BASE, { id, name, noun: 'channel' })
		},
	},
})
