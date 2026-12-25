// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
import { describe, expect, it } from 'vitest'
import { listResults, summariseImpact } from '../../src/utils/clientDeleteImpact.js'

describe('clientDeleteImpact', () => {
	it('reads a results list or a bare array', () => {
		expect(listResults({ results: [1] })).toEqual([1])
		expect(listResults([2])).toEqual([2])
		expect(listResults(null)).toEqual([])
	})

	it('names contacts, open leads and open requests', () => {
		const out = summariseImpact({
			contacts: [{ name: 'Jan' }, { name: 'Els' }],
			leads: [
				{ title: 'Deal A', status: 'open' },
				{ title: 'Deal B', status: 'won' },
			],
			requests: [
				{ title: 'Q1', status: 'new' },
				{ title: 'Q2', status: 'closed' },
			],
		})
		expect(out.contacts).toEqual(['Jan', 'Els'])
		expect(out.leads).toEqual(['Deal A'])
		expect(out.requests).toEqual(['Q1'])
		expect(out.isEmpty).toBe(false)
	})

	it('is empty when nothing is linked', () => {
		expect(summariseImpact({}).isEmpty).toBe(true)
	})
})
