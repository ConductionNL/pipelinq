// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
import { describe, expect, it } from 'vitest'
import {
	categoryRows,
	descendantIds,
	removalImpact,
} from '../../src/utils/categoryTree.js'

const cats = [
	{ id: 'a', name: 'Software', order: 0 },
	{ id: 'b', name: 'SaaS', parent: 'a', order: 0 },
	{ id: 'c', name: 'Hardware', order: 1 },
	{ id: 'd', name: 'Orphan', parent: 'gone', order: 2 },
]

describe('categoryTree', () => {
	it('nests children under their parent', () => {
		expect(categoryRows(cats).map((r) => [r.category.id, r.depth])).toEqual([
			['a', 0],
			['b', 1],
			['c', 0],
			['d', 0],
		])
	})

	it('survives a parent cycle without looping', () => {
		const looped = [
			{ id: 'x', parent: 'y' },
			{ id: 'y', parent: 'x' },
		]
		expect(
			categoryRows(looped)
				.map((r) => r.category.id)
				.sort(),
		).toEqual(['x', 'y'])
	})

	it('excludes a category and its descendants from the parent choice', () => {
		expect([...descendantIds(cats, 'a')].sort()).toEqual(['a', 'b'])
	})

	it('names the products and child categories a removal touches', () => {
		const out = removalImpact(
			{ products: [{ name: 'CRM' }], categories: cats },
			'a',
		)
		expect(out.products).toEqual(['CRM'])
		expect(out.children).toEqual(['SaaS'])
		expect(out.isEmpty).toBe(false)
		expect(removalImpact({ categories: cats }, 'c').isEmpty).toBe(true)
	})
})
