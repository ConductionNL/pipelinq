/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * useLiveDetailObject — live updates for the object a detail page shows
 * (or-object-{uuid} via the nc-vue liveUpdatesPlugin, default-on since
 * beta.212). Events are refetch hints: the plugin re-runs
 * fetchObject(objectType, id) into the same store cache the page renders
 * from. Re-scopes on id change, releases on unmount, skips the create
 * archetype (id "new") and waits until the object type is registered.
 *
 * @spec openspec/specs/realtime-updates-ui/spec.md
 */

import { useObjectSubscription } from '@conduction/nextcloud-vue'
import { computed } from 'vue'
import { useObjectStore } from '../store/modules/object.js'

/**
 * Subscribe a detail page to its object's live updates.
 *
 * @param {object} props The page's props; `props.id` is the object id or "new".
 * @param {{objectType: string, registryKey: string}} type The store object type
 *   and its key in objectTypeRegistry.
 * @return {object} Empty: the subscription is side-effect only.
 * @spec openspec/specs/realtime-updates-ui/spec.md
 */
export function useLiveDetailObject(props, type) {
	const objectStore = useObjectStore()
	const liveObjectId = computed(() =>
		props.id && props.id !== 'new' ? props.id : null,
	)
	useObjectSubscription(objectStore, type.objectType, liveObjectId, {
		enabled: computed(() =>
			Boolean(
				liveObjectId.value
				&& objectStore.objectTypeRegistry?.[type.registryKey],
			),
		),
	})
	return {}
}
