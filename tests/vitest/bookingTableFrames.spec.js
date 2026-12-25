/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Boards PqResource (Werktijden, Vakanties) and PqService (Opbouw in
 * stappen) draw a table inside a card as a flat frame: a hairline, 8px
 * corners, no shadow. Live drew a raised 12px card in the card (the library
 * table.css shadow, the board look's 12px large radius). Read as text.
 *
 * @spec openspec/specs/appointment-booking/spec.md#requirement-a-table-inside-a-booking-card-is-a-flat-frame
 */

import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'

/**
 * The `.viewTableContainer` rule body of a stylesheet text.
 *
 * @param {string} css The stylesheet text.
 * @return {string} The rule body, or '' when it has none.
 */
function ruleIn(css) {
	const start = css.indexOf('.viewTableContainer {')
	return start < 0 ? '' : css.slice(start, css.indexOf('}', start))
}

/**
 * The `.viewTableContainer` rules of a view: those of the scoped stylesheets
 * it loads by `src` first, then its own scoped rule, which wins.
 *
 * @param {string} file The view under src/views/bookings.
 * @return {string} The rule bodies in cascade order.
 */
function frameRule(file) {
	const dir = resolve(__dirname, '../../src/views/bookings')
	const src = readFileSync(resolve(dir, file), 'utf8')
	const loaded = [...src.matchAll(/<style scoped src="([^"]+)"/g)].map((m) =>
		ruleIn(readFileSync(resolve(dir, m[1]), 'utf8')),
	)
	return [...loaded, ruleIn(src.slice(src.indexOf('<style scoped>')))].join('\n')
}

/**
 * The value a property ends up with: its last declaration in the rules.
 *
 * @param {string} rules The rule bodies in cascade order.
 * @param {string} property The CSS property.
 * @return {string|undefined} The winning value.
 */
function winning(rules, property) {
	const found = [
		...rules.matchAll(new RegExp(`(?:^|[\\s;{])${property}:\\s*([^;]+);`, 'g')),
	]
	return found.at(-1)?.[1]
}

describe('the booking table frames', () => {
	for (const file of ['ResourceDetail.vue', 'ServiceDetail.vue']) {
		it(`draws ${file}'s table frame flat with 8px corners`, () => {
			const rules = frameRule(file)
			expect(winning(rules, 'border-radius')).toBe('8px')
			expect(winning(rules, 'box-shadow')).toBe('none')
			expect(winning(rules, 'border')).toBe('1px solid var(--color-border)')
		})
	}
})
