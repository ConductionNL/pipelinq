/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * My work on a phone is the whole day's list (REQ-MOB-002): the phone list
 * sets its own row limit instead of the record list's default of five,
 * which showed five overdue leads and never today's follow-ups.
 *
 * @spec openspec/specs/mobile-experience/spec.md#requirement-my-work-works-as-a-phone-list-req-mob-002
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const manifest = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'src/manifest.json'), 'utf8'),
)
const config = manifest.pages.find((page) => page.id === 'MyWork').config
const phoneList = config.widgets.find((entry) => entry.id === 'my-items-phone')

describe('My work phone list', () => {
	it('shows more than the record list default of five rows', () => {
		expect(phoneList.content.limit).toBeGreaterThanOrEqual(100)
	})

	it('groups Today right after Overdue', () => {
		expect(phoneList.content.groupOrder.slice(0, 2)).toEqual(['late', 'today'])
	})
})
