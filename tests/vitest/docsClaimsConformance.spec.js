/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The README, info.xml and docs folders make only the claims the
 * docs-product-pages-conformance spec allows.
 *
 * @spec openspec/specs/docs-product-pages-conformance/spec.md
 */

import fs from 'node:fs'
import path from 'node:path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const read = (...parts) => fs.readFileSync(path.join(ROOT, ...parts), 'utf8')
const readme = read('README.md')
const infoXml = read('appinfo/info.xml')

describe('docs folders', () => {
	it('keeps the architecture, development, design and market notes under docs/Technical', () => {
		for (const name of [
			'architecture.md',
			'development.md',
			'design-references.md',
			'market-analysis.md',
		]) {
			expect(
				fs.existsSync(path.join(ROOT, 'docs/Technical', name)),
				name,
			).toBe(true)
		}
	})

	it('keeps the use-case and integration stubs as drafts', () => {
		for (const dir of ['UseCases', 'Integrations']) {
			const page = read('docs', dir, 'index.md')
			expect(page.split('---')[1], dir).toMatch(/^draft: true$/m)
		}
	})
})

describe('README and info.xml claims', () => {
	it('attributes Unified Search to OpenRegister', () => {
		const entry = readme
			.split('\n')
			.find((line) => line.includes('**Unified Search**'))
		expect(entry).toMatch(/via \[OpenRegister\]/)
	})

	it('presents the request-to-case bridge as in development', () => {
		const entry = readme
			.split('\n')
			.find((line) => line.includes('**Request-to-Case Bridge**'))
		expect(entry).toContain('*(in development)*')
		expect(entry).toContain('semantic-handoff-emit')
		expect(infoXml).toMatch(
			/bridge is in development \(openspec change `semantic-handoff-emit`\)/,
		)
	})

	it('claims no CSV import and keeps vCard claims only while code backs them', () => {
		expect(`${readme}\n${infoXml}`).not.toMatch(
			/csv[ -]import|import(?:s|ing)? (?:from )?csv/i,
		)
		expect(infoXml).toMatch(/vCard contact import and export/)
		expect(
			fs.existsSync(
				path.join(ROOT, 'lib/Service/ContactVcardWriterService.php'),
			),
		).toBe(true)
	})

	it('states the EUPL-1.2 licence and claims no AGPL for the project', () => {
		expect(readme).toContain('license-EUPL--1.2')
		expect(readme).toContain('licensed under the [EUPL-1.2]')
		expect(infoXml).toContain('EUPL-1.2')
		expect(infoXml).not.toMatch(/agpl/i)
		const claims = readme
			.split('\n')
			.filter(
				(line) =>
					/agpl/i.test(line) && /project|this app|pipelinq is/i.test(line),
			)
		expect(claims).toEqual([])
	})
})

describe('docs/features.json', () => {
	it('describes the shipped kcc-werkplek surface', () => {
		const find = (node) => {
			if (Array.isArray(node)) return node.map(find).find(Boolean)
			if (node && typeof node === 'object') {
				return node.slug === 'kcc-werkplek'
					? node
					: Object.values(node).map(find).find(Boolean)
			}
			return undefined
		}
		const entry = find(JSON.parse(read('docs/features.json')))
		expect(entry).toBeDefined()
		expect(JSON.stringify(entry)).not.toMatch(
			/not yet implemented|no UI surface/i,
		)
		expect(entry.status).toBe('stable')
	})
})
