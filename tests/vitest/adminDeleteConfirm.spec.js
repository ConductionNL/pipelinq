// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The confirmation an admin section shows before it deletes a row (board
 * PqAdmin: every delete button asks first).
 *
 * @spec openspec/specs/callback-management/spec.md#requirement-an-admin-keeps-the-task-templates-on-the-admin-page-req-tta-001
 */

import { mount } from '@vue/test-utils'
import { beforeAll, describe, expect, it, vi } from 'vitest'
import { defineComponent, h } from 'vue'

vi.mock('@nextcloud/vue', () => ({
	NcButton: defineComponent({
		name: 'NcButton',
		inheritAttrs: false,
		props: { disabled: { type: Boolean, default: false } },
		emits: ['click'],
		setup(props, { slots, emit, attrs }) {
			return () =>
				h(
					'button',
					{
						'data-testid': attrs['data-testid'],
						disabled: props.disabled,
						onClick: () => emit('click'),
					},
					slots.default?.(),
				)
		},
	}),
}))

let AdminDeleteConfirm

beforeAll(async () => {
	globalThis.t = (app, text) => text
	AdminDeleteConfirm = (
		await import('../../src/components/admin/AdminDeleteConfirm.vue')
	).default
})

function mountIt(props) {
	return mount(AdminDeleteConfirm, {
		props,
		global: { mocks: { t: globalThis.t } },
	})
}

describe('AdminDeleteConfirm', () => {
	it('names what is deleted and answers Delete or Cancel', async () => {
		const w = mountIt({
			title: 'Delete template',
			question: 'Delete template "Afspraak"?',
			confirmTestid: 'x-confirm',
		})
		const dialog = w.find('[role="alertdialog"]')
		expect(dialog.attributes('aria-label')).toBe('Delete template')
		expect(w.text()).toContain('Delete template "Afspraak"?')
		await w.find('[data-testid="x-confirm"]').trigger('click')
		await w.findAll('button')[1].trigger('click')
		expect(w.emitted('confirm')).toHaveLength(1)
		expect(w.emitted('cancel')).toHaveLength(1)
	})

	it('cannot be answered while busy', () => {
		const w = mountIt({
			title: 'Delete field',
			question: 'Counting…',
			busy: true,
		})
		expect(w.findAll('button').every((button) => button.element.disabled)).toBe(
			true,
		)
		expect(w.find('[data-testid="admin-confirm-delete"]').exists()).toBe(true)
	})
})
