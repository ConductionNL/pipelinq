import { defineSettingsTagsStore } from './settingsTags.js'

/**
 * The lead sources of the settings: fetch, add, rename and remove.
 *
 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-store/tasks.md#task-28
 */
export const useLeadSourcesStore = defineSettingsTagsStore({
	id: 'leadSources',
	path: 'lead-sources',
	what: 'lead sources',
	noun: 'source',
	names: 'sourceNames',
	actions: {
		fetch: 'fetchSources',
		add: 'addSource',
		remove: 'removeSource',
		rename: 'renameSource',
	},
})
