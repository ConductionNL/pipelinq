// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The mobile timer as board PqMobile draws it: book on a client or a lead,
 * the timer is the time-tracker leaf's capture widget (CnTimeCapture) on the
 * offline queue `pipelinq-time`, and the page can be added to a phone's home
 * screen. Pipelinq keeps no time entry schema of its own.
 *
 * @spec openspec/changes/archive/2026-11-30-time-entry-mobile-offline/tasks.md#task-2.1
 */

import { mount } from '@vue/test-utils'
import { readdirSync, readFileSync } from 'fs'
import { resolve } from 'path'
import { describe, expect, it, vi } from 'vitest'
import { h } from 'vue'

vi.mock('@nextcloud/l10n', async (orig) => ({
	...(await orig()),
	translate: (app, text, vars = {}) =>
		text.replace(/\{(\w+)\}/g, (whole, key) =>
			key in vars ? String(vars[key]) : whole,
		),
}))

/**
 * A stub that records its props and re-emits what the test asks.
 *
 * @param {string} name The component's name.
 * @param {string[]} props Its props.
 * @return {object}
 */
function stub(name, props) {
	return {
		name,
		props,
		emits: ['update:modelValue', 'captured'],
		render() {
			return h('div', { 'data-stub': name })
		},
	}
}

vi.mock('@conduction/nextcloud-vue', () => ({
	CnPageHeader: stub('CnPageHeader', ['title', 'description', 'icon']),
	CnSegmentedControl: stub('CnSegmentedControl', [
		'modelValue',
		'options',
		'ariaLabel',
		'mode',
	]),
	CnResourceSelect: stub('CnResourceSelect', [
		'register',
		'schema',
		'labelField',
		'modelValue',
		'inputLabel',
		'placeholder',
		'allowCreate',
		'preload',
	]),
	CnTimeCapture: stub('CnTimeCapture', [
		'register',
		'schema',
		'objectId',
		'queue',
		'note',
		'project',
	]),
}))
vi.mock('@nextcloud/vue', () => ({
	NcTextField: stub('NcTextField', ['modelValue', 'label']),
}))

const { default: MobileTimer } =
	await import('../../src/views/timer/MobileTimer.vue')

const root = resolve(__dirname, '../..')
const fragment = JSON.parse(
	readFileSync(resolve(root, 'src/manifest.d/87-mobile-timer.json'), 'utf8'),
)
const registry = readFileSync(resolve(root, 'src/registry.js'), 'utf8')
const webManifest = JSON.parse(
	readFileSync(resolve(root, 'img/manifest.webmanifest'), 'utf8'),
)

const capture = (w) => w.findComponent({ name: 'CnTimeCapture' })
const picker = (w) => w.findComponent({ name: 'CnResourceSelect' })

describe('the mobile timer', () => {
	it('books on the picked client through the leaf capture on the pipelinq-time queue', async () => {
		const w = mount(MobileTimer)
		expect(capture(w).props()).toMatchObject({
			register: 'pipelinq',
			schema: 'client',
			objectId: '',
			queue: 'pipelinq-time',
		})
		expect(picker(w).props()).toMatchObject({
			register: 'pipelinq',
			schema: 'client',
			labelField: 'name',
			allowCreate: false,
		})
		picker(w).vm.$emit('update:modelValue', 'c-bakker')
		w.findComponent({ name: 'NcTextField' }).vm.$emit(
			'update:modelValue',
			'Intake call',
		)
		await w.vm.$nextTick()
		expect(capture(w).props()).toMatchObject({
			objectId: 'c-bakker',
			note: 'Intake call',
		})
	})

	it('books on a lead once the user switches, and drops the client picked before', async () => {
		const w = mount(MobileTimer)
		picker(w).vm.$emit('update:modelValue', 'c-bakker')
		await w.vm.$nextTick()
		w.findComponent({ name: 'CnSegmentedControl' }).vm.$emit(
			'update:modelValue',
			'lead',
		)
		await w.vm.$nextTick()
		expect(picker(w).props()).toMatchObject({
			schema: 'lead',
			labelField: 'title',
		})
		expect(capture(w).props()).toMatchObject({ schema: 'lead', objectId: '' })
		w.vm.setKind('anything')
		expect(w.vm.kind).toBe('lead')
	})

	it('says what was written down and clears the note for the next entry', async () => {
		const w = mount(MobileTimer)
		w.findComponent({ name: 'NcTextField' }).vm.$emit(
			'update:modelValue',
			'Visit',
		)
		capture(w).vm.$emit('captured', { key: 'k', durationMinutes: 25 })
		await w.vm.$nextTick()
		expect(w.find('[data-testid="mobile-timer-booked"]').text()).toBe(
			'25 min written down.',
		)
		expect(capture(w).props('note')).toBe('')
	})

	it('adds the location to the note when it is switched on for this device, read once at the start', async () => {
		window.localStorage.setItem('pipelinq-timer-location', 'on')
		const getCurrentPosition = vi.fn((ok) =>
			ok({ coords: { latitude: 52.0907374, longitude: 5.1214201 } }),
		)
		Object.defineProperty(navigator, 'geolocation', {
			configurable: true,
			value: { getCurrentPosition },
		})
		const w = mount(MobileTimer)
		w.findComponent({ name: 'NcTextField' }).vm.$emit(
			'update:modelValue',
			'Site visit',
		)
		await w.vm.onState('running')
		await w.vm.onState('running')
		await w.vm.$nextTick()
		expect(getCurrentPosition).toHaveBeenCalledTimes(1)
		expect(capture(w).props('note')).toBe(
			'Site visit\nLocation: 52.09074, 5.12142',
		)
		capture(w).vm.$emit('captured', { durationMinutes: 5 })
		await w.vm.$nextTick()
		expect(capture(w).props('note')).toBe('')
		window.localStorage.clear()
	})

	it('reads no location while it is off', async () => {
		const getCurrentPosition = vi.fn()
		Object.defineProperty(navigator, 'geolocation', {
			configurable: true,
			value: { getCurrentPosition },
		})
		const w = mount(MobileTimer)
		await w.vm.onState('running')
		expect(getCurrentPosition).not.toHaveBeenCalled()
	})

	it('is a routed page with a menu entry, a registered component and no time entry schema of its own', () => {
		expect(fragment.pages[0]).toMatchObject({
			id: 'MobileTimer',
			route: '/timer',
			type: 'custom',
			component: 'MobileTimerView',
		})
		expect(fragment.menu[0]).toMatchObject({
			id: 'MobileTimer',
			route: 'MobileTimer',
			icon: 'Timer',
		})
		expect(registry).toMatch(
			/MobileTimerView: \{\s*kind: 'page',\s*component: MobileTimerView/,
		)
		const fragments = readdirSync(resolve(root, 'lib/Settings/register.d')).join(
			' ',
		)
		expect(fragments).not.toMatch(/timeEntry/i)
	})

	it('can be added to the home screen, starting on the timer', () => {
		expect(webManifest).toMatchObject({
			display: 'standalone',
			short_name: 'Timer',
		})
		expect(webManifest.start_url).toMatch(/index\.php\/apps\/pipelinq\/timer$/)
		expect(webManifest.icons.length).toBeGreaterThan(0)
	})

	it('makes the timer manifest the one the browser reads while it is open, and puts the theming one back', () => {
		document.head
			.querySelectorAll('link[rel="manifest"]')
			.forEach((link) => link.remove())
		const theming = document.createElement('link')
		theming.rel = 'manifest'
		theming.href = '/apps/theming/manifest/pipelinq'
		document.head.appendChild(theming)

		const w = mount(MobileTimer)
		const first = document.head.querySelector('link[rel="manifest"]')
		expect(first.getAttribute('href')).toMatch(/\/img\/manifest\.webmanifest$/)

		w.unmount()
		expect(
			document.head.querySelector('link[rel="manifest"]').getAttribute('href'),
		).toBe('/apps/theming/manifest/pipelinq')
		theming.remove()
	})
})
