/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Call first on the lead list: the declared Leads page opens on the Call
 * first sort unless the address names one (`defaultOrder`), and its Call
 * first chip applies that same sort. Leaving the chip hands the sort back to
 * the index page, which the library owns and tests.
 *
 * @spec openspec/specs/lead-management/spec.md#requirement-the-lead-list-shows-and-sorts-by-score-req-lscore-001
 */

import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'
import { CALL_FIRST_SORT } from '../../src/services/leadScore.js'

const manifest = JSON.parse(
	readFileSync(resolve(__dirname, '../../src/manifest.json'), 'utf8'),
)
const leads = manifest.pages.find((page) => page.id === 'Leads')

describe('Call first on the Leads page', () => {
	it('opens the list on the Call first sort', () => {
		expect(leads.type).toBe('index')
		expect(leads.config.defaultOrder).toEqual(CALL_FIRST_SORT)
	})

	it('has a Call first chip on the open leads with that sort', () => {
		const chip = leads.config.quickFilters.find(
			(filter) => filter.label === 'Call first',
		)
		expect(chip).toMatchObject({ filter: { status: 'open' }, showCount: true })
		expect(chip.sort).toEqual(CALL_FIRST_SORT)
	})
})
