/*!
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The row a compact lead list widget draws: the title, and the facts joined
 * on one line without the empty ones.
 *
 * @spec exclude shared widget helper; no requirement governs it
 */

import { describe, expect, it } from 'vitest'
import { leadListRow } from '../../src/views/widgets/leadListRow.js'

describe('leadListRow', () => {
	it('joins the facts and leaves the empty ones out', () => {
		const row = leadListRow({ id: 'l1', title: 'Offer' }, ['Acme', '', 'Proposal'])

		expect(row).toEqual({ id: 'l1', mainText: 'Offer', subText: 'Acme · Proposal' })
	})

	it('names a lead without a title and gives no line without facts', () => {
		const row = leadListRow({ id: 'l2', title: { nl: '' } }, ['', ''])

		expect(row.mainText).toBe('Untitled lead')
		expect(row.subText).toBe('')
	})
})
