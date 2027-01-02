/*!
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Rows as a semicolon CSV, as the Download buttons of the search queries,
 * the blast performance and the portal settings write them.
 *
 * @spec openspec/specs/pipeline/spec.md
 */

import { describe, expect, it } from 'vitest'
import { toCsv } from '../../src/services/csvExport.js'

describe('toCsv', () => {
	it('writes rows as semicolon CSV, quoting what needs it', () => {
		const csv = toCsv(
			[
				{ title: 'Garage "Bakker"', value: 9800 },
				{ title: 'Delta; BV', value: null },
			],
			['title', 'value'],
		)
		expect(csv).toBe('title;value\n"Garage ""Bakker""";9800\n"Delta; BV";')
	})

	it('quotes a value with a newline, and leaves a missing key empty', () => {
		const csv = toCsv([{ title: 'Line one\nline two' }], ['title', 'owner'])
		expect(csv).toBe('title;owner\n"Line one\nline two";')
	})

	it('writes only the header line for no rows', () => {
		expect(toCsv([], ['title', 'value'])).toBe('title;value')
	})
})
