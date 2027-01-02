// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The head of a full-page create or edit form: Back to list and the title.
 *
 * @spec openspec/specs/appointment-booking/spec.md
 */

import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import { h } from 'vue'
import BackToListHeader from '../../src/components/BackToListHeader.vue'

const NcButton = {
	name: 'NcButton',
	props: { to: { type: Object, default: undefined } },
	emits: ['click'],
	setup(props, { slots, emit }) {
		return () => h('button', { onClick: () => emit('click') }, slots.default?.())
	},
}

/**
 * @param {object} props The header's props.
 * @return {object} The mounted header.
 */
function mountHeader(props) {
	return mount(BackToListHeader, {
		props,
		global: {
			mocks: { t: (_app, text) => text },
			stubs: { NcButton },
		},
	})
}

describe('BackToListHeader', () => {
	it('shows the title beside a Back to list button', () => {
		const wrapper = mountHeader({ title: 'New service' })
		expect(wrapper.get('h2').text()).toBe('New service')
		expect(wrapper.get('button').text()).toBe('Back to list')
	})

	it('links the button to the list route and emits nothing', async () => {
		const wrapper = mountHeader({
			title: 'New service',
			to: { name: 'Services' },
		})
		expect(wrapper.getComponent(NcButton).props('to')).toEqual({
			name: 'Services',
		})
		await wrapper.get('button').trigger('click')
		expect(wrapper.emitted('back')).toBeUndefined()
	})

	it('emits back when there is no list route', async () => {
		const wrapper = mountHeader({ title: 'New POS role' })
		await wrapper.get('button').trigger('click')
		expect(wrapper.emitted('back')).toHaveLength(1)
	})

	it('adds the page spacing only when inset', () => {
		expect(mountHeader({ title: 'A', inset: true }).classes()).toContain(
			'back-to-list-header--inset',
		)
		expect(mountHeader({ title: 'A' }).classes()).not.toContain(
			'back-to-list-header--inset',
		)
	})
})
