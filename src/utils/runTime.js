// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

import { getLanguage } from '@nextcloud/l10n'

/**
 * A run time as the settings sections show it: the date and time in the
 * user's language, or the value as it came when it is not a date.
 *
 * @param {string} value An ISO 8601 date and time.
 * @return {string} The time to show.
 */
export function formatRunTime(value) {
	const when = new Date(value)
	return Number.isNaN(when.getTime())
		? value
		: when.toLocaleString(getLanguage(), {
				dateStyle: 'medium',
				timeStyle: 'short',
			})
}
