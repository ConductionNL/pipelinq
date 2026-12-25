/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The setup wizard's organisation step asks for the IBAN a quote prints,
 * beside the KvK and VAT numbers, in the board's words in Dutch.
 *
 * @spec openspec/changes/archive/2026-12-11-quote-pdf-follows-the-board/specs/product-catalog-quoting/spec.md#requirement-the-sender-comes-from-the-administrations-settings-req-qpdf-003
 */

import { describe, expect, it } from 'vitest'

const manifest = (await import('../../src/manifest.json')).default
const nl = (await import('../../l10n/source/nl.json')).default.translations

/**
 * @return {object} The organisation step's properties.
 */
function organisationFields() {
	return manifest.setup.steps.find((step) => step.id === 'organisation').schema
		.properties
}

describe('organisation step: IBAN', () => {
	it('asks for receipt_company_iban as a text field', () => {
		const iban = organisationFields().receipt_company_iban
		expect(iban).toBeDefined()
		expect(iban.type).toBe('string')
		expect(iban.title).toBe('IBAN')
	})

	it('puts it right after the KvK and VAT numbers', () => {
		const ordered = Object.entries(organisationFields())
			.sort(([, a], [, b]) => a.order - b.order)
			.map(([key]) => key)
		expect(ordered.slice(0, 4)).toEqual([
			'receipt_company_name',
			'receipt_company_kvk',
			'receipt_company_vat',
			'receipt_company_iban',
		])
		const orders = Object.values(organisationFields()).map(
			(field) => field.order,
		)
		expect(new Set(orders).size).toBe(orders.length)
	})

	it('has its label and hint in the Dutch catalogue', () => {
		const iban = organisationFields().receipt_company_iban
		expect(nl[iban.title]).toBe('IBAN')
		expect(nl[iban.description]).toBe(
			'Staat onderaan op een offerte. Wordt gecontroleerd als je verdergaat.',
		)
		expect(
			nl['This IBAN is not valid. Check the number and try again.'],
		).toBeTruthy()
	})
})
