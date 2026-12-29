/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * Boards PqTask, PqZReport and PqSocialPost draw no follow row under the
 * header, as PqTicket does not. The simple profile turns it off on those
 * pages; the full profile keeps it.
 *
 * Boards PqCustomer, PqOrganisation and PqContactPerson draw none either, as
 * DqContact and DqOrganisation: the client and contact person pages too.
 *
 * @spec openspec/changes/detail-follow-row-off/specs/detail-pages/spec.md#requirement-simple-detail-pages-draw-no-follow-row
 * @spec openspec/changes/client-contact-follow-row-off/specs/detail-pages/spec.md#requirement-simple-client-and-contact-pages-draw-no-follow-row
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
const simple = build('menu-layout.simple.json')
const full = build('menu-layout.json')
function configOf(manifest, id) {
	return manifest.pages.find((page) => page.id === id).config
}

describe('detail pages without a follow row (PqTask, PqZReport, PqSocialPost)', () => {
	it.each(['TaskDetail', 'ZReportDetail', 'SocialPostDetail', 'TicketDetail'])(
		'%s draws no follow row in the simple profile',
		(id) => {
			expect(configOf(simple, id).follow).toBe(false)
		},
	)

	it.each(['TaskDetail', 'ZReportDetail', 'SocialPostDetail'])(
		'%s keeps its follow row in the full profile',
		(id) => {
			expect(configOf(full, id).follow).not.toBe(false)
		},
	)
})

describe('client and contact person pages without a follow row (PqCustomer, PqOrganisation, PqContactPerson)', () => {
	it.each(['ClientDetail', 'ContactDetail'])(
		'%s draws no follow row in the simple profile',
		(id) => {
			expect(configOf(simple, id).follow).toBe(false)
		},
	)

	it.each(['ClientDetail', 'ContactDetail'])(
		'%s keeps its follow row and its schema in the full profile',
		(id) => {
			expect(configOf(full, id).follow).not.toBe(false)
			expect(configOf(simple, id).schema).toBe(configOf(full, id).schema)
		},
	)
})
