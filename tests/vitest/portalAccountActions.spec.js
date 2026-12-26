/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/client-portal-account/specs/client-detail/spec.md
 */

import { describe, expect, it } from 'vitest'
import {
	accountState,
	createPortalAccountActions,
} from '../../src/services/portalAccountActions.js'

function over(answer) {
	const calls = []
	const send = async (method, url, body) => {
		calls.push({ method, url, body })
		const { status = 200, data = {} } = answer(method, url, body) || {}
		if (status >= 400) {
			const error = new Error('HTTP ' + status)
			error.response = { status, data }
			throw error
		}
		return { data }
	}
	const actions = createPortalAccountActions({
		get: (url, config) => send('GET', url, config),
		post: (url, body) => send('POST', url, body),
		generateUrl: (path) => path,
		translate: (text, vars = {}) =>
			text.replace(/\{(\w+)\}/g, (all, name) => vars[name] ?? all),
	})
	return { actions, calls }
}

describe('portal account actions', () => {
	it('draws no button without a portal and asks nothing', async () => {
		const { actions, calls } = over(() => ({}))
		expect(await actions.availability('')).toEqual({
			available: false,
			state: 'none',
		})
		expect(calls).toHaveLength(0)
	})

	it("asks availability for the client's portal and the address", async () => {
		const { actions, calls } = over(() => ({
			data: { available: true, state: 'invited' },
		}))
		expect(
			await actions.availability(
				'mijn-commonground',
				'j.bos@zuiddrecht.example',
			),
		).toEqual({ available: true, state: 'invited' })
		expect(calls[0].body.params).toEqual({
			portal: 'mijn-commonground',
			email: 'j.bos@zuiddrecht.example',
		})
	})

	it('treats a failed availability ask as unavailable', async () => {
		const { actions } = over(() => ({ status: 500 }))
		expect(await actions.availability('mijn-conduction')).toEqual({
			available: false,
			state: 'none',
		})
	})

	it("creates the account on the client's portal with claim fields to its client", async () => {
		const { actions, calls } = over(() => ({
			data: { login: 'j.bos@zuiddrecht.example', state: 'invited' },
		}))
		const outcome = await actions.create({
			object: {
				id: 'c-1',
				email: ' J.Bos@Zuiddrecht.example ',
				client: 'k-1',
			},
			portal: 'mijn-commonground',
		})
		expect(outcome.ok).toBe(true)
		expect(outcome.state).toBe('invited')
		expect(outcome.message).toContain('j.bos@zuiddrecht.example')
		expect(calls[0].url).toBe('/apps/portaliq/api/accounts/for-object')
		expect(calls[0].body).toEqual({
			register: 'pipelinq',
			schema: 'contact',
			objectId: 'c-1',
			portal: 'mijn-commonground',
			email: 'j.bos@zuiddrecht.example',
			audience: 'client',
			claimFields: { clientId: 'client', contactId: 'id' },
		})
		expect(Object.keys(outcome)).toEqual(['ok', 'state', 'message'])
	})

	it('refuses before posting without an address or a portal', async () => {
		const { actions, calls } = over(() => ({}))
		expect(
			(await actions.create({ object: { id: 'c-1' }, portal: 'p' })).ok,
		).toBe(false)
		expect(
			(
				await actions.create({
					object: { id: 'c-1', email: 'a@b.nl' },
					portal: '',
				})
			).ok,
		).toBe(false)
		expect(calls).toHaveLength(0)
	})

	it('reads each refusal as its own sentence', async () => {
		for (const [status, code, words] of [
			[503, 'mail_not_sent', 'could not be sent'],
			[409, 'conflict', 'Another account'],
			[403, 'forbidden', 'may not create'],
			[400, 'something_new', 'could not be saved'],
		]) {
			const { actions } = over(() => ({ status, data: { error: code } }))
			const outcome = await actions.create({
				object: { id: 'c', email: 'a@b.nl' },
				portal: 'p',
			})
			expect(outcome.ok).toBe(false)
			expect(outcome.message).toContain(words)
		}
	})

	it('sends the invitation again, or says the person already signed in', async () => {
		const ok = over(() => ({ data: { state: 'sent' } }))
		expect((await ok.actions.resend('p', 'A@B.nl')).message).toBe(
			'Invitation sent again to a@b.nl.',
		)
		expect(ok.calls[0].url).toBe('/apps/portaliq/api/accounts/for-object/resend')
		const active = over(() => ({
			status: 400,
			data: { error: 'already_active' },
		}))
		expect((await active.actions.resend('p', 'a@b.nl')).message).toContain(
			'already signed in',
		)
	})

	it('knows only the three states', () => {
		expect(accountState({ state: 'active' })).toBe('active')
		expect(accountState({ state: 'weird' })).toBe('none')
		expect(accountState(null)).toBe('none')
	})
})
