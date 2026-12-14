// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * How a ticket came in, as an adverb for a sentence: "by phone", "by e-mail".
 *
 * The stored `channel` mixes the request and the contact-moment vocabularies
 * (phone and telefoon, counter and balie), so both spellings map to one phrase.
 * An unknown channel gives an empty string, so the caller leaves it out.
 *
 * @spec openspec/specs/ticket-detail-page/spec.md#REQ-TDP-001
 */

import { translate as t } from '@nextcloud/l10n'

/**
 * @param {string|null|undefined} channel The stored channel code.
 * @return {string} The translated adverb, or '' when the channel is unknown.
 */
export function channelAdverb(channel) {
	switch (String(channel || '').toLowerCase()) {
		case 'phone':
		case 'telefoon':
			return t('pipelinq', 'by phone')
		case 'email':
		case 'e-mail':
			return t('pipelinq', 'by e-mail')
		case 'web':
		case 'web-form':
		case 'website':
			return t('pipelinq', 'via the website')
		case 'portal':
			return t('pipelinq', 'online')
		case 'balie':
		case 'counter':
		case 'visit':
			return t('pipelinq', 'at the counter')
		case 'brief':
		case 'letter':
		case 'post':
			return t('pipelinq', 'by letter')
		default:
			return ''
	}
}
