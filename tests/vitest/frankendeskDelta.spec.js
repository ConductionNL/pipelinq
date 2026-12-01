/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The frankendesk example set's manifest_delta, merged over the simple
 * profile's menu, gives the navigation of board frankendesk/Sidebar.
 *
 * @spec openspec/changes/frankendesk-navigation/specs/example-data/spec.md
 */

import { describe, expect, it, vi } from 'vitest'

vi.mock('@conduction/nextcloud-vue', async () => {
	const { mergeManifestDelta } =
		await import('@conduction/nextcloud-vue/src/utils/mergeManifestDelta.js')
	return { mergeManifestDelta }
})

const { applyInstanceDelta } = await import('../../src/services/instanceDelta.js')
const simple = (await import('../../src/menu-layout.simple.json')).default
const set = (await import('../../lib/Settings/example-sets/frankendesk.json')).default

/**
 * @return {object} The set's delta.
 */
function delta() {
	return JSON.parse(set.appConfig.find((entry) => entry.key === 'manifest_delta').value)
}

describe('frankendesk navigation', () => {
	it('shows the board menu in the board order', () => {
		const merged = applyInstanceDelta({ menu: simple.menu, nav: simple.nav, pages: [{ id: 'Clients', title: 'Clients' }] }, delta())
		const labels = merged.menu
			.filter((item) => item.section !== 'footer')
			.sort((a, b) => a.order - b.order)
			.map((item) => item.label)
		expect(labels).toEqual([
			'Dashboard',
			'Mijn opvolging',
			'Opvolging team',
			'Relaties',
			'Organisaties',
			'Personen',
			'Contactmomenten',
			'Trajecten',
			'Onboardings',
			'Verlengingen',
		])
		const byId = Object.fromEntries(merged.menu.map((item) => [item.id, item]))
		expect(byId.MyWork.label).toBe('Mijn opvolging')
		expect(byId.Queue.label).toBe('Opvolging team')
		expect(byId.RenewalsMenu.query).toEqual({ status: 'expiring' })
		expect(merged.nav.primaryAction.label).toBe('Nieuw contactmoment')
		expect(merged.nav.primaryAction.action.target).toBe('RequestCreateDialog')
		expect(merged.pages[0].title).toBe('Relaties')
	})
})
