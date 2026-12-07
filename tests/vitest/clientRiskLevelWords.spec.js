/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The clients list's Risico column writes the middle level as the board
 * PqCustomersSelection draws it ("Midden"), through its own key, so the shared
 * "Medium" key (lead score, campaign medium, relationship strength) keeps its
 * own translation.
 *
 * @spec openspec/specs/client-insight/spec.md#requirement-every-client-carries-a-risk-level-with-its-reasons-req-cin-001
 */

import fs from 'node:fs'
import path from 'node:path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const readJson = (...parts) => JSON.parse(fs.readFileSync(path.join(ROOT, ...parts), 'utf8'))

const manifest = readJson('src', 'manifest.json')
const EN = readJson('l10n', 'source', 'en.json').translations
const NL = readJson('l10n', 'source', 'nl.json').translations

/**
 * Every column in the manifest whose key is churnRisk.level.
 *
 * @param {*} node A manifest node.
 * @param {Array<object>} found The columns found so far.
 * @return {Array<object>} The columns.
 */
function riskColumns(node, found = []) {
	if (Array.isArray(node)) {
		node.forEach((item) => riskColumns(item, found))
	} else if (node && typeof node === 'object') {
		if (node.key === 'churnRisk.level' && node.enumLabels) {
			found.push(node)
		}
		Object.values(node).forEach((value) => riskColumns(value, found))
	}
	return found
}

describe('clients list risk level in words', () => {
	const columns = riskColumns(manifest)

	it('has a risk column with labels', () => {
		expect(columns.length).toBeGreaterThan(0)
	})

	it('reads Laag / Midden / Hoog in Dutch and Low / Medium / High in English', () => {
		for (const column of columns) {
			const { low, medium, high } = column.enumLabels
			expect([NL[low], NL[medium], NL[high]]).toEqual(['Laag', 'Midden', 'Hoog'])
			expect([EN[low], EN[medium], EN[high]]).toEqual(['Low', 'Medium', 'High'])
		}
	})

	it('leaves the shared Medium key alone', () => {
		expect(NL.Medium).toBe('Gemiddeld')
		for (const column of columns) {
			expect(column.enumLabels.medium).not.toBe('Medium')
		}
	})
})
