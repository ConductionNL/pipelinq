/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The transport of the semantic handoff sections (availability, the handoff
 * itself, how a refusal reads) and the read of the till roles the POS staff
 * admin offers.
 *
 * @spec openspec/specs/appointment-booking/spec.md
 */

import { beforeEach, describe, expect, it, vi } from 'vitest'

const http = vi.hoisted(() => ({ get: vi.fn(), post: vi.fn() }))

vi.mock('@nextcloud/axios', () => ({ default: http }))
vi.mock('@nextcloud/router', () => ({
	generateUrl: (path, vars = {}) =>
		'/index.php' + path.replace(/\{(\w+)\}/g, (m, k) => vars[k] ?? m),
}))

const { handoffAvailability, handoffRefusal, noLongerAvailable, postHandoff } =
	await import('../../src/services/semanticHandoffApi.js')
const { fetchPosRoles } = await import('../../src/services/posRolesApi.js')

beforeEach(() => {
	http.get.mockReset()
	http.post.mockReset()
})

describe('handoffAvailability', () => {
	it('reads the availability of the record of that kind and answers the body', async () => {
		http.get.mockResolvedValue({ data: { available: true } })

		expect(await handoffAvailability('contract', 'c-1')).toEqual({
			available: true,
		})
		expect(http.get).toHaveBeenCalledWith(
			'/index.php/apps/pipelinq/api/handoff/contract/c-1/availability',
		)
	})

	it('lets a failed read through to the section', async () => {
		http.get.mockRejectedValue(new Error('offline'))

		await expect(handoffAvailability('request', 'r-1')).rejects.toThrow(
			'offline',
		)
	})
})

describe('postHandoff', () => {
	it('posts the body to the route of the record and answers the response body', async () => {
		http.post.mockResolvedValue({ data: { status: 'sent' } })

		const answer = await postHandoff(
			{ path: 'contract/{id}/send-to-invoicing', id: 'c-1' },
			{ note: 'now' },
		)

		expect(answer).toEqual({ status: 'sent' })
		expect(http.post).toHaveBeenCalledWith(
			'/index.php/apps/pipelinq/api/handoff/contract/c-1/send-to-invoicing',
			{ note: 'now' },
		)
	})
})

describe('handoffRefusal and noLongerAvailable', () => {
	it('reads the refusal body of a failed call, and an empty object without one', () => {
		expect(
			handoffRefusal({ response: { data: { status: 'not-available' } } }),
		).toEqual({ status: 'not-available' })
		expect(handoffRefusal({ response: {} })).toEqual({})
		expect(handoffRefusal(new Error('offline'))).toEqual({})
		expect(handoffRefusal(null)).toEqual({})
	})

	it('says the handoff is gone only for an invalid status or an unavailable record', () => {
		expect(noLongerAvailable({ status: 'invalid-status' })).toBe(true)
		expect(noLongerAvailable({ status: 'not-available' })).toBe(true)
		expect(noLongerAvailable({ status: 'duplicate' })).toBe(false)
		expect(noLongerAvailable({})).toBe(false)
	})
})

describe('fetchPosRoles', () => {
	it('answers the till roles the server lists', async () => {
		http.get.mockResolvedValue({ data: { roles: [{ id: 'cashier' }] } })

		expect(await fetchPosRoles()).toEqual([{ id: 'cashier' }])
		expect(http.get).toHaveBeenCalledWith(
			'/index.php/apps/pipelinq/api/pos/roles',
		)
	})

	it('answers none when the answer has none or the request fails', async () => {
		http.get.mockResolvedValueOnce({ data: {} })
		expect(await fetchPosRoles()).toEqual([])

		http.get.mockResolvedValueOnce(undefined)
		expect(await fetchPosRoles()).toEqual([])

		http.get.mockRejectedValueOnce(new Error('offline'))
		expect(await fetchPosRoles()).toEqual([])
	})
})
