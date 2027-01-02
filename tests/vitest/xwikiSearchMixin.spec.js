// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
import { describe, expect, it, vi } from 'vitest'
import xwikiSearchMixin from '../../src/mixins/xwikiSearchMixin.js'

describe('xwikiSearchMixin', () => {
	it('declares the space and tags filters with empty defaults', () => {
		expect(xwikiSearchMixin.props.space.default).toBe('')
		expect(xwikiSearchMixin.props.tags.default()).toEqual([])
	})

	it('searches the store with the term, the limit and the component filters', async () => {
		const search = vi.fn().mockResolvedValue(undefined)
		const host = { store: { search }, space: 'Sales', tags: ['crm', 'faq'] }
		await xwikiSearchMixin.methods.searchArticles.call(host, 'pricing', 6)
		expect(search).toHaveBeenCalledWith({
			q: 'pricing',
			space: 'Sales',
			tags: ['crm', 'faq'],
			limit: 6,
		})
	})
})
