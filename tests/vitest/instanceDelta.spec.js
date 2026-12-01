/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The install's own manifest delta (app setting `manifest_delta`) renames and
 * removes menu items and retitles pages, and never stops the app from booting.
 * mergeManifestDelta is the library's real module, loaded from its file.
 *
 * @spec openspec/changes/instance-manifest-delta/specs/navigation-ia/spec.md
 */

import { describe, expect, it, vi } from 'vitest'

vi.mock('@conduction/nextcloud-vue', async () => {
	const { mergeManifestDelta } =
		await import('@conduction/nextcloud-vue/src/utils/mergeManifestDelta.js')
	return { mergeManifestDelta }
})

const { applyInstanceDelta } = await import('../../src/services/instanceDelta.js')

/**
 * @return {object} A small built manifest.
 */
function manifest() {
	return {
		menu: [
			{ id: 'Clients', label: 'Residents and businesses', route: 'Clients' },
			{ id: 'OrganisationsMenu', label: 'Organisations', route: 'Clients', query: { type: 'organization' } },
			{ id: 'AppointmentsMenu', label: 'Appointments', route: 'Bookings' },
		],
		pages: [{ id: 'Clients', route: '/clients', title: 'Residents and businesses', config: { schema: 'client' } }],
	}
}

describe('applyInstanceDelta', () => {
	it('renames, filters and removes menu items and retitles a page', () => {
		const merged = applyInstanceDelta(manifest(), {
			menu: [
				{ id: 'Clients', label: 'Personen', query: { type: 'person' } },
				{ id: 'OrganisationsMenu', label: 'Ondernemingen' },
				{ id: 'AppointmentsMenu', $op: 'remove' },
			],
			pages: [{ id: 'Clients', title: 'Relaties' }],
		})

		expect(merged.menu.map((item) => item.label)).toEqual(['Personen', 'Ondernemingen'])
		expect(merged.menu[0].query).toEqual({ type: 'person' })
		expect(merged.menu[1].query).toEqual({ type: 'organization' })
		expect(merged.pages[0].title).toBe('Relaties')
		expect(merged.pages[0].config).toEqual({ schema: 'client' })
	})

	it('leaves the manifest as it is for no delta, an empty one or a list', () => {
		const base = manifest()
		expect(applyInstanceDelta(base, {})).toBe(base)
		expect(applyInstanceDelta(base, null)).toBe(base)
		expect(applyInstanceDelta(base, [1])).toBe(base)
		expect(applyInstanceDelta(base, 'menu')).toBe(base)
	})

	it('warns about entries the build does not have and merges the rest', () => {
		const warn = vi.spyOn(console, 'warn').mockImplementation(() => {})
		const merged = applyInstanceDelta(manifest(), {
			menu: [{ id: 'Municipalities', $op: 'remove' }, { id: 'Clients', label: 'Personen' }],
		})

		expect(merged.menu[0].label).toBe('Personen')
		expect(merged.menu).toHaveLength(3)
		expect(warn).toHaveBeenCalled()
		warn.mockRestore()
	})
})
