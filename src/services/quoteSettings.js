// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * The quote settings an admin sets on Algemeen > Offertes (board PqAdmin;
 * quote-settings-admin). The same rules as lib/Service/Quote/QuoteSettings.php,
 * so the page names a problem before it saves.
 */

export const FORMAT_KEY = 'quote_number_format'
export const VALID_DAYS_KEY = 'quote_valid_days'
export const VAT_CLASS_KEY = 'quote_default_vat_class'
export const FOLDER_KEY = 'quote_pdf_folder'
export const NEXT_SEQUENCE_KEY = 'quote_number_next_sequence'
export const DEFAULT_TEMPLATE_KEY = 'quote_default_template'

export const DEFAULTS = Object.freeze({
	[FORMAT_KEY]: 'OFF-{jaar}-{volgnummer:4}',
	[VALID_DAYS_KEY]: '30',
	[VAT_CLASS_KEY]: 'high',
	[FOLDER_KEY]: '',
})

/** The VAT classes the default may take (board: 21%, 9%, 0% vrijgesteld). */
export const VAT_CLASSES = Object.freeze(['high', 'low', 'exempt'])

const YEAR = /\{(?:jaar|year)\}/g
const NUMBER = /\{(?:volgnummer|number)(?::([1-9]))?\}/g
const SEGMENT = /^[A-Za-z0-9 _.-]+$/
const MAX_LENGTH = 120

/**
 * A counter value written in a number format.
 *
 * @param {string} format The format, e.g. "OFF-{jaar}-{volgnummer:4}".
 * @param {number} year The year.
 * @param {number} number The counter value.
 * @return {string} The quote number, e.g. "OFF-2026-0142".
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-an-admin-sets-how-quotes-are-numbered-how-long-they-hold-their-default-vat-rate-and-where-the-pdf-goes-req-qset-001
 */
export function formatQuoteNumber(format, year, number) {
	return String(format)
		.replace(YEAR, String(year).padStart(4, '0'))
		.replace(NUMBER, (match, width) =>
			String(number).padStart(Number(width || 1), '0'),
		)
}

/**
 * Why a number format cannot be used, or '' when it can.
 *
 * @param {string} format The format.
 * @return {string} The problem, untranslated ('' when none).
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-a-setting-that-would-break-quotes-is-refused-req-qset-002
 */
export function formatProblem(format) {
	const value = String(format ?? '').trim()
	if (value === '' || value.length > MAX_LENGTH) {
		return 'Enter a number format'
	}
	return holdsEachOnce(value)
		? ''
		: 'The number format holds {jaar} and {volgnummer} once each'
}

/**
 * @param {string} value A trimmed number format.
 * @return {boolean} Whether it holds the year and the sequence number once each, and no other braces or slashes.
 */
function holdsEachOnce(value) {
	const years = (value.match(YEAR) || []).length
	const numbers = (value.match(NUMBER) || []).length
	const rest = value.replace(YEAR, '').replace(NUMBER, '')
	return years === 1 && numbers === 1 && !/[{}/\\]/.test(rest)
}

/**
 * Why a number of days cannot be used, or ''.
 *
 * @param {string|number} days The days.
 * @return {string} The problem, untranslated ('' when none).
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-a-setting-that-would-break-quotes-is-refused-req-qset-002
 */
export function daysProblem(days) {
	const value = String(days ?? '').trim()
	if (!/^\d{1,3}$/.test(value) || Number(value) < 1 || Number(value) > 365) {
		return 'Enter a number of days from 1 to 365'
	}
	return ''
}

/**
 * Why a PDF folder cannot be used, or ''. Empty is allowed: filinq's folder.
 *
 * @param {string} folder The folder, e.g. "/Pipelinq/Offertes/{jaar}".
 * @return {string} The problem, untranslated ('' when none).
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-a-setting-that-would-break-quotes-is-refused-req-qset-002
 */
export function folderProblem(folder) {
	const value = String(folder ?? '').trim()
	if (value === '') {
		return ''
	}
	const problem =
		'The PDF folder is a folder in Files, such as /Pipelinq/Offertes/{jaar}'
	if (value.length > MAX_LENGTH) {
		return problem
	}
	const resolved = value.replace(YEAR, '2000').replace(/^\/+|\/+$/g, '')
	const bad = resolved
		.split('/')
		.some(
			(segment) =>
				segment === ''
				|| segment === '.'
				|| segment === '..'
				|| !SEGMENT.test(segment),
		)
	return bad ? problem : ''
}

/**
 * The quote settings in the page's config, with the defaults filled in.
 *
 * @param {object} config The app configuration.
 * @return {{format: string, days: string, vatClass: string, folder: string, nextSequence: number}} The settings.
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-an-admin-sets-how-quotes-are-numbered-how-long-they-hold-their-default-vat-rate-and-where-the-pdf-goes-req-qset-001
 */
export function quoteSettingsOf(config) {
	const read = (key) => {
		const value = config?.[key]
		return value === undefined || value === null ? DEFAULTS[key] : String(value)
	}
	const vatClass = read(VAT_CLASS_KEY)
	const next = parseInt(config?.[NEXT_SEQUENCE_KEY], 10)
	return {
		format: read(FORMAT_KEY) || DEFAULTS[FORMAT_KEY],
		days: read(VALID_DAYS_KEY) || DEFAULTS[VALID_DAYS_KEY],
		vatClass: VAT_CLASSES.includes(vatClass)
			? vatClass
			: DEFAULTS[VAT_CLASS_KEY],
		folder: read(FOLDER_KEY),
		nextSequence: Number.isFinite(next) && next > 0 ? next : 1,
	}
}

/**
 * How many days a quote holds by default: the admin's setting, else thirty.
 *
 * @param {object} config The app configuration.
 * @return {number} The days.
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-an-admin-sets-how-quotes-are-numbered-how-long-they-hold-their-default-vat-rate-and-where-the-pdf-goes-req-qset-001
 */
export function quoteValidDays(config) {
	const days = String(config?.[VALID_DAYS_KEY] ?? '').trim()
	return daysProblem(days) === '' ? Number(days) : Number(DEFAULTS[VALID_DAYS_KEY])
}

/**
 * The template Send quote picks first: the only one, else the one whose slug
 * the settings name as the default (an example set names its own), else none.
 *
 * @param {Array<{id: string, slug?: string}>} templates pipelinq's templates in filinq.
 * @param {object|null} config The app settings.
 * @return {string|null} The template id, or null to let the user pick.
 * @spec openspec/changes/archive/2026-12-11-quote-pdf-follows-the-board/specs/product-catalog-quoting/spec.md#requirement-the-quote-pdf-carries-what-board-docofferte-prints-req-qpdf-001
 */
export function preselectedQuoteTemplate(templates, config) {
	const list = Array.isArray(templates) ? templates : []
	if (list.length === 1) {
		return list[0].id
	}
	const slug = String(config?.[DEFAULT_TEMPLATE_KEY] ?? '').trim()
	const match =
		slug === '' ? null : list.find((template) => template.slug === slug)
	return match ? match.id : null
}
