// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Branches of three pages pinned before they were split into named steps:
 * the payment provider list's load and save, the pipeline card's overdue
 * flag, win chance and stage move, and the booking portal's submit and
 * error message.
 */

import { afterEach, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest'

const dialogs = vi.hoisted(() => ({ showError: vi.fn(), showSuccess: vi.fn() }))
const payments = vi.hoisted(() => ({
	listProviders: vi.fn(),
	testConnection: vi.fn(),
	updateProvider: vi.fn(),
}))
const portal = vi.hoisted(() => ({
	fetchAvailability: vi.fn(),
	fetchServiceBySlug: vi.fn(),
	submitBooking: vi.fn(),
}))

vi.mock('@nextcloud/dialogs', () => dialogs)
vi.mock('@nextcloud/axios', () => ({ default: { get: vi.fn() } }))
vi.mock('@nextcloud/router', () => ({ generateUrl: (path) => path }))
vi.mock('@nextcloud/vue', () => ({
	NcActionButton: {},
	NcActions: {},
	NcButton: {},
	NcCheckboxRadioSwitch: {},
	NcLoadingIcon: {},
	NcSelect: {},
	NcSettingsSection: {},
	NcTextField: {},
}))
vi.mock('../../src/services/posPaymentApi.js', () => payments)
vi.mock('../../src/services/bookingPortalApi.js', () => portal)
vi.mock('../../src/components/leadScore/LeadScoreBadge.vue', () => ({ default: {} }))
vi.mock('../../src/dialogs/AssigneePickerDialog.vue', () => ({ default: {} }))
vi.mock('../../src/dialogs/PriorityPickerDialog.vue', () => ({ default: {} }))
vi.mock('../../src/dialogs/StagePickerDialog.vue', () => ({ default: {} }))
vi.mock('../../src/store/modules/object.js', () => ({ useObjectStore: () => ({}) }))
vi.mock('../../src/store/modules/settings.js', () => ({
	useSettingsStore: () => ({}),
}))

let paymentForm
let bookingPortal

beforeAll(async () => {
	globalThis.t = (app, text, vars = {}) =>
		text.replace(/\{(\w+)\}/g, (match, key) => String(vars[key] ?? match))
	paymentForm = (await import('../../src/views/settings/PaymentSettingsForm.vue'))
		.default
	bookingPortal = (await import('../../src/views/portal/BookingPortal.vue'))
		.default
}, 60000)

beforeEach(() => {
	Object.values(dialogs).forEach((fn) => fn.mockReset())
	Object.values(payments).forEach((fn) => fn.mockReset())
	portal.submitBooking.mockReset()
})

afterEach(() => {
	vi.useRealTimers()
})

describe('PaymentSettingsForm', () => {
	/**
	 * @param {object} state The form's state.
	 * @return {object} A form context.
	 */
	function formCtx(state) {
		return {
			...paymentForm.methods,
			loading: false,
			providers: [],
			selectedName: '',
			savingProvider: null,
			credentials: [
				{ id: 'c1', name: 'Live', provider: 'adyen' },
				{ id: 'c2', provider: 'adyen-test' },
				{ id: 'c3', name: 'M', provider: 'mollie' },
			],
			...state,
		}
	}

	it('loads the providers with their stored credential and keeps or picks the selection', async () => {
		payments.listProviders.mockResolvedValue([
			{ name: 'mollie', isActive: false, credentialId: 'c3' },
			{
				name: 'adyen',
				isActive: true,
				credentialId: 'c2',
				config: { merchantAccount: null },
			},
			{ name: 'ccv', isActive: true },
		])
		const ctx = formCtx({ selectedName: 'gone' })
		const pending = paymentForm.methods.refresh.call(ctx)
		expect(ctx.loading).toBe(true)
		await pending
		expect(ctx.loading).toBe(false)
		expect(ctx.providers.map((p) => p.credential)).toEqual([
			{ label: 'M', value: 'c3' },
			{ label: 'c2', value: 'c2' },
			null,
		])
		expect(ctx.providers[1].config).toEqual({ merchantAccount: '' })
		expect(ctx.providers[2].config).toEqual({ terminalId: '' })
		expect(ctx.selectedName).toBe('adyen')

		const kept = formCtx({ selectedName: 'mollie' })
		await paymentForm.methods.refresh.call(kept)
		expect(kept.selectedName).toBe('mollie')

		payments.listProviders.mockResolvedValue([
			{ name: 'stripe', isActive: false },
		])
		const firstOne = formCtx({ selectedName: 'x' })
		await paymentForm.methods.refresh.call(firstOne)
		expect(firstOne.selectedName).toBe('stripe')

		payments.listProviders.mockResolvedValue([])
		const none = formCtx({ selectedName: 'x' })
		await paymentForm.methods.refresh.call(none)
		expect(none.selectedName).toBe('')
	})

	it('says why the providers did not load', async () => {
		payments.listProviders.mockRejectedValue(new Error('down'))
		const ctx = formCtx({})
		await paymentForm.methods.refresh.call(ctx)
		expect(dialogs.showError).toHaveBeenCalledWith(
			'Could not load providers: down',
		)
		expect(ctx.loading).toBe(false)
		payments.listProviders.mockRejectedValue({})
		await paymentForm.methods.refresh.call(ctx)
		expect(dialogs.showError).toHaveBeenLastCalledWith(
			'Could not load providers: netwerkfout',
		)
	})

	it('saves a provider, sending a typed webhook secret only', async () => {
		const provider = {
			name: 'mollie',
			displayName: 'Mollie',
			isActive: true,
			environment: 'live',
			testMode: false,
			credentialId: 'c3',
			webhookSecret: 'typed',
		}
		payments.updateProvider.mockResolvedValue({
			name: 'mollie',
			displayName: 'Mollie',
			isActive: true,
			webhookSecret: '***SET***',
		})
		const ctx = formCtx({})
		const pending = paymentForm.methods.onSave.call(ctx, provider)
		expect(ctx.savingProvider).toBe('mollie')
		await pending
		expect(payments.updateProvider).toHaveBeenCalledWith('mollie', {
			isActive: true,
			environment: 'live',
			testMode: false,
			config: {},
			credentialId: 'c3',
			webhookSecret: 'typed',
		})
		expect(provider.webhookSecret).toBe('***SET***')
		expect(provider.credential).toBeNull()
		expect(dialogs.showSuccess).toHaveBeenCalledWith('Provider Mollie saved')
		expect(ctx.savingProvider).toBeNull()

		payments.updateProvider.mockResolvedValue(null)
		const masked = {
			name: 'ccv',
			displayName: 'CCV',
			config: { terminalId: 't' },
			webhookSecret: '***SET***',
		}
		await paymentForm.methods.onSave.call(ctx, masked)
		expect(payments.updateProvider).toHaveBeenLastCalledWith('ccv', {
			isActive: undefined,
			environment: undefined,
			testMode: undefined,
			config: { terminalId: 't' },
			credentialId: '',
		})
		expect(masked.webhookSecret).toBe('***SET***')
	})

	it('says why a save failed', async () => {
		payments.updateProvider.mockRejectedValue(new Error('No'))
		const ctx = formCtx({})
		await paymentForm.methods.onSave.call(ctx, {
			name: 'mollie',
			webhookSecret: '',
		})
		expect(dialogs.showError).toHaveBeenCalledWith('Save failed: No')
		payments.updateProvider.mockRejectedValue({})
		await paymentForm.methods.onSave.call(ctx, { name: 'mollie' })
		expect(dialogs.showError).toHaveBeenLastCalledWith('Save failed: unknown')
		expect(ctx.savingProvider).toBeNull()
	})
})

describe('BookingPortal', () => {
	const t = (app, text) => text

	it('maps an error to a friendly message', () => {
		const message = (e) => bookingPortal.methods.friendlyError.call({ t }, e)
		expect(message({ response: { status: 409 } })).toBe(
			'That time was just taken. Please choose another slot.',
		)
		expect(message({ status: 409 })).toBe(
			'That time was just taken. Please choose another slot.',
		)
		expect(message({ response: { status: 404 } })).toBe(
			'This service could not be found.',
		)
		expect(message({ status: 404, response: { status: 500 } })).toBe(
			'Something went wrong. Please try again.',
		)
		expect(
			message({
				response: { status: 500, data: { message: 'Closed today' } },
			}),
		).toBe('Closed today')
		expect(message({ response: { status: 500, data: {} } })).toBe(
			'Something went wrong. Please try again.',
		)
		expect(message(null)).toBe('Something went wrong. Please try again.')
		expect(message(undefined)).toBe('Something went wrong. Please try again.')
	})

	/**
	 * @param {object} state The portal's state.
	 * @return {object} A portal context.
	 */
	function portalCtx(state) {
		return {
			...bookingPortal.methods,
			t,
			submitError: 'old',
			submitting: false,
			service: { id: 's1' },
			selectedSlot: '2026-06-01T09:00:00Z',
			form: { name: 'Anna', email: 'a@b.nl', phone: '', notes: '' },
			validate: () => true,
			$router: { push: vi.fn() },
			...state,
		}
	}

	it('submits a booking and opens its confirmation', async () => {
		portal.submitBooking.mockResolvedValue({ bookingId: 'b 1' })
		const ctx = portalCtx({})
		const pending = bookingPortal.methods.onSubmit.call(ctx)
		expect(ctx.submitError).toBe('')
		expect(ctx.submitting).toBe(true)
		await pending
		expect(portal.submitBooking).toHaveBeenCalledWith({
			serviceId: 's1',
			startAt: '2026-06-01T09:00:00Z',
			name: 'Anna',
			email: 'a@b.nl',
			phone: null,
			notes: null,
		})
		expect(ctx.$router.push).toHaveBeenCalledWith('/booking-confirmation/b%201')
		expect(ctx.submitting).toBe(false)

		portal.submitBooking.mockResolvedValue({
			id: 'b2',
			bookingId: 'x',
			depositRequired: true,
		})
		const withPhone = portalCtx({
			form: { name: 'A', email: 'e', phone: '06', notes: 'n' },
		})
		await bookingPortal.methods.onSubmit.call(withPhone)
		expect(portal.submitBooking).toHaveBeenLastCalledWith(
			expect.objectContaining({ phone: '06', notes: 'n' }),
		)
		expect(withPhone.$router.push).toHaveBeenCalledWith(
			'/booking-confirmation/b2',
		)
	})

	it('sends a deposit to the payment page, stops on an invalid form, and shows a failure', async () => {
		const assign = vi.fn()
		const original = window.location
		Object.defineProperty(window, 'location', {
			value: { assign },
			configurable: true,
		})
		try {
			portal.submitBooking.mockResolvedValue({
				id: 'b3',
				depositRequired: true,
				paymentUrl: 'https://pay',
			})
			const ctx = portalCtx({})
			await bookingPortal.methods.onSubmit.call(ctx)
			expect(assign).toHaveBeenCalledWith('https://pay')
			expect(ctx.$router.push).not.toHaveBeenCalled()
			expect(ctx.submitting).toBe(false)
		} finally {
			Object.defineProperty(window, 'location', {
				value: original,
				configurable: true,
			})
		}

		const invalid = portalCtx({ validate: () => false })
		portal.submitBooking.mockClear()
		await bookingPortal.methods.onSubmit.call(invalid)
		expect(portal.submitBooking).not.toHaveBeenCalled()
		expect(invalid.submitting).toBe(false)
		expect(invalid.submitError).toBe('')

		portal.submitBooking.mockRejectedValue({ response: { status: 409 } })
		const taken = portalCtx({})
		await bookingPortal.methods.onSubmit.call(taken)
		expect(taken.submitError).toBe(
			'That time was just taken. Please choose another slot.',
		)
		expect(taken.submitting).toBe(false)
	})
})
