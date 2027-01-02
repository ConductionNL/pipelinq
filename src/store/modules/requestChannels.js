import { defineSettingsTagsStore } from './settingsTags.js'

/**
 * The request channels of the settings: fetch, add, rename and remove.
 *
 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-store/tasks.md#task-39
 */
export const useRequestChannelsStore = defineSettingsTagsStore({
	id: 'requestChannels',
	path: 'request-channels',
	what: 'request channels',
	noun: 'channel',
	names: 'channelNames',
	actions: {
		fetch: 'fetchChannels',
		add: 'addChannel',
		remove: 'removeChannel',
		rename: 'renameChannel',
	},
})
