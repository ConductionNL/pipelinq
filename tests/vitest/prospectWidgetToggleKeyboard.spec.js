// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Prospect Discovery widget header: the expand toggle is a native button
 * (so Enter and Space act as a click) and aria-expanded follows its state.
 *
 * @spec openspec/specs/accessible-interactive-controls/spec.md
 */

import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import { reactive } from 'vue'

const store = vi.hoisted(() => ({ current: null }))

vi.mock('../../src/store/modules/prospect.js', () => ({
	useProspectStore: () => store.current,
}))
vi.mock('vue-material-design-icons/Refresh.vue', () => ({
	default: { name: 'Refresh', render: () => null },
}))
vi.mock('@nextcloud/vue', async () => {
	const { defineComponent: define, h: render } = await import('vue')
	return {
		NcButton: define({
			name: 'NcButton',
			emits: ['click'],
			render() {
				return render(
					'button',
					{ onClick: (e) => this.$emit('click', e) },
					this.$slots.default?.(),
				)
			},
		}),
		NcLoadingIcon: define({
			name: 'NcLoadingIcon',
			render: () => render('span', { class: 'loading' }),
		}),
	}
})

const mocks = { t: (app, text) => text }
const { default: ProspectWidget } =
	await import('../../src/components/ProspectWidget.vue')

describe('ProspectWidget expand toggle', () => {
	it('is a native button whose aria-expanded follows each activation', async () => {
		store.current = reactive({
			prospects: [],
			total: 0,
			loading: false,
			error: null,
			cachedAt: null,
			fetchProspects: vi.fn(),
		})
		const w = mount(ProspectWidget, { global: { mocks } })
		const toggle = w.find('.prospect-widget__expand-toggle')
		expect(toggle.element.tagName).toBe('BUTTON')
		expect(toggle.attributes('aria-expanded')).toBe('false')
		expect(w.find('.prospect-widget__body').exists()).toBe(false)

		await toggle.trigger('click')
		expect(toggle.attributes('aria-expanded')).toBe('true')
		expect(w.find('.prospect-widget__body').exists()).toBe(true)

		await toggle.trigger('click')
		expect(toggle.attributes('aria-expanded')).toBe('false')
		expect(w.find('.prospect-widget__body').exists()).toBe(false)
	})
})
