/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Admin configuration is not in the operator's navigation: no menu entry of
 * the base manifest or of any fragment, in the main list or the gear foldout,
 * names one of the six surfaces that moved to the admin page.
 *
 * @spec openspec/specs/nav-ia-cleanup/spec.md#requirement-admin-configuration-lives-on-the-admin-page
 */

import { readdirSync, readFileSync } from 'node:fs'
import { describe, expect, it } from 'vitest'

const root = new URL('../../src/', import.meta.url)
const read = (path) => JSON.parse(readFileSync(new URL(path, root), 'utf8'))

/**
 * Every entry under any `menu` key of a manifest, children included.
 *
 * @param {unknown} node A manifest or part of one.
 * @param {Array<object>} out The entries found so far.
 * @return {Array<object>} The entries.
 */
function menuEntries(node, out = []) {
	if (Array.isArray(node)) {
		node.forEach((item) => menuEntries(item, out))
	} else if (node && typeof node === 'object') {
		for (const [key, value] of Object.entries(node)) {
			if (key === 'menu' && Array.isArray(value)) {
				const walk = (items) => items.forEach((item) => {
					if (item && typeof item === 'object') {
						out.push(item)
						walk(Array.isArray(item.children) ? item.children : [])
					}
				})
				walk(value)
			} else {
				menuEntries(value, out)
			}
		}
	}
	return out
}

const manifests = [
	read('manifest.json'),
	...readdirSync(new URL('manifest.d/', root))
		.filter((name) => name.endsWith('.json'))
		.map((name) => read(`manifest.d/${name}`)),
]
const entries = manifests.flatMap((manifest) => menuEntries(manifest))

const moved = [
	'Messaging',
	'CTI',
	'Betalingsmethoden',
	'POS betaalmethoden',
	'POS medewerkers',
	'POS rollen',
	'Payment methods',
	'POS tender types',
	'POS staff',
	'POS roles',
]

describe('Configuration is absent from the app navigation', () => {
	it('reads the menus of the base manifest and its fragments', () => {
		expect(entries.length).toBeGreaterThan(20)
	})

	it('has no entry named after a surface that moved to the admin page', () => {
		const named = entries.map((entry) => String(entry.label || '').trim())
		for (const label of moved) {
			expect(named, label).not.toContain(label)
		}
	})

	it('has no entry that opens a moved list', () => {
		const targets = entries.map((entry) => String(entry.route || entry.id || ''))
		for (const page of ['PosStaff', 'PosStaffDetail', 'PosRoles', 'PosRoleDetail', 'PosTenderTypes', 'PaymentProviders', 'Messaging', 'Cti']) {
			expect(targets, page).not.toContain(page)
		}
	})
})

describe('Configuration is present on the admin page', () => {
	const view = (path) => readFileSync(new URL(`views/settings/${path}`, root), 'utf8')

	it('mounts the connections and POS tabs on the admin page', () => {
		const settings = view('Settings.vue')
		expect(settings).toMatch(/<ConnectionsTab\b/)
		expect(settings).toMatch(/<PosTab\b/)
	})

	it('draws messaging, CTI and its event log on the connections tab', () => {
		const tab = view('tabs/ConnectionsTab.vue')
		for (const section of ['CtiSettings', 'CtiEventLog', 'MessagingSettings']) {
			expect(tab, section).toMatch(new RegExp(`<${section}\\b`))
		}
	})

	it('draws payment providers, tender types, roles and staff on the POS tab', () => {
		const tab = view('tabs/PosTab.vue')
		for (const section of ['PaymentSettingsForm', 'PosTenderTypeManager', 'PosRoleManager', 'PosStaffManager']) {
			expect(tab, section).toMatch(new RegExp(`<${section} v-if="isAdmin && isConfigured"`))
		}
	})
})
