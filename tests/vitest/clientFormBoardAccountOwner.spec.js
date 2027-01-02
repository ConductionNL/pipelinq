/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Board PqNewCustomer draws Accounteigenaar in the form itself, under Type,
 * with its note: "De collega die verantwoordelijk is voor deze klant. Staat
 * standaard op jou en beperkt niet wie de klant mag zien."
 *
 * THE FAILURE THIS GUARDS: the live dialog kept the account owner under
 * More details, so a new client's owner was out of sight (pixel pass
 * live-pipelinq-5, 7 Dec 2026, "PqNewCustomer: ... Accounteigenaar"). The
 * test reads the template the dialog renders and the Dutch catalogue.
 *
 * @spec openspec/specs/board-look/spec.md#REQ-BL-001
 */

import { readFileSync } from 'fs'
import { resolve } from 'path'
import { describe, expect, it } from 'vitest'
import { fold } from './support/foldSource.js'

const source = readFileSync(
	resolve(__dirname, '../../src/views/clients/ClientForm.vue'),
	'utf8',
)
const board = source.slice(
	source.indexOf('v-if="boardLayout"'),
	source.indexOf('<div v-else'),
)
const nl = JSON.parse(
	readFileSync(resolve(__dirname, '../../l10n/source/nl.json'), 'utf8'),
).translations
const NOTE =
	'The colleague responsible for this client. Set to you by default; it does not limit who may see the client.'

describe('new client board form: account owner (PqNewCustomer)', () => {
	it('draws the account owner under Type and before Name, not under More details', () => {
		const owner = board.indexOf('data-testid="client-board-account-owner"')
		expect(owner).toBeGreaterThan(board.indexOf('</fieldset>'))
		expect(owner).toBeLessThan(board.indexOf('id="client-board-name"'))
		const more = board.slice(
			board.indexOf('<details'),
			board.indexOf('</details>'),
		)
		expect(more).not.toContain('client-account-owner-select')
	})

	it("says what the account owner means, in the board's Dutch", () => {
		expect(fold(board)).toContain(`t('pipelinq', '${NOTE}')`)
		expect(nl[NOTE]).toBe(
			'De collega die verantwoordelijk is voor deze klant. Staat standaard op jou en beperkt niet wie de klant mag zien.',
		)
		expect(nl['Account owner']).toBe('Accounteigenaar')
	})

	it('still starts on the person filling in the form', () => {
		expect(source).toContain('accountOwner: currentUser()?.uid || null')
	})
})
