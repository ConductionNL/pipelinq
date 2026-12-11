// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * Display labels for the stored request channel tags.
 *
 * The admin's Request channels card (board PqAdmin, Verzoekkanalen) lists the
 * tags as words: Telefoon, E-mail, Balie. The defaults the app writes
 * (lib/Repair/InitializeSettings.php DEFAULT_REQUEST_CHANNELS) are codes, so
 * they get a translated label here. A name an admin typed is shown as typed.
 * The stored values never change: this only maps them for display.
 *
 * @spec openspec/specs/admin-settings/spec.md
 */

import { translate as t } from '@nextcloud/l10n'

/**
 * @return {Record<string, string>} Stored channel value to its label.
 */
function labels() {
	return {
		phone: t('pipelinq', 'Phone'),
		email: t('pipelinq', 'Email'),
		website: t('pipelinq', 'Website'),
		counter: t('pipelinq', 'Front desk'),
		post: t('pipelinq', 'Letter'),
		whatsapp: t('pipelinq', 'WhatsApp'),
		chat: t('pipelinq', 'Chat'),
		social_media: t('pipelinq', 'Social media'),
		portal: t('pipelinq', 'Portal'),
	}
}

/**
 * The display label of a stored request channel tag.
 *
 * @param {string|null|undefined} value The stored tag name.
 * @return {string} The translated label, or the value itself when the app
 *   does not know it (a channel an admin added).
 */
export function requestChannelLabel(value) {
	if (value === null || value === undefined) {
		return ''
	}
	const key = String(value)
	const map = labels()
	return Object.hasOwn(map, key) ? map[key] : key
}
