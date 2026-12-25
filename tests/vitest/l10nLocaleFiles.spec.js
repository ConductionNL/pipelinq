/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A shipped locale is a pair of files in the Nextcloud layout, and no code
 * names a locale, so a new language needs files only.
 *
 * @spec openspec/specs/register-i18n/spec.md#requirement-l10n-file-structure-must-follow-nextcloud-app-conventions
 */

import fs from 'node:fs'
import path from 'node:path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const L10N = path.join(ROOT, 'l10n')
const locales = fs
	.readdirSync(L10N)
	.filter((f) => f.endsWith('.json') && !f.startsWith('.'))
	.map((f) => f.replace(/\.json$/, ''))

describe('shipped locale files', () => {
	it('ships a nl, en, de, es, fr and it catalogue at least', () => {
		for (const locale of ['nl', 'en', 'de', 'es', 'fr', 'it']) {
			expect(locales).toContain(locale)
		}
	})

	it.each(locales)(
		'%s has a .js beside its .json in the same layout',
		(locale) => {
			const json = JSON.parse(
				fs.readFileSync(path.join(L10N, `${locale}.json`), 'utf8'),
			)
			expect(typeof json.translations).toBe('object')

			const js = fs.readFileSync(path.join(L10N, `${locale}.js`), 'utf8')
			expect(js.startsWith('OC.L10N.register(')).toBe(true)
			expect(js).toMatch(/"pipelinq"/)
			expect(js).toMatch(/"nplurals=\d+; plural=[^"]+"\s*\)\s*$/)
		},
	)

	it('names no locale in the code that loads translations', () => {
		const sources = [
			...fs
				.readdirSync(path.join(ROOT, 'src'))
				.filter((f) => f.endsWith('.js'))
				.map((f) => path.join(ROOT, 'src', f)),
			path.join(ROOT, 'lib/AppInfo/Application.php'),
		]
		for (const file of sources) {
			const text = fs.readFileSync(file, 'utf8')
			expect(text, file).not.toMatch(/l10n\/(nl|en|de|es|fr|it)\.(js|json)/)
		}
	})
})
