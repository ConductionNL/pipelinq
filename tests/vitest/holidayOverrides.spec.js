/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Own closing days in sla_tenant_holiday_overrides, under '*', with every
 * other key kept.
 *
 * @spec openspec/specs/sla-engine-and-escalation/spec.md#requirement-an-admin-keeps-the-closing-days-on-the-admin-page
 */

import { describe, expect, it } from 'vitest'
import {
	addOwnDay,
	isoDay,
	parseOverrides,
	removeOwnDay,
} from '../../src/services/holidayOverrides.js'

describe('own closing days', () => {
	it('reads anything but a JSON object as no overrides', () => {
		for (const raw of ['', null, undefined, 'nope', '[]', '3']) {
			expect(parseOverrides(raw)).toEqual({})
		}
	})

	it('adds a day under * in date order, keeps other keys and does not repeat it', () => {
		let raw = JSON.stringify({
			'nl-feestdagen-rijksoverheid': [{ date: '12-24' }],
		})
		raw = addOwnDay(raw, { date: '2027-05-14', name: ' Zuiddrechtse Dag ' })
		raw = addOwnDay(raw, { date: '2027-01-02', name: 'Brugdag' })
		raw = addOwnDay(raw, { date: '2027-05-14', name: 'Zuiddrechtse Dag' })
		expect(JSON.parse(raw)).toEqual({
			'nl-feestdagen-rijksoverheid': [{ date: '12-24' }],
			'*': [
				{ date: '2027-01-02', name: 'Brugdag' },
				{ date: '2027-05-14', name: 'Zuiddrechtse Dag' },
			],
		})
	})

	it('removes a dated day and a yearly day as listed', () => {
		const raw = JSON.stringify({
			'*': [
				{ date: '2027-05-14', name: 'Zuiddrechtse Dag' },
				{ date: '12-24', name: 'Kerstavond' },
			],
		})
		expect(
			JSON.parse(
				removeOwnDay(raw, { date: '2027-05-14', name: 'Zuiddrechtse Dag' }),
			)['*'],
		).toEqual([{ date: '12-24', name: 'Kerstavond' }])
		expect(
			JSON.parse(
				removeOwnDay(raw, { date: '2026-12-24', name: 'Kerstavond' }),
			)['*'],
		).toEqual([{ date: '2027-05-14', name: 'Zuiddrechtse Dag' }])
	})

	it('writes a picked date as a local YYYY-MM-DD', () => {
		expect(isoDay(new Date(2027, 4, 4))).toBe('2027-05-04')
	})
})
