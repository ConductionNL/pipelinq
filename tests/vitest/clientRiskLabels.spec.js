/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Risk column of the clients list reads Laag / Midden / Hoog in Dutch, as
 * board PqCustomersSelection draws it.
 *
 * THE FAILURE THIS GUARDS: the middle level was labelled with the shared
 * "Medium" key, whose Dutch is "Gemiddeld" (right for averages and lead
 * scores, wrong for a risk level), so the list said "Gemiddeld" where the
 * board says "Midden" (live pixel pass live-pipelinq-5, 7 Dec 2026). The
 * risk level has its own key now; the test reads the manifest and the
 * catalogue the page renders with.
 *
 * @spec openspec/specs/board-look/spec.md#REQ-BL-001
 */

import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'

const root = resolve(__dirname, '../..')
const manifest = JSON.parse(readFileSync(resolve(root, 'src/manifest.json'), 'utf8'))
const nl = JSON.parse(
	readFileSync(resolve(root, 'l10n/source/nl.json'), 'utf8'),
).translations

/**
 * The churn-risk column of the clients index page.
 *
 * @return {object|undefined} The column.
 */
function riskColumn() {
	for (const page of manifest.pages) {
		const col = (page.config?.columns || []).find(
			(c) => typeof c === 'object' && c.key === 'churnRisk.level',
		)
		if (col) {
			return col
		}
	}
	return undefined
}

describe('client risk labels', () => {
	it('reads Laag / Midden / Hoog in Dutch', () => {
		const labels = riskColumn().enumLabels
		expect(nl[labels.low]).toBe('Laag')
		expect(nl[labels.medium]).toBe('Midden')
		expect(nl[labels.high]).toBe('Hoog')
	})

	it('leaves the shared Medium key for averages and scores', () => {
		expect(nl.Medium).toBe('Gemiddeld')
	})
})
