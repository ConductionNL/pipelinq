// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The client page's header line says since when the organisation is a
 * client (board conduction/PqCustomer: "Klant sinds maart 2024"), read from
 * customerSince, and falls back to the record's creation date without it.
 *
 * @spec openspec/specs/client-management/spec.md
 */

import { resolveHeaderMeta } from '@conduction/nextcloud-vue/src/utils/headerMeta.js'
import { evaluateVisibleWhenLocal } from '@conduction/nextcloud-vue/src/utils/visibleWhen.js'
import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'

function read(file) {
	return JSON.parse(readFileSync(resolve(__dirname, '../..', file), 'utf8'))
}

const detail = read('src/manifest.json').pages.find((p) => p.id === 'ClientDetail')
const nl = read('l10n/source/nl.json').translations

describe('client page header line', () => {
	it('reads customerSince when the client has one', () => {
		expect(detail.config.headerMetaWhen).toEqual([
			{
				when: { field: 'customerSince', op: 'notEmpty' },
				text: 'Client since {customerSince|longdate:year} · {address}',
			},
		])
	})

	it('keeps the creation date for a client without customerSince', () => {
		expect(detail.config.headerMeta).toBe(
			'Client since {@self.created|date} · {address}',
		)
	})

	it('has a Dutch line for both forms', () => {
		for (const entry of [
			...detail.config.headerMetaWhen.map((rule) => rule.text),
			detail.config.headerMeta,
		]) {
			expect(nl[entry]).toMatch(/^Klant sinds /)
		}
	})

	it('writes the month and year of customerSince, and skips the rule without it', () => {
		const rule = detail.config.headerMetaWhen[0]
		const client = { customerSince: '2024-03-01', address: 'Raadhuisplein 1' }
		expect(evaluateVisibleWhenLocal(rule.when, client)).toBe(true)
		expect(
			evaluateVisibleWhenLocal(rule.when, { address: 'Raadhuisplein 1' }),
		).toBe(false)
		const line = resolveHeaderMeta(rule.text, client, {
			now: new Date('2026-12-20T09:00:00Z'),
		})
		expect(line).toMatch(/2024/)
		expect(line).toMatch(/Raadhuisplein 1$/)
	})

	it('names a field the client schema has', () => {
		const schema = read('lib/Settings/register.d/21-client-since.json')
			.components.schemas.client
		expect(schema.properties.customerSince.format).toBe('date')
	})
})
