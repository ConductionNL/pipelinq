/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Tickets list draws Type and Status as coloured pills, as board
 * PqTicketsSelection does ("Verzoek" and "Nieuw" on the primary-light ground,
 * "In behandeling" purple).
 *
 * THE FAILURE THIS GUARDS: as bare schema columns the enums fell back to the
 * badge's default tone, whose ground is barely visible, so the live list showed
 * "Verzoek"/"Nieuw" as plain words (live pixel pass live-pipelinq-5,
 * 7 Dec 2026). The test reads the manifest the page renders and the schema
 * the values come from, so a new type or status cannot ship without a tone.
 *
 * @spec openspec/specs/board-look/spec.md#REQ-BL-001
 */

import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'

const root = resolve(__dirname, '../..')
const manifest = JSON.parse(readFileSync(resolve(root, 'src/manifest.json'), 'utf8'))
const register = JSON.parse(
	readFileSync(
		resolve(root, 'lib/Settings/register.d/99-unify-ticket-supertype.json'),
		'utf8',
	),
)
const ticket = register.components.schemas.ticket.properties
const tones = [
	'default',
	'primary',
	'success',
	'warning',
	'error',
	'info',
	'purple',
	'teal',
]

/**
 * A column of the Tickets index page by key.
 *
 * @param {string} key The column key.
 * @return {object|string|undefined} The column.
 */
function column(key) {
	const page = manifest.pages.find((p) => p.id === 'Tickets')
	return page.config.columns.find(
		(c) => (typeof c === 'string' ? c : c.key) === key,
	)
}

describe('Tickets list Type and Status pills', () => {
	it.each(['ticketType', 'status'])('%s is a labelled badge column', (key) => {
		const col = column(key)
		expect(typeof col).toBe('object')
		expect(col.widget).toBe('badge')
		expect(col.formatter).toBe('enumLabel')
		expect(col.label).toBeTruthy()
	})

	it.each(['ticketType', 'status'])(
		'%s has a pill tone for every schema value',
		(key) => {
			const map = column(key).widgetProps.colorMap
			expect(Object.keys(map).sort()).toEqual([...ticket[key].enum].sort())
			Object.values(map).forEach((tone) => expect(tones).toContain(tone))
		},
	)

	it('draws the board tones', () => {
		expect(column('ticketType').widgetProps.colorMap.request).toBe('primary')
		expect(column('status').widgetProps.colorMap.new).toBe('primary')
		expect(column('status').widgetProps.colorMap.in_progress).toBe('purple')
	})
})
