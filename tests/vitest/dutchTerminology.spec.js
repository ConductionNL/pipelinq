/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Dutch catalogue keeps the action verbs and the government terms the
 * register-i18n spec fixes, and the lead count has a Dutch singular and plural.
 *
 * @spec openspec/specs/register-i18n/spec.md#requirement-crm-specific-terminology-must-use-consistent-dutch-translations
 */

import fs from 'node:fs'
import path from 'node:path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const nl = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'l10n/source/nl.json'), 'utf8'),
).translations

/** Dutch plural rule: form 0 for exactly one, form 1 for everything else. */
function dutch(key, count) {
	return nl[key][count === 1 ? 0 : 1].replace('{count}', String(count))
}

describe('Dutch terminology', () => {
	it('translates the action verbs as the spec lists them', () => {
		const verbs = {
			Add: 'Toevoegen',
			Create: 'Aanmaken',
			Edit: 'Bewerken',
			Delete: 'Verwijderen',
			Save: 'Opslaan',
			Cancel: 'Annuleren',
			Search: 'Zoeken',
			Import: 'Importeren',
			Remove: 'Verwijderen',
			Assign: 'Toewijzen',
			View: 'Bekijken',
		}
		for (const [english, dutchVerb] of Object.entries(verbs)) {
			expect(nl[english], english).toBe(dutchVerb)
		}
	})

	it('keeps the twenty core CRM terms', () => {
		const terms = {
			Client: 'Klant',
			Clients: 'Klanten',
			Contact: 'Contactpersoon',
			Contacts: 'Contacten',
			Lead: 'Lead',
			Leads: 'Leads',
			Request: 'Verzoek',
			Requests: 'Verzoeken',
			Pipeline: 'Pijplijn',
			Stage: 'Fase',
			Stages: 'Fasen',
			Product: 'Product',
			Products: 'Producten',
			Deal: 'Deal',
			Assignee: 'Toegewezen aan',
			Category: 'Categorie',
			Channel: 'Kanaal',
			Source: 'Bron',
			Priority: 'Prioriteit',
			Probability: 'Waarschijnlijkheid',
		}
		expect(Object.keys(terms)).toHaveLength(20)
		for (const [english, dutchTerm] of Object.entries(terms)) {
			expect(nl[english], english).toBe(dutchTerm)
		}
	})

	it('keeps the VNG and Common Ground terms', () => {
		expect(nl['Convert to case']).toBe('Omzetten naar zaak')
		expect(nl['Customer requests']).toBe('Klantverzoeken')
		expect(nl.Prospect).toBe('Prospect')
		expect(nl['SBI Codes']).toBe('SBI codes')
		expect(nl.KVK).toBe('KVK')
	})

	it('gives the lead count a Dutch singular and plural', () => {
		const key = '_{count} lead_::_{count} leads_'
		expect(Array.isArray(nl[key])).toBe(true)
		expect(dutch(key, 1)).toBe('1 lead')
		expect(dutch(key, 5)).toBe('5 leads')
	})

	it('asks for that plural key from the product revenue list', () => {
		const source = fs.readFileSync(
			path.join(ROOT, 'src/components/ProductRevenue.vue'),
			'utf8',
		)
		expect(source).toMatch(
			/n\(\s*'pipelinq',\s*'\{count\} lead',\s*'\{count\} leads',/,
		)
	})
})
