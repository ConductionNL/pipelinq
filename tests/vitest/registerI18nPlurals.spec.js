/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The overdue wording and the pipeline delete warning take their plural from
 * the Dutch catalogue: one form for exactly one, another for the rest.
 *
 * @spec openspec/specs/register-i18n/spec.md#requirement-plural-forms-must-be-handled-correctly-for-dutch-and-english
 */

import fs from 'node:fs'
import path from 'node:path'
import { beforeAll, describe, expect, it, vi } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const nl = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'l10n/source/nl.json'), 'utf8'),
).translations

/**
 * n() as Nextcloud runs it: the forms come from the combined catalogue key.
 *
 * @param {string} app The app id.
 * @param {string} one The singular source.
 * @param {string} other The plural source.
 * @param {number} count The count.
 * @param {object} vars The placeholders.
 * @return {string} The Dutch words.
 */
function dutchN(app, one, other, count, vars = {}) {
	const forms = nl[`_${one}_::_${other}_`]
	if (!Array.isArray(forms)) return `MISSING ${one}`
	return forms[count === 1 ? 0 : 1]
		.replace('%n', String(count))
		.replace(/\{(\w+)\}/g, (whole, key) =>
			key in vars ? String(vars[key]) : whole,
		)
}

vi.mock('@nextcloud/l10n', () => ({
	translatePlural: (...args) => globalThis.dutchN(...args),
	translate: (app, text) => globalThis.dutchT(text),
}))

let worklist

beforeAll(async () => {
	globalThis.dutchN = dutchN
	globalThis.dutchT = (text) => nl[text] ?? text
	worklist = await import('../../src/views/widgets/worklistWidget.js')
})

describe('Plural form for overdue days', () => {
	const now = new Date('2026-12-23T10:00:00Z')

	it('says "dag te laat" for one day and "dagen te laat" for more', () => {
		expect(worklist.requestDueText('2026-12-22', now)).toBe('1 dag te laat')
		expect(worklist.requestDueText('2026-12-20', now)).toBe('3 dagen te laat')
	})

	it('keeps the combined catalogue key for the overdue forms', () => {
		expect(nl['_%n day overdue_::_%n days overdue_']).toEqual([
			'%n dag te laat',
			'%n dagen te laat',
		])
	})
})

describe('Plural forms in confirmation dialogs', () => {
	const one =
		'This pipeline has {count} stage. All stage configuration will be lost.'
	const other =
		'This pipeline has {count} stages. All stage configuration will be lost.'

	it('asks for the combined key in the delete pipeline dialog', () => {
		const source = fs.readFileSync(
			path.join(ROOT, 'src/dialogs/DeletePipelineDialog.vue'),
			'utf8',
		)
		expect(source).toContain(`'${one}'`)
		expect(source).toContain(`'${other}'`)
	})

	it('warns in the singular for one stage and the plural for more', () => {
		expect(dutchN('pipelinq', one, other, 1, { count: 1 })).toBe(
			'Deze pipeline heeft 1 fase. Alle faseconfiguratie gaat verloren.',
		)
		expect(dutchN('pipelinq', one, other, 4, { count: 4 })).toBe(
			'Deze pipeline heeft 4 fasen. Alle faseconfiguratie gaat verloren.',
		)
	})
})
