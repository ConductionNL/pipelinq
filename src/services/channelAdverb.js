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
 * The phrase per channel, built at call time so it follows the user's language.
 */
const PHRASES = new Map([
	['phone', () => t('pipelinq', 'by phone')],
	['email', () => t('pipelinq', 'by e-mail')],
	['web', () => t('pipelinq', 'via the website')],
	['portal', () => t('pipelinq', 'online')],
	['counter', () => t('pipelinq', 'at the counter')],
	['letter', () => t('pipelinq', 'by letter')],
])

/**
 * The other spellings of a channel, mapped to the code in PHRASES.
 */
const ALIASES = new Map([
	['telefoon', 'phone'],
	['e-mail', 'email'],
	['web-form', 'web'],
	['website', 'web'],
	['balie', 'counter'],
	['visit', 'counter'],
	['brief', 'letter'],
	['post', 'letter'],
])

/**
 * @param {string|null|undefined} channel The stored channel code.
 * @return {string} The translated adverb, or '' when the channel is unknown.
 *
 * @spec openspec/specs/ticket-detail-page/spec.md#REQ-TDP-001
 */
export function channelAdverb(channel) {
	const code = String(channel || '').toLowerCase()
	const phrase = PHRASES.get(ALIASES.get(code) || code)
	return phrase ? phrase() : ''
}
