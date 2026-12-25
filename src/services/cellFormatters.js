// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * Table cell formatters pipelinq adds to the library's `cnFormatters`
 * registry (CnAppRoot `formatters` prop). A manifest column picks one with
 * `"formatter": "<key>"`.
 *
 * @spec openspec/specs/commercial-dashboard/spec.md
 */

import { getLanguage, translate as t } from '@nextcloud/l10n'
import { timeRange } from '../utils/bookingTime.js'
import { exportMoment, exportSchedule } from '../views/export/exportRunText.js'
import { createNameFormatter } from './nameFormatters.js'
import { currencyOr } from './reportingCurrency.js'
import { createUserDisplayNameFormatter } from './userDisplayName.js'
import { MARKETING_FORMATTERS } from './valueFormatters.js'
import { WEB_FORM_FORMATTERS } from './webFormFormatters.js'

/**
 * Format an amount in the row's own currency (`row.currency`), or in the
 * reporting currency when the row has none. `formatterOptions.decimals` sets
 * the decimals (default 2). Never throws: empty stays empty, a non-number
 * shows as typed.
 *
 * @param {unknown} value The amount.
 * @param {object} [row] The row; its `currency` wins when valid.
 * @param {object} [_property] The schema property (unused).
 * @param {{decimals?: number, currencyField?: string}} [options] Column options.
 * @return {string} The formatted amount.
 * @spec openspec/specs/commercial-dashboard/spec.md
 */
export function objectCurrency(value, row, _property, options) {
	if (isBlank(value)) {
		return ''
	}
	const num = Number(value)
	if (!Number.isFinite(num)) {
		return String(value)
	}
	return currencyFormat(num, row, options || {})
}

/**
 * @param {number} num The amount.
 * @param {object} [row] The row; its currency field wins when valid.
 * @param {{decimals?: number, currencyField?: string, locale?: string}} opts Column options.
 * @return {string} The amount in the reader's locale and the row's currency.
 */
function currencyFormat(num, row, opts) {
	const decimals = decimalsOf(opts)
	return new Intl.NumberFormat(readerLocale(opts), {
		style: 'currency',
		currency: currencyOr(row?.[opts.currencyField || 'currency']),
		minimumFractionDigits: decimals,
		maximumFractionDigits: decimals,
	}).format(num)
}

/**
 * @param {unknown} value A cell value.
 * @return {boolean} Whether it is unset: null, undefined or ''.
 */
function isBlank(value) {
	return value === null || value === undefined || value === ''
}

/**
 * @param {{decimals: (number|undefined)}} opts Column options.
 * @return {number} The decimals the column asks for; 2 when it asks for none.
 */
function decimalsOf(opts) {
	return Number.isFinite(opts.decimals) ? opts.decimals : 2
}

/**
 * The reader's own locale (nl-NL reads "€ 120.000"), unless the column
 * gives one; the browser's when Nextcloud has none to give.
 *
 * @param {{locale: (string|undefined)}} opts Column options.
 * @return {(string|undefined)} A BCP 47 tag.
 */
function readerLocale(opts) {
	return (
		opts.locale
		|| (typeof OC !== 'undefined' && OC.getLocale
			? OC.getLocale().replace('_', '-')
			: undefined)
	)
}

/**
 * An amount in whole currency units, as the boards write a budget
 * ("€ 2.500"): `objectCurrency` without decimals.
 *
 * @param {unknown} value The amount.
 * @param {object} [row] The row; its `currency` wins when valid.
 * @param {object} [property] The schema property (unused).
 * @param {{currencyField?: string, locale?: string}} [options] Column options.
 * @return {string} The formatted amount.
 * @spec openspec/changes/campaign-page-board-cards/specs/marketing-campaigns/spec.md
 */
export function wholeCurrency(value, row, property, options) {
	return objectCurrency(value, row, property, { ...(options || {}), decimals: 0 })
}

/**
 * An enum value as plain, translated text (no pill), as the boards draw a
 * priority: `high` reads "Hoog".
 *
 * @param {unknown} value The stored value.
 * @return {string} The translated word, or '' for an empty value.
 * @spec openspec/changes/round6-board-look/specs/board-look/spec.md
 */
export function enumText(value) {
	if (isBlank(value)) {
		return ''
	}
	const word = String(value)
	return t('pipelinq', word.charAt(0).toUpperCase() + word.slice(1))
}

/**
 * A stored code as a translated word inside a sentence: `phone` reads
 * "telefoon" in "Via telefoon". As enumText, with the first letter in
 * lower case.
 *
 * @param {unknown} value The stored value.
 * @return {string} The word, or '' for an empty value.
 * @spec openspec/specs/dashboard/spec.md
 */
export function enumWord(value) {
	const word = enumText(value)
	return word === '' ? '' : word.charAt(0).toLowerCase() + word.slice(1)
}

/**
 * Print a stored enum value as its label: the schema property's
 * `x-enum-labels` entry, through pipelinq's translate. The library's `badge`
 * cell widget prints the formatted value and its plain formatter does not
 * read `x-enum-labels`, so without this a status column shows the stored code
 * ("active") while the detail page shows "Active". A value with no label
 * shows as stored.
 *
 * @param {unknown} value The stored value.
 * @param {object} [_row] The row (unused).
 * @param {object} [property] The schema property.
 * @return {string} The label.
 * @spec openspec/specs/appointment-booking/spec.md
 */
export function enumLabel(value, _row, property) {
	if (isBlank(value)) {
		return ''
	}
	const labels = property?.['x-enum-labels'] || property?.enumLabels || {}
	const raw = String(value)
	return Object.hasOwn(labels, raw) ? t('pipelinq', labels[raw]) : raw
}

/**
 * Print a boolean as "Yes" or "No", the words the detail pages use. The
 * library draws true as a check mark in the success colour, which on some
 * themes is too pale to see, and false as a dash.
 *
 * @param {unknown} value The stored value.
 * @return {string} "Yes", "No", or '' when unset.
 * @spec openspec/specs/appointment-booking/spec.md
 */
export function yesNo(value) {
	if (isBlank(value)) {
		return ''
	}
	return value === true || value === 'true' || value === 1
		? t('pipelinq', 'Yes')
		: t('pipelinq', 'No')
}

/**
 * An ISO 8601 duration of days, hours, minutes and seconds.
 */
const ISO_DURATION =
	/^P(?:(\d+)D)?(?:T(?:(\d+)H)?(?:(\d+)M)?(?:(\d+(?:\.\d+)?)S)?)?$/

/**
 * Print an ISO 8601 duration ("PT6M", "PT1H5M", "PT45S") the way the lists
 * read it: "6 min", "1 h 5 min", "45 s". A value that is not an ISO duration
 * shows as stored.
 *
 * @param {unknown} value The stored value.
 * @return {string} The readable duration, or '' when unset.
 * @spec openspec/specs/contactmomenten/spec.md
 */
export function isoDuration(value) {
	if (isBlank(value)) {
		return ''
	}
	const match = ISO_DURATION.exec(String(value))
	if (!match || match[0] === 'P' || match[0] === 'PT') {
		return String(value)
	}
	return durationWords(match).join(' ')
}

/**
 * Print an ISO 8601 duration as a clock, the way a call timer reads it:
 * "PT4M12S" is "04:12", "PT1H2M5S" is "1:02:05", "P1DT2H" is "26:00:00".
 * A value that is not an ISO duration shows as stored.
 *
 * @param {unknown} value The stored value.
 * @return {string} The duration as a clock, or '' when unset.
 * @spec openspec/changes/call-duration-clock/specs/contactmomenten/spec.md
 */
export function isoDurationClock(value) {
	if (isBlank(value)) {
		return ''
	}
	const match = ISO_DURATION.exec(String(value))
	if (!match || match[0] === 'P' || match[0] === 'PT') {
		return String(value)
	}
	return clockOf(totalSeconds(match))
}

/**
 * @param {Array<string>} match The ISO duration match: days, hours, minutes, seconds.
 * @return {number} The duration in whole seconds.
 */
function totalSeconds([, days, hours, minutes, seconds]) {
	return (
		Number(days || 0) * 86400
		+ Number(hours || 0) * 3600
		+ Number(minutes || 0) * 60
		+ Math.round(Number(seconds || 0))
	)
}

/**
 * @param {number} total Seconds.
 * @return {string} "mm:ss", or "h:mm:ss" from one hour up.
 */
function clockOf(total) {
	const two = (n) => String(n).padStart(2, '0')
	const h = Math.floor(total / 3600)
	const m = Math.floor((total % 3600) / 60)
	const sec = total % 60
	return h > 0 ? `${h}:${two(m)}:${two(sec)}` : `${two(m)}:${two(sec)}`
}

/**
 * @param {Array<string>} match The ISO duration match: days, hours, minutes, seconds.
 * @return {Array<string>} The parts in words; seconds only when nothing larger is set.
 */
function durationWords(match) {
	const parts = dayAndTimeWords(match)
	const seconds = match[4]
	if (seconds && parts.length === 0) {
		parts.push(
			t('pipelinq', '{count} s', { count: Math.round(Number(seconds)) }),
		)
	}
	return parts
}

/**
 * @param {Array<string>} match The ISO duration match.
 * @return {Array<string>} The days, hours and minutes that are set, in words.
 */
function dayAndTimeWords([, days, hours, minutes]) {
	const parts = []
	if (days) {
		parts.push(t('pipelinq', '{count} d', { count: Number(days) }))
	}
	if (hours) {
		parts.push(t('pipelinq', '{count} h', { count: Number(hours) }))
	}
	if (minutes) {
		parts.push(t('pipelinq', '{count} min', { count: Number(minutes) }))
	}
	return parts
}

/**
 * When an appointment is, as the PqAppointments board writes it: the start and
 * end time of day ("08:45 tot 09:00"). The row's `endAt` gives the end; a
 * row without one shows the start alone.
 *
 * @param {unknown} value The start (`startAt`).
 * @param {object} [row] The booking; its `endAt` is the end.
 * @return {string} The time range, or '' for an empty start.
 * @spec openspec/changes/screens-appointments-board/specs/appointment-booking/spec.md
 */
export function bookingWhen(value, row) {
	return timeRange(value, row?.endAt)
}

/**
 * When a POS transaction happened, as the PqReceipts board writes it
 * ("7 okt, 11:42"): its confirmation, else its parking, else its creation.
 * The year is added outside the current one.
 *
 * @param {unknown} _value The cell value (unused; the row holds the times).
 * @param {object} [row] The transaction.
 * @param {object} [_property] The schema property (unused).
 * @param {{now?: Date, locale?: string}} [options] Reference date and locale (tests).
 * @return {string} The moment, or '' when the row has no time at all.
 * @spec openspec/specs/pos-transaction-core/spec.md
 */
export function transactionMoment(_value, row, _property, options) {
	return momentInYear(
		row?.confirmedAt || row?.parkedAt || row?.['@self']?.created,
		row,
		_property,
		options,
	)
}

/**
 * A moment as a list writes it ("7 okt, 11:42"), the year added outside
 * the current one.
 *
 * @param {unknown} value The moment, ISO.
 * @param {object} [_row] The record (unused).
 * @param {object} [_property] The schema property (unused).
 * @param {{now?: Date, locale?: string}} [options] Reference date and locale (tests).
 * @return {string} The moment, or '' when it is empty or not a date.
 * @spec openspec/specs/declarative-view-system/spec.md
 */
export function momentInYear(value, _row, _property, options) {
	const date = validDate(value)
	if (!date) {
		return ''
	}
	const opts = options || {}
	const day = { day: 'numeric', month: 'short', ...yearOutside(date, opts.now) }
	return dayAndTime(date, readerLocale(opts), day, true)
}

/**
 * @param {unknown} value A cell value.
 * @return {(Date|null)} The date, or null when the value is unset or not a date.
 */
function validDate(value) {
	const date = value ? new Date(String(value)) : null
	return date && !Number.isNaN(date.getTime()) ? date : null
}

/**
 * @param {Date} date The moment.
 * @param {unknown} now The reference date (tests); today when it is not a Date.
 * @return {{year?: string}} The year option, when the date is outside the reference year.
 */
function yearOutside(date, now) {
	const reference = now instanceof Date ? now : new Date()
	return date.getFullYear() === reference.getFullYear() ? {} : { year: 'numeric' }
}

/**
 * @param {Date} date The moment.
 * @param {(string|undefined)} locale A BCP 47 tag.
 * @param {object} dayFormat The Intl options for the day part.
 * @param {boolean} dropDot Whether to drop the abbreviation dot ("okt." to "okt").
 * @return {string} The day, a comma and the time of day ("7 okt, 11:42").
 */
function dayAndTime(date, locale, dayFormat, dropDot) {
	const day = new Intl.DateTimeFormat(locale, dayFormat).format(date)
	return (dropDot ? day.replace('.', '') : day) + ', ' + timeIn(date, locale)
}

/**
 * @param {Date} date The moment.
 * @param {(string|undefined)} locale A BCP 47 tag.
 * @return {string} The hour and minute ("12:10").
 */
function timeIn(date, locale) {
	return new Intl.DateTimeFormat(locale, {
		hour: '2-digit',
		minute: '2-digit',
	}).format(date)
}

/**
 * Read a moment for a date-time cell.
 *
 * @param {unknown} value The cell value.
 * @return {{text: string}|{date: Date}} `text` when there is nothing to format
 *     (empty, or not a date: the value as stored); else the parsed `date`.
 */
function momentOf(value) {
	if (isBlank(value)) {
		return { text: '' }
	}
	const date = new Date(String(value))
	return Number.isNaN(date.getTime()) ? { text: String(value) } : { date }
}

/**
 * Language codes as the product page writes them: "nl, en" reads "NL, EN".
 *
 * @param {unknown} value The list of two-letter codes.
 * @return {string} The codes in capitals, or '' for none.
 * @spec openspec/specs/product-catalog/spec.md
 */
export function languageCodes(value) {
	const list = Array.isArray(value) ? value : value ? [value] : []
	return list.map((code) => String(code).toUpperCase()).join(', ')
}

/**
 * A list of enum values as one phrase of labels, the first capitalised and
 * the rest in lower case ("Inwoner, bedrijf"). The labels come from the
 * property's `x-enum-labels`, through pipelinq's translate; a value with no
 * label shows as stored.
 *
 * @param {unknown} value The stored values.
 * @param {object} [_row] The row (unused).
 * @param {object} [property] The schema property.
 * @return {string} The phrase, or '' for none.
 * @spec openspec/specs/product-catalog/spec.md
 */
export function labelList(value, _row, property) {
	const list = Array.isArray(value) ? value : value ? [value] : []
	return list
		.map((item, index) => {
			const label = enumLabel(item, null, property)
			return index === 0 || label === String(item)
				? label
				: label.toLowerCase()
		})
		.join(', ')
}

/**
 * A date with the month written out and the year ("1 januari 2026").
 *
 * @param {unknown} value The date, `YYYY-MM-DD` or ISO.
 * @return {string} The date, or the value as stored when it is not one.
 * @spec openspec/specs/product-catalog/spec.md
 */
export function longDate(value) {
	if (isBlank(value)) {
		return ''
	}
	const match = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(value))
	if (!match) {
		return String(value)
	}
	const date = new Date(Number(match[1]), Number(match[2]) - 1, Number(match[3]))
	return new Intl.DateTimeFormat(readerLocale({}), {
		day: 'numeric',
		month: 'long',
		year: 'numeric',
	}).format(date)
}

/**
 * A moment as the board's record cards write it: day, short month, year and
 * time ("7 okt 2026, 11:42").
 *
 * @param {unknown} value The moment, ISO.
 * @param {object} [_row] The record (unused).
 * @param {object} [_property] The schema property (unused).
 * @param {{locale?: string}} [options] The locale (tests).
 * @return {string} The moment, '' when empty, or the value as stored when it is not a date.
 * @spec openspec/specs/pos-transaction-core/spec.md
 */
export function shortDateTime(value, _row, _property, options) {
	const moment = momentOf(value)
	if (!moment.date) {
		return moment.text
	}
	return dayAndTime(
		moment.date,
		readerLocale(options || {}),
		{ day: 'numeric', month: 'short', year: 'numeric' },
		true,
	)
}

/**
 * A moment with the month written out, the year and the time
 * ("4 oktober 2026, 10:24"), as board PqTicket writes when a ticket came in.
 *
 * @param {unknown} value The moment, ISO.
 * @param {object} [_row] The record (unused).
 * @param {object} [_property] The schema property (unused).
 * @param {{locale?: string}} [options] The locale (tests).
 * @return {string} The moment, '' when empty, or the value as stored when it is not a date.
 * @spec openspec/specs/request-management/spec.md
 */
export function longDateTime(value, _row, _property, options) {
	const moment = momentOf(value)
	if (!moment.date) {
		return moment.text
	}
	return dayAndTime(
		moment.date,
		readerLocale(options || {}),
		{ day: 'numeric', month: 'long', year: 'numeric' },
		false,
	)
}

/**
 * The hour and minute of a moment ("12:10"), for a list of events within
 * one day.
 *
 * @param {unknown} value The moment, ISO.
 * @param {object} [_row] The record (unused).
 * @param {object} [_property] The schema property (unused).
 * @param {{locale?: string}} [options] The locale (tests).
 * @return {string} The time, '' when empty, or the value as stored when it is not a date.
 * @spec openspec/specs/pos-transaction-core/spec.md
 */
export function timeOfDay(value, _row, _property, options) {
	const moment = momentOf(value)
	if (!moment.date) {
		return moment.text
	}
	return timeIn(moment.date, readerLocale(options || {}))
}

/** The registry handed to CnAppRoot. */
/**
 * The words for a lead's source. `lead.source` is free text, and the data
 * holds the same origins in Dutch and English codes (telefoon and phone,
 * doorverwijzing and referral, webformulier, cold-call ...). A known code reads
 * as one translated word; anything else shows as typed. Display only: the
 * stored text and inline editing stay as they are.
 *
 * @type {Record<string, string>}
 */
const LEAD_SOURCE_WORDS = {
	phone: 'Phone',
	telephone: 'Phone',
	telefoon: 'Phone',
	email: 'Email',
	'e-mail': 'Email',
	mail: 'Email',
	webformulier: 'Web form',
	'web-form': 'Web form',
	webform: 'Web form',
	website: 'Website',
	'landing-page': 'Landing page',
	landingspagina: 'Landing page',
	balie: 'Front desk',
	desk: 'Front desk',
	'walk-in': 'Front desk',
	referral: 'Referral',
	doorverwijzing: 'Referral',
	'cold-call': 'Cold call',
	partner: 'Partner',
	beurs: 'Trade fair or event',
	event: 'Trade fair or event',
	evenement: 'Trade fair or event',
	tender: 'Public tender',
	aanbesteding: 'Public tender',
	contract: 'Existing contract',
}

/**
 * A lead's source in words ("Web form" for webformulier, "Referral" for
 * Doorverwijzing); free text that is no known code shows as typed.
 *
 * @param {unknown} value The stored source.
 * @return {string} The source in words, or the text as typed; '' when empty.
 * @spec openspec/specs/lead-management/spec.md
 */
export function leadSource(value) {
	if (isBlank(value)) {
		return ''
	}
	const text = String(value).trim()
	const word = LEAD_SOURCE_WORDS[text.toLowerCase().replace(/[\s_]+/g, '-')]
	return word === undefined ? text : leadSourceText(word)
}

/**
 * @param {string} word The source's English word, a value of LEAD_SOURCE_WORDS.
 * @return {string} The word, translated.
 */
function leadSourceText(word) {
	return contactSourceText(word) ?? otherSourceText(word)
}

/**
 * @param {string} word The source's English word.
 * @return {(string|undefined)} The word, translated, when it is a way of getting in touch.
 */
function contactSourceText(word) {
	return {
		Phone: t('pipelinq', 'Phone'),
		Email: t('pipelinq', 'Email'),
		'Web form': t('pipelinq', 'Web form'),
		Website: t('pipelinq', 'Website'),
		'Landing page': t('pipelinq', 'Landing page'),
		'Front desk': t('pipelinq', 'Front desk'),
	}[word]
}

/**
 * @param {string} word The source's English word.
 * @return {(string|undefined)} The word, translated, when it is not a way of getting in touch.
 */
function otherSourceText(word) {
	return {
		Referral: t('pipelinq', 'Referral'),
		'Cold call': t('pipelinq', 'Cold call'),
		Partner: t('pipelinq', 'Partner'),
		'Trade fair or event': t('pipelinq', 'Trade fair or event'),
		'Public tender': t('pipelinq', 'Public tender'),
		'Existing contract': t('pipelinq', 'Existing contract'),
	}[word]
}

/**
 * A reference the page read through `_extend` as the referenced object's
 * name: the object's `name`, else its `title`, else the name OpenRegister
 * keeps in `@self`. A plain id stays as it is. Board PqSocialPost writes
 * the campaign as "Afvalvrije week 2026", where the extended object drew
 * every one of its fields in the card.
 *
 * @param {unknown} value The value, an object or an id.
 * @return {string} The name, or the id, or ''.
 * @spec openspec/specs/social-posts/spec.md
 */
export function objectName(value) {
	if (isBlank(value)) {
		return ''
	}
	if (typeof value !== 'object') {
		return String(value)
	}
	return stringOrEmpty(value.name || value.title || value['@self']?.name)
}

/**
 * @param {unknown} name A candidate name.
 * @return {string} The name when it is a string, else ''.
 */
function stringOrEmpty(name) {
	return typeof name === 'string' ? name : ''
}

/**
 * A BCP 47 language tag as the language's name in the reader's language:
 * "nl" reads "Nederlands" for a Dutch reader (board PqContactPerson,
 * Correspondentietaal). An unknown tag, or a browser without
 * Intl.DisplayNames, keeps the tag.
 *
 * @param {unknown} value The tag.
 * @return {string} The name, the tag, or ''.
 * @spec openspec/specs/contacts-sync/spec.md
 */
export function languageName(value) {
	if (isBlank(value)) {
		return ''
	}
	const tag = String(value)
	try {
		return capitalised(languageDisplayName(tag)) || tag
	} catch {
		return tag
	}
}

/**
 * @param {string} tag A BCP 47 language tag.
 * @return {(string|undefined)} The language's name in the reader's language.
 */
function languageDisplayName(tag) {
	return new Intl.DisplayNames([getLanguage() || 'en'], {
		type: 'language',
		fallback: 'none',
	}).of(tag)
}

/**
 * @param {(string|undefined)} text A word.
 * @return {string} The word with its first letter in capitals; '' when there is none.
 */
function capitalised(text) {
	return text ? text.charAt(0).toUpperCase() + text.slice(1) : ''
}

export const CELL_FORMATTERS = {
	objectCurrency,
	wholeCurrency,
	transactionMoment,
	momentInYear,
	enumText,
	enumWord,
	enumLabel,
	yesNo,
	callDuration: isoDuration,
	callClock: isoDurationClock,
	bookingWhen,
	languageCodes,
	labelList,
	longDate,
	shortDateTime,
	longDateTime,
	timeOfDay,
	exportMoment: (value) => exportMoment(value),
	exportSchedule: (value) => exportSchedule(value),
	leadSource,
	objectName,
	languageName,
	...WEB_FORM_FORMATTERS,
}

/**
 * The full formatter map App.vue hands to CnAppRoot: the static formatters
 * plus the booking name formatters, which look objects up through the store.
 * Keys never reuse a library built-in name, so no built-in is shadowed.
 *
 * @param {{fetchObject: (type: string, id: string) => Promise<object|null>}} store The object store.
 * @return {Record<string, (value: unknown) => string>} The formatter map.
 * @spec openspec/specs/appointment-booking/spec.md
 */
export function createAppFormatters(store) {
	return {
		...CELL_FORMATTERS,
		// The booking data block names the customer (a contact, or a client)
		// and the service instead of showing their ids.
		bookingCustomerName: createNameFormatter([
			(id) => store.fetchObject('contact', id),
			(id) => store.fetchObject('client', id),
		]),
		bookingServiceName: createNameFormatter([
			(id) => store.fetchObject('appointmentService', id),
		]),
		// A user field shows the user's display name, not the uid
		// (round3-review-points).
		userDisplayName: createUserDisplayNameFormatter(),
		...MARKETING_FORMATTERS,
	}
}
