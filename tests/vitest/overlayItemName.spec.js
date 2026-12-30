/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * How a structure overlay names a config item it patches, orders or removes:
 * a string is its own name, an object is named by its id, else its key, else
 * its label. Also the rating columns of the capability comparison, which end
 * with the unknown column and cannot be changed.
 *
 * @spec openspec/specs/navigation-ia/spec.md
 */

import { describe, expect, it } from 'vitest'
import { RATING_COLUMNS } from '../../src/utils/capabilityComparison.js'
import { overlayItemName } from '../../src/utils/structureProfile.js'

describe('overlayItemName', () => {
	it('names a string by itself', () => {
		expect(overlayItemName('tickets')).toBe('tickets')
	})

	it('names an object by its id, else its key, else its label', () => {
		expect(overlayItemName({ id: 'a', key: 'b', label: 'c' })).toBe('a')
		expect(overlayItemName({ key: 'b', label: 'c' })).toBe('b')
		expect(overlayItemName({ label: 'c' })).toBe('c')
	})

	it('gives no name to an item without one, or to nothing', () => {
		expect(overlayItemName({})).toBeUndefined()
		expect(overlayItemName(null)).toBeUndefined()
		expect(overlayItemName(undefined)).toBeUndefined()
	})
})

describe('RATING_COLUMNS', () => {
	it('ends with the unknown column and is frozen', () => {
		expect(RATING_COLUMNS.at(-1)).toBe('unknown')
		expect(new Set(RATING_COLUMNS).size).toBe(RATING_COLUMNS.length)
		expect(Object.isFrozen(RATING_COLUMNS)).toBe(true)
	})
})
