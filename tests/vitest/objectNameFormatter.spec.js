/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Board PqSocialPost writes the post's campaign as its name. The page reads
 * the campaign through `_extend` (for its header line), so the data card got
 * the whole campaign object and drew every field of it. `objectName` reads an
 * extended reference as its name and leaves a plain id as it is.
 */

import { describe, expect, it } from 'vitest'
import { CELL_FORMATTERS, objectName } from '../../src/services/cellFormatters.js'

describe('objectName', () => {
	it('reads an extended reference as its name', () => {
		expect(
			objectName({ id: 'c-1', name: 'Afvalvrije week 2026', goal: 'x' }),
		).toBe('Afvalvrije week 2026')
	})

	it('falls back to the title, then to the name OpenRegister keeps in @self', () => {
		expect(objectName({ title: 'Zo scheidt u uw afval' })).toBe(
			'Zo scheidt u uw afval',
		)
		expect(objectName({ '@self': { name: 'Buurtnieuws' } })).toBe('Buurtnieuws')
	})

	it('leaves a plain id as it is, and an empty value empty', () => {
		expect(objectName('30f822cc')).toBe('30f822cc')
		expect(objectName(null)).toBe('')
		expect(objectName({ id: 'x' })).toBe('')
	})

	it('is registered for the manifest', () => {
		expect(CELL_FORMATTERS.objectName).toBe(objectName)
	})
})

describe('languageName', () => {
	it("names a language tag in the reader's language, capitalised", async () => {
		const { languageName } = await import('../../src/services/cellFormatters.js')
		expect(languageName('nl')).toMatch(/^(Dutch|Nederlands)$/)
		expect(languageName('')).toBe('')
	})

	it('keeps a tag it cannot name', async () => {
		const { languageName } = await import('../../src/services/cellFormatters.js')
		expect(languageName('zz-not-a-language-tag-x')).toBe(
			'zz-not-a-language-tag-x',
		)
	})
})
