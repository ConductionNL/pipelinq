// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The "Email and calendar" settings section: the last-run line, what a failed
 * load or save says, switching a sync off, choosing an account, and running the
 * matching now.
 *
 * @spec openspec/specs/email-calendar-sync/spec.md
 */

import { beforeAll, beforeEach, describe, expect, it, vi } from 'vitest'

const http = vi.hoisted(() => ({ get: vi.fn(), post: vi.fn() }))
const dialogs = vi.hoisted(() => ({ showError: vi.fn(), showSuccess: vi.fn() }))

vi.mock('@nextcloud/axios', () => ({ default: http }))
vi.mock('@nextcloud/dialogs', () => dialogs)
vi.mock('@nextcloud/l10n', () => ({ getLanguage: () => 'en' }))
vi.mock('@nextcloud/router', () => ({ generateUrl: (url) => url }))
vi.mock('@nextcloud/vue', () => ({
	NcAppSettingsSection: {},
	NcButton: {},
	NcCheckboxRadioSwitch: {},
	NcLoadingIcon: {},
	NcTextField: {},
}))

let component

beforeAll(async () => {
	component = (
		await import('../../src/components/settings/EmailCalendarSettingsSection.vue')
	).default
}, 60000)

beforeEach(() => {
	http.get.mockReset()
	http.post.mockReset()
	dialogs.showError.mockReset()
	dialogs.showSuccess.mockReset()
})

/**
 * The section as a plain context: data, computed values as getters, methods bound.
 *
 * @param {object} state Data to override.
 * @return {object} The context.
 */
function section(state = {}) {
	const ctx = { ...component.data(), ...state }
	ctx.t = (app, text) => text
	ctx.n = (app, singular, plural, count, vars = {}) =>
		(count === 1 ? singular : plural).replace(/\{(\w+)\}/g, (m, k) =>
			String(vars[k] ?? m),
		)
	for (const [name, def] of Object.entries(component.computed)) {
		Object.defineProperty(ctx, name, { get: () => def.call(ctx) })
	}
	for (const [name, method] of Object.entries(component.methods)) {
		ctx[name] = method.bind(ctx)
	}
	return ctx
}

describe('lastRunText', () => {
	it('says Never without a run, the raw text for an unreadable date, and a date otherwise', () => {
		expect(section().lastRunText).toBe('Never')
		expect(section({ status: { lastRunAt: 'yesterday' } }).lastRunText).toBe(
			'yesterday',
		)
		const text = section({
			status: { lastRunAt: '2026-12-01T10:30:00Z' },
		}).lastRunText
		expect(text).toContain('2026')
		expect(text).not.toBe('2026-12-01T10:30:00Z')
	})
})

describe('load', () => {
	it('fills the form, the accounts and the status from the three answers', async () => {
		http.get.mockImplementation(
			async (url) =>
				({
					'/apps/pipelinq/api/sync/email/settings': {
						data: {
							account: '4',
							enabled: true,
							excludedAddresses: ['a@x.nl', 'b@x.nl'],
						},
					},
					'/apps/pipelinq/api/sync/email/accounts': {
						data: { accounts: [{ id: 4, name: 'Work' }] },
					},
					'/apps/pipelinq/api/sync/email/status': {
						data: {
							lastRunAt: '2026-12-01T10:30:00Z',
							linked: '2',
							scanned: 5,
							error: 'late',
						},
					},
				})[url],
		)
		const ctx = section()

		await ctx.load()

		expect(ctx.form).toEqual({
			account: 4,
			enabled: true,
			excludedText: 'a@x.nl, b@x.nl',
		})
		expect(ctx.accounts).toEqual([{ id: 4, name: 'Work' }])
		expect(ctx.status).toEqual({
			lastRunAt: '2026-12-01T10:30:00Z',
			linked: 2,
			scanned: 5,
			error: 'late',
		})
		expect(ctx.loading).toBe(false)
	})

	it('says so when the settings cannot be read', async () => {
		http.get.mockRejectedValue(new Error('offline'))
		const ctx = section()

		await ctx.load()

		expect(dialogs.showError).toHaveBeenCalledWith(
			'Could not load the email settings.',
		)
		expect(ctx.loading).toBe(false)
	})
})

describe('setEnabled and setAccount', () => {
	it('switching sync off saves it without picking an account', async () => {
		http.post.mockResolvedValue({
			data: { account: 0, enabled: false, excludedAddresses: [] },
		})
		const ctx = section({
			accounts: [{ id: 4 }],
			form: { account: 0, enabled: true, excludedText: '' },
		})

		ctx.setEnabled(false)
		await vi.waitFor(() => expect(http.post).toHaveBeenCalled())

		expect(http.post).toHaveBeenCalledWith(
			'/apps/pipelinq/api/sync/email/settings',
			{ account: 0, enabled: false, excludedAddresses: [] },
		)
	})

	it('does not pick an account when the user has several', async () => {
		http.post.mockResolvedValue({ data: {} })
		const ctx = section({ accounts: [{ id: 4 }, { id: 5 }] })

		ctx.setEnabled(true)
		await vi.waitFor(() => expect(http.post).toHaveBeenCalled())

		expect(http.post.mock.calls[0][1].account).toBe(0)
	})

	it('saves the chosen account as a number, and 0 for none', async () => {
		http.post.mockResolvedValue({ data: {} })
		const ctx = section()

		ctx.setAccount('7')
		await vi.waitFor(() => expect(http.post).toHaveBeenCalledTimes(1))
		expect(http.post.mock.calls[0][1].account).toBe(7)

		ctx.setAccount('')
		await vi.waitFor(() => expect(http.post).toHaveBeenCalledTimes(2))
		expect(http.post.mock.calls[1][1].account).toBe(0)
	})
})

describe('save', () => {
	it('splits the skipped addresses on commas, semicolons and spaces and drops blanks', async () => {
		http.post.mockResolvedValue({ data: {} })
		const ctx = section({
			form: {
				account: 1,
				enabled: true,
				excludedText: 'a@x.nl; b@x.nl,  c@x.nl ,, ',
			},
		})

		await ctx.save()

		expect(http.post.mock.calls[0][1].excludedAddresses).toEqual([
			'a@x.nl',
			'b@x.nl',
			'c@x.nl',
		])
		expect(ctx.saving).toBe(false)
	})

	it('shows the stored answer after a save and an error when it fails', async () => {
		http.post.mockResolvedValueOnce({
			data: { account: 2, enabled: true, excludedAddresses: ['z@x.nl'] },
		})
		const ctx = section()
		await ctx.save()
		expect(ctx.form).toEqual({
			account: 2,
			enabled: true,
			excludedText: 'z@x.nl',
		})

		http.post.mockRejectedValueOnce(new Error('offline'))
		await ctx.save()
		expect(dialogs.showError).toHaveBeenCalledWith(
			'Could not save the email settings.',
		)
		expect(ctx.saving).toBe(false)
	})
})

describe('trigger', () => {
	it('says how many mails were linked and refreshes the status', async () => {
		http.post.mockResolvedValue({ data: { linked: 2, scanned: 5 } })
		http.get.mockResolvedValue({
			data: { lastRunAt: '2026-12-01T10:30:00Z', linked: 2, scanned: 5 },
		})
		const ctx = section()

		await ctx.trigger()

		expect(dialogs.showSuccess).toHaveBeenCalledWith('2 of 5 mails linked.')
		expect(ctx.status.linked).toBe(2)
		expect(ctx.triggering).toBe(false)
	})

	it('uses the singular for one mail and an error when the run fails', async () => {
		http.post.mockResolvedValueOnce({ data: { linked: 1, scanned: 1 } })
		http.get.mockResolvedValue({ data: {} })
		const ctx = section()
		await ctx.trigger()
		expect(dialogs.showSuccess).toHaveBeenCalledWith('1 of 1 mail linked.')

		http.post.mockRejectedValueOnce(new Error('offline'))
		await ctx.trigger()
		expect(dialogs.showError).toHaveBeenCalledWith('Could not sync your email.')
		expect(ctx.triggering).toBe(false)
	})
})
