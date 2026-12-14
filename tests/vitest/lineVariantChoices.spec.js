// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * A lead line and a quote line choose their product's variant from the
 * product's own variants (nextcloud-vue CnChildRecordsField addFrom.choices):
 * the code is stored, the name is shown, and a choice asks the price again.
 * The fragments are merged the way ConfigFileLoaderService merges them.
 *
 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#29.1
 */

import { describe, expect, it } from 'vitest'
import example from '../../lib/Settings/pipelinq_example_register.json'
import lines from '../../lib/Settings/register.d/99-zzzzzz-quote-and-lead-lines.json'
import resolveFragment from '../../lib/Settings/register.d/99-zzzzzzzzzzzzzzzzz-lead-line-price-resolve.json'
import leadVariant from '../../lib/Settings/register.d/99-zzzzzzzzzzzzzzzzzzz-lead-line-variant.json'
import quoteVariant from '../../lib/Settings/register.d/99-zzzzzzzzzzzzzzzzzzzz-quote-line-variant.json'
import choicesFragment from '../../lib/Settings/register.d/99-zzzzzzzzzzzzzzzzzzzzz-line-variant-choices.json'

/**
 * Whether a value is a JSON object rather than a list or a scalar.
 *
 * @param {*} value The value.
 * @return {boolean} True for an object.
 */
function isMap(value) {
	return value !== null && typeof value === 'object' && !Array.isArray(value)
}

/**
 * Merge a fragment the way ConfigFileLoaderService does: objects recursively, lists and scalars replaced.
 *
 * @param {object} base The configuration so far.
 * @param {object} override The fragment.
 * @return {object} The merged configuration.
 */
function merge(base, override) {
	const out = { ...base }
	for (const [key, value] of Object.entries(override)) {
		out[key] =
			isMap(value) && isMap(base?.[key]) ? merge(base[key], value) : value
	}
	return out
}

const schemas = [
	lines,
	resolveFragment,
	leadVariant,
	quoteVariant,
	choicesFragment,
].reduce((acc, fragment) => merge(acc, fragment), {}).components.schemas

const CHOICE = { path: 'variants', value: 'sku', label: 'name' }

describe("a line chooses its product's variant", () => {
	for (const schema of ['lead', 'salesQuote']) {
		it(`${schema} lines offer the product's variants and ask the price again on a choice`, () => {
			const addFrom = schemas[schema].properties.lines.addFrom
			expect(addFrom.choices).toEqual({ variantSku: CHOICE })
			expect(addFrom.map.product).toBe('@id')
			expect(addFrom.resolve.when).toContain('variantSku')
			expect(addFrom.resolve.body.variantSku).toBe('@row.variantSku')
		})
	}

	it('bumps the schema versions so an existing install takes the choices', () => {
		expect(schemas.lead.version).toBe('1.11.0')
		expect(schemas.salesQuote.version).toBe('1.4.0')
	})

	it('names keys the example products carry on every variant', () => {
		const products = JSON.stringify(example).match(/"variants":\s*\[/g) || []
		expect(products.length).toBeGreaterThan(0)
		const found = []
		const walk = (node) => {
			if (Array.isArray(node)) {
				node.forEach(walk)
			} else if (isMap(node)) {
				if (Array.isArray(node.variants)) {
					found.push(...node.variants)
				}
				Object.values(node).forEach(walk)
			}
		}
		walk(example)
		expect(found.length).toBeGreaterThan(0)
		expect(
			found.every(
				(variant) =>
					typeof variant.sku === 'string'
					&& variant.sku !== ''
					&& typeof variant.name === 'string',
			),
		).toBe(true)
	})
})
