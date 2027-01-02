/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * What the send-quote and letter dialogs share: the template state they start
 * with, the picker options and the label of the button that ends the dialog.
 *
 * @spec openspec/specs/client-letters/spec.md
 */

import { describe, expect, it } from 'vitest'
import mixin from '../../src/mixins/letterTemplateChoiceMixin.js'

describe('letterTemplateChoiceMixin', () => {
	it('starts loading, with no answer from filinq and no template chosen', () => {
		expect(mixin.data()).toEqual({
			loading: true,
			available: false,
			templates: [],
			templateId: null,
		})
	})

	it('offers each template by its id under its name', () => {
		const templates = [
			{ id: 't1', name: 'Quote', body: 'ignored' },
			{ id: 't2', name: 'Reminder' },
		]
		expect(mixin.computed.templateOptions.call({ templates })).toEqual([
			{ value: 't1', label: 'Quote' },
			{ value: 't2', label: 'Reminder' },
		])
	})

	it('says Cancel before the document is made and Close after', () => {
		const t = (_app, text) => text
		expect(mixin.computed.closeLabel.call({ t, result: null })).toBe('Cancel')
		expect(mixin.computed.closeLabel.call({ t, result: { id: 'd1' } })).toBe(
			'Close',
		)
	})
})
