/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * Board PqEditTicket draws Kanaal as a select in words (Telefoon, E-mail,
 * Balie, ...); the simple ticket page's edit form had a free text field. The
 * override gives it one code per word; the schema's x-enum-labels name each
 * code, so every option reads as a word in both languages.
 *
 * @spec openspec/specs/request-management/spec.md
 */

import { buildManifest } from '@conduction/nextcloud-vue/src/utils/buildManifest.js'
import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'
import { applyMenuModules } from '../../src/utils/menuModules.js'
import { buildProfiledManifest } from '../../src/utils/structureProfile.js'

const ROOT = path.resolve(__dirname, '../..')
function readJson(...parts) {
	return JSON.parse(fs.readFileSync(path.join(ROOT, ...parts), 'utf8'))
}
const fragments = fs
	.readdirSync(path.join(ROOT, 'src', 'manifest.d'))
	.filter((name) => name.endsWith('.json'))
	.sort()
	.map((name) => readJson('src', 'manifest.d', name))
function build(layout) {
	return buildProfiledManifest(
		buildManifest,
		readJson('src', 'manifest.json'),
		fragments,
		applyMenuModules(readJson('src', layout), []),
	)
}
/**
 * @return {object} The simple ticket page's edit override for channel.
 */
function channelOverride() {
	return build('menu-layout.simple.json').pages.find(
		(page) => page.id === 'TicketDetail',
	).config.fieldOverrides.channel
}
const channelLabels = readJson(
	'lib',
	'Settings',
	'register.d',
	'99-zz-readable-values.json',
).components.schemas.ticket.properties.channel['x-enum-labels']

describe('the ticket edit form channel (PqEditTicket)', () => {
	it('is a select', () => {
		expect(channelOverride().widget).toBe('select')
	})

	it('offers only codes the schema names in words, one per word', () => {
		const codes = channelOverride().enum
		for (const code of codes) {
			expect(channelLabels[code], code).toBeTruthy()
		}
		const words = codes.map((code) => channelLabels[code])
		expect(new Set(words).size).toBe(words.length)
	})

	it('reads every option in Dutch', () => {
		const nl = readJson('l10n', 'source', 'nl.json').translations
		for (const code of channelOverride().enum) {
			expect(nl[channelLabels[code]], channelLabels[code]).toBeTruthy()
		}
	})

	it('keeps the other words of a stored code readable', () => {
		for (const code of ['telefoon', 'balie', 'brief', 'website']) {
			expect(channelLabels[code], code).toBeTruthy()
		}
	})
})
