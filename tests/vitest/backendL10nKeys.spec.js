/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The backend key scanner: which catalogue keys the server can translate, and
 * every t()/n() call whose key is not written at the call declared with where
 * its keys come from. It runs before any key leaves l10n/<lang>.json, so a key
 * the server translates is never dropped.
 *
 * @spec FINISH-ORDER.md DECISIONS 29 Nov 2026 (fleet backend l10n catalogue size, option (a): a scanner for dynamically translated backend keys first)
 */

import { createRequire } from 'module'
import path from 'path'
import { describe, expect, it } from 'vitest'

const require = createRequire(import.meta.url)
const {
	backendKeys,
	dynamicSitesIn,
	literalsIn,
	pluralForms,
	scan,
	siteProblems,
} = require('../../scripts/backend-l10n-keys.js')

const ROOT = path.resolve(__dirname, '..', '..')

describe('literalsIn', () => {
	it('reads PHP single- and double-quoted strings with their escapes', () => {
		const found = literalsIn(
			String.raw`$l->t('It\'s done'); $x = "Say \"yes\"";`,
		)
		expect(found.has("It's done")).toBe(true)
		expect(found.has('Say "yes"')).toBe(true)
	})

	it('reads JSON strings and XML element text', () => {
		const found = literalsIn('{"title": "Cases"}\n<name>Case handling</name>')
		expect(found.has('Cases')).toBe(true)
		expect(found.has('Case handling')).toBe(true)
	})
})

describe('backendKeys', () => {
	it('keeps the keys the server tree writes and drops the rest', () => {
		const keys = backendKeys(
			['Save', 'Only the browser says this'],
			new Set(['Save']),
		)
		expect(keys).toEqual(['Save'])
	})

	it('keeps a plural key only when both forms are written', () => {
		const plural = '_%n case_::_%n cases_'
		expect(pluralForms(plural)).toEqual(['%n case', '%n cases'])
		expect(backendKeys([plural], new Set(['%n case', '%n cases']))).toEqual([
			plural,
		])
		expect(backendKeys([plural], new Set(['%n case']))).toEqual([])
	})
})

describe('dynamicSitesIn', () => {
	it('finds a t() whose key is a variable, and names it by method and expression', () => {
		const php =
			'class A {\n\tpublic function say(string $text): string {\n\t\treturn $this->l10n->t($text);\n\t}\n}\n'
		expect(dynamicSitesIn('lib/A.php', php)).toEqual([
			{ site: 'lib/A.php::say::$text', line: 3 },
		])
	})

	it('passes a literal key, positional or named, and a call without arguments', () => {
		const php =
			"$this->l10n->t('Save'); $this->l10n->t(text: 'Open'); $l->n('%n case', '%n cases', 2); $x->t();"
		expect(dynamicSitesIn('lib/B.php', php)).toEqual([])
	})

	it('reads the whole first argument, nested brackets included', () => {
		const php =
			"function monthName() { return $this->l10n->t($names[(int)$date->format('n')]); }"
		expect(dynamicSitesIn('lib/C.php', php)[0].site).toBe(
			"lib/C.php::monthName::$names[(int)$date->format('n')]",
		)
	})
})

describe('siteProblems', () => {
	const found = [{ site: 'lib/A.php::say::$text', line: 3 }]

	it('fails a site nobody declared', () => {
		expect(siteProblems(found, {})).toHaveLength(1)
	})

	it('fails a declared site that is gone from the code', () => {
		expect(
			siteProblems([], { 'lib/A.php::say::$text': { source: 'tree' } }),
		).toHaveLength(1)
	})

	it('fails an external site that lists no keys, and passes one that does', () => {
		expect(
			siteProblems(found, { 'lib/A.php::say::$text': { source: 'external' } }),
		).toHaveLength(1)
		expect(
			siteProblems(found, {
				'lib/A.php::say::$text': { source: 'external', keys: ['Hello'] },
			}),
		).toEqual([])
	})
})

describe('the app as it ships', () => {
	const result = scan(ROOT)

	it('declares every dynamic t()/n() site', () => {
		expect(result.problems).toEqual([])
	})

	it('counts the strings PHP renders on every page as backend keys', () => {
		// The dashboard widget title is what makes every Dashboard render
		// decode the catalogue (perf-K2, 29 Nov 2026).
		expect(result.keys).toContain('My Leads')
		expect(result.keys).toContain('Create Lead')
		// A key PHP translates through a variable, from a constant.
		expect(result.keys).toContain('Converted to case')
		expect(result.keys.length).toBeLessThan(result.total)
	})
})
