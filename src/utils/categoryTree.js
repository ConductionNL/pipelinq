// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * The product category tree and what removing a category touches: the products
 * that lose their category and the child categories that become top-level.
 *
 * @spec openspec/specs/product-catalog/spec.md#requirement-product-category-entity
 */

/** How many names a warning lists before it says "and N more". */
export const MAX_NAMES = 5

/**
 * Order categories as a tree: each parent is followed by its children, siblings
 * by `order` then name. A category whose parent is missing counts as top-level.
 *
 * @param {Array<{id: string, name?: string, order?: number, parent?: string|null}>} categories The flat list.
 * @return {Array<{category: object, depth: number}>} The rows in display order.
 */
export function categoryRows(categories) {
	const known = new Set(categories.map((c) => c.id))
	const byParent = new Map()
	for (const cat of categories) {
		const key =
			cat.parent && known.has(cat.parent) && cat.parent !== cat.id
				? cat.parent
				: ''
		if (!byParent.has(key)) {
			byParent.set(key, [])
		}
		byParent.get(key).push(cat)
	}
	const compare = (a, b) =>
		(a.order ?? 999) - (b.order ?? 999)
		|| (a.name || '').localeCompare(b.name || '')
	const rows = []
	const seen = new Set()
	const walk = (parentId, depth) => {
		for (const cat of (byParent.get(parentId) || []).sort(compare)) {
			if (seen.has(cat.id)) {
				continue
			}
			seen.add(cat.id)
			rows.push({ category: cat, depth })
			walk(cat.id, depth + 1)
		}
	}
	walk('', 0)
	// A parent cycle leaves categories unreachable from the top: show them top-level.
	for (const cat of categories) {
		if (!seen.has(cat.id)) {
			seen.add(cat.id)
			rows.push({ category: cat, depth: 0 })
		}
	}
	return rows
}

/**
 * The ids a category may NOT take as parent: itself and everything below it.
 *
 * @param {Array<{id: string, parent?: string|null}>} categories The flat list.
 * @param {string} id The category being edited.
 * @return {Set<string>} The ids to leave out of the parent choice.
 */
export function descendantIds(categories, id) {
	const out = new Set([id])
	let grew = true
	while (grew) {
		grew = false
		for (const cat of categories) {
			if (cat.parent && out.has(cat.parent) && !out.has(cat.id)) {
				out.add(cat.id)
				grew = true
			}
		}
	}
	return out
}

/**
 * What removing a category touches, as names.
 *
 * @param {object} found The records: `products` carrying the category, `categories` (the flat list).
 * @param {Array} found.products Products assigned to the category.
 * @param {Array} found.categories Every category.
 * @param {string} id The category being removed.
 * @return {{products: string[], children: string[], isEmpty: boolean}} The names, and whether nothing is touched.
 */
export function removalImpact({ products = [], categories = [] }, id) {
	const products_ = products.map((p) => p?.name || p?.id).filter(Boolean)
	const children = categories
		.filter((c) => c.parent === id)
		.map((c) => c.name || c.id)
		.filter(Boolean)
	return {
		products: products_,
		children,
		isEmpty: products_.length === 0 && children.length === 0,
	}
}
