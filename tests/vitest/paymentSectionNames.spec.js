/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The admin page keeps its two payment sections apart: the PSP section and the
 * till's payment methods carry names that say which is which, each with a
 * description, and neither reads as the old "Betalingsmethoden" or "POS
 * betaalmethoden" in Dutch or English.
 *
 * @spec openspec/specs/nav-ia-cleanup/spec.md
 */

import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'

const ROOT = resolve(__dirname, '../..')
const read = (file) => readFileSync(resolve(ROOT, file), 'utf8')
const nl = JSON.parse(read('l10n/source/nl.json')).translations
const en = JSON.parse(read('l10n/source/en.json')).translations

/**
 * The key and description of a section's first `:name="t('pipelinq', ...)"`.
 *
 * @param {string} file The component file.
 * @return {{name: string, description: string}} The section's name and description keys.
 */
function sectionOf(file) {
	const source = read(file)
	const name = source.match(/:name="t\('pipelinq', '([^']+)'\)"/)?.[1]
	const description = source.match(
		/:description="\s*t\(\s*'pipelinq',\s*'([^']+)'/,
	)?.[1]
	return { name, description }
}

const providers = sectionOf('src/views/settings/PaymentSettingsForm.vue')
const tillMethods = sectionOf('src/views/settings/PosTenderTypeManager.vue')
const FORBIDDEN = ['Betalingsmethoden', 'POS betaalmethoden']

describe('the two payment sections of the admin page', () => {
	it('find their section names and descriptions', () => {
		expect(providers.name).toBe('Payment providers (PSP)')
		expect(tillMethods.name).toBe('Payment methods at the till')
		expect(providers.description).toBeTruthy()
		expect(tillMethods.description).toBeTruthy()
	})

	it('read differently from each other in English and in Dutch', () => {
		expect(providers.name).not.toBe(tillMethods.name)
		expect(nl[providers.name]).toBe('Betaalproviders (PSP)')
		expect(nl[tillMethods.name]).toBe('Betaalwijzen aan de kassa')
		expect(nl[providers.name]).not.toBe(nl[tillMethods.name])
	})

	it('are not labelled with the old duplicate names', () => {
		for (const section of [providers, tillMethods]) {
			for (const label of FORBIDDEN) {
				expect(en[section.name] ?? section.name).not.toBe(label)
				expect(nl[section.name]).not.toBe(label)
			}
		}
	})

	it('say in their descriptions what each one is', () => {
		expect(providers.description).toMatch(/^Who processes the money/)
		expect(tillMethods.description).toMatch(
			/^How a customer can pay at the till/,
		)
	})
})
