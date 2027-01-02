// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * How the weekly review section reads the review, re-reads it on the page's
 * refresh signal, the error it shows when a read fails, and how it labels the week and when it was
 * composed. The journeys API is mocked.
 *
 * @spec openspec/specs/commercial-dashboard/spec.md
 */

import { emit } from '@nextcloud/event-bus'
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { h } from 'vue'

const api = vi.hoisted(() => ({
	fetchWeeklyReview: vi.fn(),
}))

vi.mock('../../src/services/journeysApi.js', () => api)
vi.mock('@nextcloud/l10n', () => ({ getCanonicalLocale: () => 'en-GB' }))
vi.mock('@conduction/nextcloud-vue', () => {
	const stub = (name) => ({
		name,
		inheritAttrs: false,
		render() {
			return h('div', { 'data-name': name }, [
				this.$slots.default?.(),
				this.$slots.actions?.(),
			])
		},
	})
	return {
		CnStatusBadge: stub('CnStatusBadge'),
	}
})
vi.mock('@nextcloud/vue', () => {
	const stub = (name) => ({
		name,
		inheritAttrs: false,
		render() {
			return h('div', { 'data-name': name }, [
				this.$slots.default?.(),
				this.$slots.icon?.(),
			])
		},
	})
	return {
		NcButton: stub('NcButton'),
		NcEmptyContent: stub('NcEmptyContent'),
		NcLoadingIcon: stub('NcLoadingIcon'),
		NcNoteCard: stub('NcNoteCard'),
	}
})

globalThis.t = (_app, text) => text

const { default: WeeklyReview } =
	await import('../../src/views/marketing/WeeklyReview.vue')

// A mounted section keeps listening for the page refresh until it is unmounted.
enableAutoUnmount(afterEach)

/**
 * Mount the page.
 *
 * @return {object} The wrapper.
 */
function mountPage() {
	return mount(WeeklyReview, { global: { mocks: { t: (_app, text) => text } } })
}

beforeEach(() => {
	api.fetchWeeklyReview.mockReset()
})

describe('WeeklyReview loading', () => {
	it('reads the review on mount', async () => {
		api.fetchWeeklyReview.mockResolvedValue({ weekStarting: '2026-11-02' })
		const wrapper = mountPage()
		expect(wrapper.vm.loading).toBe(true)
		await flushPromises()
		expect(api.fetchWeeklyReview).toHaveBeenCalledTimes(1)
		expect(wrapper.vm.review).toEqual({ weekStarting: '2026-11-02' })
		expect(wrapper.vm.loading).toBe(false)
		expect(wrapper.vm.error).toBe('')
	})

	it('shows the server error when reading fails', async () => {
		api.fetchWeeklyReview.mockRejectedValue({
			response: { data: { error: 'No review yet' } },
		})
		const wrapper = mountPage()
		await flushPromises()
		expect(wrapper.vm.error).toBe('No review yet')
		expect(wrapper.vm.loading).toBe(false)
	})

	it('falls back to its own message without a server error', async () => {
		api.fetchWeeklyReview.mockRejectedValue(new Error('network'))
		const wrapper = mountPage()
		await flushPromises()
		expect(wrapper.vm.error).toBe('Could not read the weekly review.')
	})
})

describe('WeeklyReview page refresh', () => {
	it('reads the review again when the page refreshes and tells the page to wait', async () => {
		api.fetchWeeklyReview.mockResolvedValueOnce(null)
		const wrapper = mountPage()
		await flushPromises()
		api.fetchWeeklyReview.mockResolvedValueOnce({ weekStarting: '2026-11-09' })
		let waited
		emit('cn:page:refresh', {
			waitUntil: (done) => {
				waited = done
			},
		})
		await waited
		expect(api.fetchWeeklyReview).toHaveBeenCalledTimes(2)
		expect(wrapper.vm.review).toEqual({ weekStarting: '2026-11-09' })
		expect(wrapper.vm.error).toBe('')
		expect(wrapper.vm.loading).toBe(false)
	})

	it('stops listening once it is gone', async () => {
		api.fetchWeeklyReview.mockResolvedValue(null)
		const wrapper = mountPage()
		await flushPromises()
		wrapper.unmount()
		emit('cn:page:refresh', {})
		await flushPromises()
		expect(api.fetchWeeklyReview).toHaveBeenCalledTimes(1)
	})
})

describe('WeeklyReview labels', () => {
	it('labels the week by day and month', async () => {
		api.fetchWeeklyReview.mockResolvedValue({
			weekStarting: '2026-11-02T00:00:00',
		})
		const wrapper = mountPage()
		await flushPromises()
		expect(wrapper.vm.weekLabel).toBe('2 November')
	})

	it('keeps an unparseable week as typed and none when missing', async () => {
		api.fetchWeeklyReview.mockResolvedValue({ weekStarting: 'soon' })
		const wrapper = mountPage()
		await flushPromises()
		expect(wrapper.vm.weekLabel).toBe('soon')
		wrapper.vm.review = null
		expect(wrapper.vm.weekLabel).toBe('')
	})

	it('labels when the review was composed, or nothing', async () => {
		api.fetchWeeklyReview.mockResolvedValue({
			generatedAt: '2026-11-09T07:05:00',
		})
		const wrapper = mountPage()
		await flushPromises()
		expect(wrapper.vm.generatedLabel).toMatch(/^Monday 9 November\b/)
		expect(wrapper.vm.generatedLabel).toMatch(/07:05$/)
		wrapper.vm.review = { generatedAt: 'not a date' }
		expect(wrapper.vm.generatedLabel).toBe('')
		wrapper.vm.review = {}
		expect(wrapper.vm.generatedLabel).toBe('')
	})
})
