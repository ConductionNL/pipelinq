// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The last two cells of a sale line: its total, the row's own action and
 * the remove button.
 */

import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'

globalThis.t = (_app, text) => text

const { default: PosLineRowTail } =
	await import('../../src/components/pos/PosLineRowTail.vue')

/**
 * Mount the tail inside a row, with the row's own action in the slot.
 *
 * @return {object} The wrapper.
 */
function tail() {
	return mount(
		{
			components: { PosLineRowTail },
			template:
				'<table><tbody><tr><PosLineRowTail total="€ 7,50" @remove="$emit(\'remove\')"><button data-testid="own">Own</button></PosLineRowTail></tr></tbody></table>',
		},
		{ global: { mocks: { t: (_app, text) => text } } },
	)
}

describe('PosLineRowTail', () => {
	it('shows the total in its own cell', () => {
		expect(tail().find('.pos-line-row__total').text()).toBe('€ 7,50')
	})

	it('puts the row action before the remove button', () => {
		const buttons = tail().findAll('.pos-line-row__actions button')

		expect(buttons).toHaveLength(2)
		expect(buttons[0].attributes('data-testid')).toBe('own')
		expect(buttons[1].attributes('aria-label')).toBe('Remove line')
	})

	it('emits remove when the remove button is clicked', async () => {
		const wrapper = tail()

		await wrapper.findAll('.pos-line-row__actions button')[1].trigger('click')

		expect(wrapper.emitted('remove')).toHaveLength(1)
	})
})
