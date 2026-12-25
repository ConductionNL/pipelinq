/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The contacts list draws "Create portal account" only when the client's
 * portal is open to this clerk.
 *
 * @spec openspec/changes/client-portal-account/specs/client-detail/spec.md#requirement-a-clerk-gives-a-contact-a-portal-account-from-the-client-page-req-cpa-002
 */

import { describe, expect, it, vi } from 'vitest'
import {
	clientPortal,
	gatedRowActions,
	hasPortalAccountGate,
	portalAccountOpen,
	portalSlug,
} from '../../src/services/portalAccountGate.js'

const gated = { label: 'Create portal account', gate: 'portal-account' }
const plain = { label: 'Open' }
const generateUrl = (path) => `/index.php${path}`

describe('portalAccountGate', () => {
	it('reads a slug and drops an unresolved token', () => {
		expect(portalSlug(' mijn-conduction ')).toBe('mijn-conduction')
		expect(portalSlug('@object.portal')).toBe('')
		expect(portalSlug(null)).toBe('')
	})

	it('keeps the gated action only while the portal is open', () => {
		expect(gatedRowActions([plain, gated], false)).toEqual([plain])
		expect(gatedRowActions([plain, gated], true)).toEqual([plain, gated])
		expect(hasPortalAccountGate([plain, gated])).toBe(true)
		expect(hasPortalAccountGate([plain])).toBe(false)
		expect(hasPortalAccountGate(undefined)).toBe(false)
	})

	it('reads the client portal and asks portaliq', async () => {
		const get = vi
			.fn()
			.mockResolvedValue({ data: { portal: 'mijn-conduction' } })
		const actions = {
			availability: vi
				.fn()
				.mockResolvedValue({ available: true, state: 'none' }),
		}

		expect(await portalAccountOpen({ get, generateUrl, actions }, 'c-1')).toBe(
			true,
		)
		expect(get).toHaveBeenCalledWith(
			'/index.php/apps/openregister/api/objects/pipelinq/client/c-1',
		)
		expect(actions.availability).toHaveBeenCalledWith('mijn-conduction')
	})

	it('stays closed without a client, a portal or a readable client', async () => {
		const actions = { availability: vi.fn() }
		expect(
			await portalAccountOpen({ get: vi.fn(), generateUrl, actions }, ''),
		).toBe(false)
		expect(
			await portalAccountOpen(
				{
					get: vi.fn().mockResolvedValue({ data: {} }),
					generateUrl,
					actions,
				},
				'c-1',
			),
		).toBe(false)
		expect(
			await clientPortal(
				{ get: vi.fn().mockRejectedValue(new Error('404')), generateUrl },
				'c-1',
			),
		).toBe('')
		expect(actions.availability).not.toHaveBeenCalled()
	})
})
