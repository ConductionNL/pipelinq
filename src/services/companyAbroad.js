// SPDX-License-Identifier: EUPL-1.2
// SPDX-FileCopyrightText: 2026 Conduction B.V.

import axios from '@nextcloud/axios'
import { getLanguage } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'

/**
 * The countries whose company register can be searched, as the server's
 * CompanyAbroadSearch::COUNTRIES: the EU, the EEA, Switzerland and the United
 * Kingdom, without the Netherlands (a Dutch company is looked up in the KVK).
 *
 * @type {Array<string>}
 */
export const ABROAD_COUNTRIES = [
	'AT',
	'BE',
	'BG',
	'CH',
	'CY',
	'CZ',
	'DE',
	'DK',
	'EE',
	'ES',
	'FI',
	'FR',
	'GB',
	'GR',
	'HR',
	'HU',
	'IE',
	'IS',
	'IT',
	'LI',
	'LT',
	'LU',
	'LV',
	'MT',
	'NO',
	'PL',
	'PT',
	'RO',
	'SE',
	'SI',
	'SK',
]

/**
 * The country choices in the reader's language, sorted by name.
 *
 * @param {string} [language] A BCP 47 language; the page's language by default.
 * @return {Array<{id: string, label: string}>} The choices.
 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-7.1
 */
export function countryOptions(language = getLanguage()) {
	let names = null
	try {
		names = new Intl.DisplayNames([language || 'en'], { type: 'region' })
	} catch {
		names = null
	}
	return ABROAD_COUNTRIES.map((id) => ({
		id,
		label: (names && names.of(id)) || id,
	})).sort((a, b) => a.label.localeCompare(b.label, language || 'en'))
}

/**
 * Search one country's company register by name.
 *
 * @param {string} name The company name.
 * @param {string} country The ISO 3166-1 alpha-2 country code.
 * @return {Promise<Array<object>>} The companies: name, registrationNumber, place, address, country, active.
 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-7.1
 */
export async function searchCompanyAbroad(name, country) {
	const { data } = await axios.get(
		generateUrl('/apps/pipelinq/api/prospects/abroad'),
		{ params: { name, country } },
	)
	return Array.isArray(data?.results) ? data.results : []
}

/**
 * The new organisation a company abroad becomes: its name, address, place,
 * country and its registration number (as the existing Add as client keeps
 * a KVK number, in the notes, named with the register's country).
 *
 * @param {object} company A company of searchCompanyAbroad().
 * @return {object} The create fields for createWithContact('client', ...).
 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-7.1
 */
export function clientFromCompanyAbroad(company) {
	const fields = {
		name: String(company?.name || '').trim(),
		type: 'organization',
		country: String(company?.country || '').toUpperCase(),
	}
	if (company?.address) {
		fields.address = String(company.address)
	}
	if (company?.place) {
		fields.place = String(company.place)
	}
	if (company?.registrationNumber) {
		fields.notes = `${fields.country} register: ${company.registrationNumber} (OpenCorporates)`
	}
	return fields
}

/**
 * The register line of a result, as the board draws it: the number and the place.
 *
 * @param {object} company A company of searchCompanyAbroad().
 * @return {string} The line.
 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-7.1
 */
export function registerLine(company) {
	return [company?.registrationNumber, company?.place].filter(Boolean).join(' · ')
}
