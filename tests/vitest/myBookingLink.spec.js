// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * My booking link as board PqBookingLink draws it: the user's own link with
 * Copy and Send by email, switching it off for a new one, and the note that
 * the calendar itself stays private, and the appointments booked through
 * the link. The page sits under Appointments.
 *
 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
 */

import { flushPromises, mount } from '@vue/test-utils'
import { readFileSync } from 'fs'
import { resolve } from 'path'
import { describe, expect, it, vi } from 'vitest'
import { h } from 'vue'

const api = vi.hoisted(() => ({
	fetchBookingLink: vi.fn(),
	revokeBookingLink: vi.fn(),
	fetchBookingLinkChoices: vi.fn(),
	saveBookingLinkChoices: vi.fn(),
	fetchBookedThroughLink: vi.fn(),
}))
vi.mock('../../src/services/bookingLinkApi.js', async (orig) => ({
	...(await orig()),
	...api,
}))
vi.mock('@nextcloud/l10n', async (orig) => ({
	...(await orig()),
	translate: (app, text, vars = {}) =>
		text.replace(/\{(\w+)\}/g, (whole, key) =>
			key in vars ? String(vars[key]) : whole,
		),
}))

api.fetchBookingLinkChoices.mockResolvedValue({
	duration: 30,
	window: 'working-hours',
	how: 'phone-or-video',
})
api.fetchBookedThroughLink.mockResolvedValue([])

const { default: MyBookingLink } =
	await import('../../src/views/bookings/MyBookingLink.vue')
const { mailtoFor } = await import('../../src/services/bookingLinkApi.js')

const root = resolve(__dirname, '../..')
const fragment = JSON.parse(
	readFileSync(
		resolve(root, 'src/manifest.d/80-appointment-booking-admin.json'),
		'utf8',
	),
)
const registry = readFileSync(resolve(root, 'src/registry.js'), 'utf8')
const routes = readFileSync(resolve(root, 'appinfo/routes.php'), 'utf8')

const PAGE = 'https://cloud.example/index.php/apps/pipelinq/book/'

function stub(name) {
	return {
		name,
		props: ['name', 'description', 'href', 'disabled', 'variant', 'type'],
		emits: ['click'],
		render() {
			return h(
				'div',
				{
					'data-stub': name,
					'data-name': this.name,
					'data-href': this.href,
					onClick: () => this.$emit('click'),
				},
				this.$slots.default ? this.$slots.default() : [],
			)
		},
	}
}

function mountPage() {
	return mount(MyBookingLink, {
		global: {
			stubs: {
				NcSettingsSection: stub('NcSettingsSection'),
				NcButton: stub('NcButton'),
				NcNoteCard: stub('NcNoteCard'),
				NcLoadingIcon: true,
				NcCheckboxRadioSwitch: {
					name: 'NcCheckboxRadioSwitch',
					props: ['modelValue', 'value', 'type', 'name', 'disabled'],
					emits: ['update:modelValue'],
					render() {
						return h(
							'label',
							{
								'data-checked': String(
									this.modelValue === this.value,
								),
								onClick: () =>
									this.$emit('update:modelValue', this.value),
							},
							this.$slots.default ? this.$slots.default() : [],
						)
					},
				},
			},
		},
	})
}

describe('My booking link', () => {
	it("shows the user's own link, copies it and offers it by email", async () => {
		api.fetchBookingLink.mockReset()
		api.fetchBookingLink.mockResolvedValue({
			token: 'T1',
			pageUrl: PAGE + 'T1',
			slotsUrl: 'x',
		})
		const writeText = vi.fn().mockResolvedValue()
		Object.defineProperty(navigator, 'clipboard', {
			value: { writeText },
			configurable: true,
		})

		const w = mountPage()
		await flushPromises()

		expect(api.fetchBookingLink).toHaveBeenCalledTimes(1)
		expect(w.find('[data-testid="my-booking-link-url"]').element.value).toBe(
			PAGE + 'T1',
		)
		await w.find('[data-testid="my-booking-link-copy"]').trigger('click')
		await flushPromises()
		expect(writeText).toHaveBeenCalledWith(PAGE + 'T1')
		expect(w.text()).toContain('Link copied.')

		const mail = w
			.find('[data-testid="my-booking-link-mail"]')
			.attributes('data-href')
		expect(mail.startsWith('mailto:?subject=')).toBe(true)
		expect(decodeURIComponent(mail)).toContain(PAGE + 'T1')
		expect(w.text()).toContain('never what is already in it')
		expect(w.find('[data-testid="my-booking-link-in-reply"]').text()).toContain(
			'{{agent.bookingLink}}',
		)
	})

	it("shows the board's three choices with the saved ones ticked, and saves a change", async () => {
		api.fetchBookingLink.mockReset()
		api.saveBookingLinkChoices.mockReset()
		api.fetchBookingLink.mockResolvedValue({ pageUrl: PAGE + 'T1' })
		api.fetchBookingLinkChoices.mockResolvedValue({
			duration: 30,
			window: 'working-hours',
			how: 'phone-or-video',
		})
		api.saveBookingLinkChoices.mockResolvedValue({
			duration: 60,
			window: 'working-hours',
			how: 'phone-or-video',
		})

		const w = mountPage()
		await flushPromises()

		const checked = (id) =>
			w
				.find('[data-testid="my-booking-link-' + id + '"]')
				.attributes('data-checked')
		expect(checked('duration-30')).toBe('true')
		expect(checked('duration-15')).toBe('false')
		expect(checked('window-working-hours')).toBe('true')
		expect(checked('how-phone-or-video')).toBe('true')
		expect(w.text()).toContain('9:00 to 16:00, not on Friday')
		expect(w.text()).toContain('at the desk')

		await w.find('[data-testid="my-booking-link-duration-60"]').trigger('click')
		await flushPromises()

		expect(api.saveBookingLinkChoices).toHaveBeenCalledWith({ duration: 60 })
		expect(checked('duration-60')).toBe('true')
		expect(checked('duration-30')).toBe('false')
	})

	it('keeps the previous choice when saving fails', async () => {
		api.fetchBookingLink.mockReset()
		api.saveBookingLinkChoices.mockReset()
		api.fetchBookingLink.mockResolvedValue({ pageUrl: PAGE + 'T1' })
		api.fetchBookingLinkChoices.mockResolvedValue({
			duration: 30,
			window: 'working-hours',
			how: 'phone',
		})
		api.saveBookingLinkChoices.mockRejectedValue(new Error('500'))

		const w = mountPage()
		await flushPromises()
		await w.find('[data-testid="my-booking-link-how-desk"]').trigger('click')
		await flushPromises()

		expect(
			w
				.find('[data-testid="my-booking-link-how-phone"]')
				.attributes('data-checked'),
		).toBe('true')
		expect(
			w
				.find('[data-testid="my-booking-link-how-desk"]')
				.attributes('data-checked'),
		).toBe('false')
		expect(w.text()).toContain('Your choice could not be saved.')
	})

	it('switches the link off and shows the new one', async () => {
		api.fetchBookingLink.mockReset()
		api.revokeBookingLink.mockReset()
		api.fetchBookingLink
			.mockResolvedValueOnce({ pageUrl: PAGE + 'OLD' })
			.mockResolvedValueOnce({ pageUrl: PAGE + 'NEW' })
		api.revokeBookingLink.mockResolvedValue()

		const w = mountPage()
		await flushPromises()
		await w.find('[data-testid="my-booking-link-renew"]').trigger('click')
		await flushPromises()

		expect(api.revokeBookingLink).toHaveBeenCalledTimes(1)
		expect(w.find('[data-testid="my-booking-link-url"]').element.value).toBe(
			PAGE + 'NEW',
		)
	})

	it('says so when the link cannot be read', async () => {
		api.fetchBookingLink.mockReset()
		api.fetchBookingLink.mockRejectedValue(new Error('503'))

		const w = mountPage()
		await flushPromises()

		expect(w.find('[data-stub="NcNoteCard"]').text()).toBe(
			'Your booking link could not be loaded.',
		)
		expect(w.find('[data-testid="my-booking-link-url"]').exists()).toBe(false)
	})

	it('lists the appointments booked through the link with who, when, how and what about', async () => {
		api.fetchBookingLink.mockReset()
		api.fetchBookingLink.mockResolvedValue({ pageUrl: PAGE + 'T1' })
		api.fetchBookedThroughLink.mockResolvedValueOnce([
			{
				start: '2026-11-17T10:30:00+01:00',
				end: '2026-11-17T11:00:00+01:00',
				name: 'Sanne Visser',
				channel: 'phone',
				subject: 'Quote Kerkstraat 12',
			},
			{
				start: '2026-11-12T09:30:00+01:00',
				end: '2026-11-12T10:00:00+01:00',
				name: 'J. de Vries',
				channel: '',
				subject: '',
			},
		])

		const w = mountPage()
		await flushPromises()

		const rows = w.findAll('[data-testid="my-booking-link-booked"] li')
		expect(rows).toHaveLength(2)
		expect(rows[0].text()).toContain('Sanne Visser')
		expect(rows[0].find('.my-booking-link__detail').text()).toBe(
			'phone call · Quote Kerkstraat 12',
		)
		expect(rows[1].text()).toContain('J. de Vries')
		expect(rows[1].find('.my-booking-link__detail').exists()).toBe(false)
		expect(w.find('[data-testid="my-booking-link-booked-none"]').exists()).toBe(
			false,
		)
	})

	it('marks an appointment the booker cancelled', async () => {
		api.fetchBookingLink.mockReset()
		api.fetchBookingLink.mockResolvedValue({ pageUrl: PAGE + 'T1' })
		api.fetchBookedThroughLink.mockResolvedValueOnce([
			{
				start: '2026-11-17T10:30:00+01:00',
				end: '2026-11-17T11:00:00+01:00',
				name: 'Sanne Visser',
				channel: 'phone',
				subject: '',
				status: 'cancelled',
			},
			{
				start: '2026-11-12T09:30:00+01:00',
				end: '2026-11-12T10:00:00+01:00',
				name: 'J. de Vries',
				channel: '',
				subject: '',
				status: 'booked',
			},
		])

		const w = mountPage()
		await flushPromises()

		const rows = w.findAll('[data-testid="my-booking-link-booked"] li')
		expect(
			rows[0].find('[data-testid="my-booking-link-cancelled"]').text(),
		).toBe('cancelled by the booker')
		expect(rows[0].classes()).toContain('my-booking-link__booking--cancelled')
		expect(
			rows[1].find('[data-testid="my-booking-link-cancelled"]').exists(),
		).toBe(false)
		expect(rows[1].classes()).not.toContain(
			'my-booking-link__booking--cancelled',
		)
	})

	it('says nobody booked yet, also when the list cannot be read', async () => {
		api.fetchBookingLink.mockReset()
		api.fetchBookingLink.mockResolvedValue({ pageUrl: PAGE + 'T1' })
		api.fetchBookedThroughLink.mockRejectedValueOnce(new Error('500'))

		const w = mountPage()
		await flushPromises()

		expect(w.find('[data-testid="my-booking-link-booked-none"]').text()).toBe(
			'Nobody has booked through your link yet.',
		)
	})

	it('encodes the mail text and puts the link last', () => {
		expect(mailtoFor('https://x/book/T', 'A & B', 'Pick one')).toBe(
			'mailto:?subject=A%20%26%20B&body=Pick%20one%0A%0Ahttps%3A%2F%2Fx%2Fbook%2FT',
		)
	})

	it('sits under Appointments and the recipient page has its public route', () => {
		const group = fragment.menu.find((m) => m.id === 'BookingsGroup')
		expect(group.children.map((c) => c.id)).toContain('MyBookingLink')
		const page = fragment.pages.find((p) => p.id === 'MyBookingLink')
		expect(page).toMatchObject({
			type: 'custom',
			route: '/booking-link',
			component: 'MyBookingLinkView',
		})
		expect(registry).toMatch(/MyBookingLinkView: \{\n\t\tkind: 'page',/)
		expect(routes).toContain(
			"'name' => 'bookingLinkPage#show', 'url' => '/book/{token}', 'verb' => 'GET'",
		)
		expect(routes).toContain(
			"'name' => 'bookingLinkPage#book', 'url' => '/book/{token}', 'verb' => 'POST'",
		)
		expect(routes).toContain(
			"'name' => 'bookingLinkChoices#show', 'url' => '/api/booking-link/choices', 'verb' => 'GET'",
		)
		expect(routes).toContain(
			"'name' => 'bookingLinkChoices#update', 'url' => '/api/booking-link/choices', 'verb' => 'PUT'",
		)
		expect(routes).toContain(
			"'name' => 'bookingLinkBooked#index', 'url' => '/api/booking-link/bookings', 'verb' => 'GET'",
		)
	})
})
