/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Send quote picks the template the settings name as the default (an example
 * set names its own, zuidwaard: quote-zuidwaard), or the only one there is.
 *
 * @spec openspec/changes/archive/2026-12-11-quote-pdf-follows-the-board/specs/product-catalog-quoting/spec.md#requirement-the-quote-pdf-carries-what-board-docofferte-prints-req-qpdf-001
 */

import { describe, expect, it } from 'vitest'
import {
	DEFAULT_TEMPLATE_KEY,
	preselectedQuoteTemplate,
} from '../../src/services/quoteSettings.js'

const templates = [
	{ id: 't-1', name: 'Quote', slug: 'quote-default' },
	{ id: 't-2', name: 'Offerte Zuidwaard', slug: 'quote-zuidwaard' },
	{ id: 't-3', name: 'Letter' },
]

describe('preselectedQuoteTemplate', () => {
	it('picks the template whose slug the settings name', () => {
		expect(
			preselectedQuoteTemplate(templates, {
				[DEFAULT_TEMPLATE_KEY]: 'quote-zuidwaard',
			}),
		).toBe('t-2')
	})

	it('picks the only template there is, whatever the settings say', () => {
		expect(
			preselectedQuoteTemplate([templates[2]], {
				[DEFAULT_TEMPLATE_KEY]: 'quote-zuidwaard',
			}),
		).toBe('t-3')
	})

	it('leaves the choice to the user without a match, a setting or settings', () => {
		expect(
			preselectedQuoteTemplate(templates, {
				[DEFAULT_TEMPLATE_KEY]: 'quote-gone',
			}),
		).toBeNull()
		expect(
			preselectedQuoteTemplate(templates, { [DEFAULT_TEMPLATE_KEY]: '' }),
		).toBeNull()
		expect(preselectedQuoteTemplate(templates, null)).toBeNull()
		expect(preselectedQuoteTemplate([], null)).toBeNull()
	})
})
