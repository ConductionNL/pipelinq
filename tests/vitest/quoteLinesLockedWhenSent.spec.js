// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A quote that is no longer a draft cannot be edited: the Lines list on the
 * quote page offers no Add product, no Add own line, no edit, delete or
 * reorder once the quote is sent, and shows why instead
 * (product-catalog-quoting, editing-locked-for-non-concept-quotes).
 *
 * The lock is CnObjectListWidget's `content.editableWhen`, evaluated by the
 * library against the page's record with the same local evaluator this spec
 * imports, so the verdict below is the one the page renders.
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md
 */

import { evaluateVisibleWhenLocal } from '@conduction/nextcloud-vue/dist/esm/utils/visibleWhen.js'
import { describe, expect, it } from 'vitest'
import en from '../../l10n/source/en.json'
import nl from '../../l10n/source/nl.json'
import quotes from '../../src/manifest.d/82-quotes.json'

const widgets = quotes.pages.flatMap(
	(page) => (page.config && page.config.widgets) || [],
)
const lines = widgets.find((widget) => widget.id === 'quote-lines')

describe('quote lines are locked once the quote is sent', () => {
	it('the quote page has a Lines list with Add product and Add own line', () => {
		expect(lines).toBeDefined()
		expect(lines.content.addLabel).toBe('Add product')
		expect(lines.content.addActions.map((action) => action.label)).toContain(
			'Add own line',
		)
	})

	it('the list is editable only while the quote is a draft', () => {
		expect(lines.content.editableWhen).toEqual({
			field: 'status',
			op: 'eq',
			value: 'draft',
		})
	})

	it.each(['draft'])('a %s quote keeps its lines editable', (status) => {
		expect(
			evaluateVisibleWhenLocal(lines.content.editableWhen, { status }),
		).toBe(true)
	})

	it.each(['sent', 'accepted', 'rejected', 'expired', 'cancelled'])(
		'a %s quote locks its lines',
		(status) => {
			expect(
				evaluateVisibleWhenLocal(lines.content.editableWhen, { status }),
			).toBe(false)
		},
	)

	it('says why the lines are locked, in English and Dutch', () => {
		const note = lines.content.lockedNote
		expect(note).toBe(
			'This quote is sent and cannot be edited. Create a new version to make changes.',
		)
		expect(en.translations[note]).toBe(note)
		expect(nl.translations[note]).toBeTruthy()
		expect(nl.translations[note]).not.toBe(note)
	})
})
