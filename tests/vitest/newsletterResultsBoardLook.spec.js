/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The site-traffic reads that fill the Attribution tab of the Blast
 * performance page.
 *
 * @spec openspec/specs/marketing/spec.md
 */

import { describe, expect, it } from 'vitest'
import { readTrafficRows } from '../../src/services/campaignTraffic.js'

describe('readTrafficRows', () => {
	const blasts = [
		{ id: 'a', name: 'A' },
		{ id: 'b', name: 'B' },
		{ id: 'c', name: 'C' },
		{ name: 'no id' },
	]

	it('reads the blasts a few at a time and keeps the list order', async () => {
		let inFlight = 0
		let peak = 0
		const delays = { a: 30, b: 5, c: 15 }
		const read = async (id) => {
			inFlight += 1
			peak = Math.max(peak, inFlight)
			await new Promise((done) => setTimeout(done, delays[id]))
			inFlight -= 1
			return {
				connected: true,
				campaign: `c-${id}`,
				email: { opened: 2, clicked: 1 },
				site: { sessions: id === 'b' ? 0 : 3 },
			}
		}
		const result = await readTrafficRows(blasts, read, 2)
		expect(peak).toBe(2)
		expect(result.asked).toBe(3)
		expect(result.answered).toBe(3)
		expect(result.connected).toBe(true)
		expect(result.rows.map((row) => row.id)).toEqual(['a', 'c'])
		expect(result.rows[0]).toMatchObject({
			name: 'A',
			campaign: 'c-a',
			opened: 2,
			clicked: 1,
			sessions: 3,
		})
	})

	it('stops asking once an answer says no portal is connected', async () => {
		const asked = []
		const read = async (id) => {
			asked.push(id)
			return { connected: false }
		}
		const result = await readTrafficRows(blasts, read, 1)
		expect(asked).toEqual(['a'])
		expect(result.connected).toBe(false)
		expect(result.rows).toEqual([])
	})

	it('counts a failed read as asked, not answered', async () => {
		const read = async () => {
			throw new Error('down')
		}
		const result = await readTrafficRows(blasts, read, 3)
		expect(result).toMatchObject({
			asked: 3,
			answered: 0,
			connected: null,
			rows: [],
		})
	})
})
