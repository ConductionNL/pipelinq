// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The till's customer lookup settings: toggling a search field, saving the
 * form, and what the page says when loading or saving fails.
 *
 * @spec openspec/specs/pos-customer-link/spec.md#REQ-PCL-006
 */

import { beforeAll, beforeEach, describe, expect, it, vi } from 'vitest'

const api = vi.hoisted(() => ({
	getCustomerSettings: vi.fn(),
	updateCustomerSettings: vi.fn(),
}))
vi.mock('../../src/services/posCustomerApi.js', () => api)
vi.mock('@nextcloud/router', () => ({ generateUrl: (path) => '/index.php' + path }))
vi.mock('@nextcloud/vue', () => ({
	NcButton: {},
	NcCheckboxRadioSwitch: {},
	NcLoadingIcon: {},
	NcSelect: {},
	NcSettingsSection: {},
}))

let component

beforeAll(async () => {
	globalThis.t = (app, text, vars = {}) =>
		text.replace(/\{(\w+)\}/g, (m, k) => String(vars[k] ?? m))
	component = (await import('../../src/views/admin/PosCustomerSettings.vue'))
		.default
}, 60000)

beforeEach(() => {
	api.getCustomerSettings.mockReset()
	api.updateCustomerSettings.mockReset()
})

/**
 * The page as a plain context with its data and methods bound.
 *
 * @param {object} form Fields of the form to override.
 * @return {object} The context.
 */
function page(form = {}) {
	const ctx = component.data()
	Object.assign(ctx.form, form)
	for (const [name, method] of Object.entries(component.methods)) {
		ctx[name] = method.bind(ctx)
	}
	return ctx
}

describe('toggleField', () => {
	it('adds a field in the fixed order and removes one again', () => {
		const ctx = page({ customerSearchFields: ['phone'] })

		ctx.toggleField('name', true)
		expect(ctx.form.customerSearchFields).toEqual(['name', 'phone'])

		ctx.toggleField('phone', false)
		expect(ctx.form.customerSearchFields).toEqual(['name'])
	})
})

describe('save', () => {
	it('refuses without a search field and sends nothing', async () => {
		const ctx = page({ customerSearchFields: [] })

		await ctx.save()

		expect(api.updateCustomerSettings).not.toHaveBeenCalled()
		expect(ctx.statusMessage).toBe('At least one search field is required.')
		expect(ctx.statusError).toBe(true)
	})

	it('sends the four settings and says they are saved', async () => {
		api.updateCustomerSettings.mockResolvedValue({})
		const ctx = page({
			customerSearchFields: ['email'],
			customerHistoryDepth: 20,
			enablePipelinqSync: false,
			requireCustomerForOnAccount: true,
		})

		await ctx.save()

		expect(api.updateCustomerSettings).toHaveBeenCalledWith({
			customerSearchFields: ['email'],
			customerHistoryDepth: 20,
			enablePipelinqSync: false,
			requireCustomerForOnAccount: true,
		})
		expect(ctx.statusMessage).toBe('Settings saved.')
		expect(ctx.statusError).toBe(false)
		expect(ctx.saving).toBe(false)
	})

	it('says so when the save fails and lets the user try again', async () => {
		api.updateCustomerSettings.mockRejectedValue(new Error('offline'))
		const ctx = page()

		await ctx.save()

		expect(ctx.statusMessage).toBe('Could not save settings.')
		expect(ctx.statusError).toBe(true)
		expect(ctx.saving).toBe(false)
	})
})

describe('load', () => {
	it('says so when the settings cannot be read', async () => {
		api.getCustomerSettings.mockRejectedValue(new Error('offline'))
		const ctx = page()

		await ctx.load()

		expect(ctx.statusMessage).toBe('Could not load settings.')
		expect(ctx.statusError).toBe(true)
		expect(ctx.loading).toBe(false)
	})
})
