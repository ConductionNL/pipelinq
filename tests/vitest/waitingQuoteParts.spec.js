// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The parts both waiting-quote modals (Send for signing, Send reminder) share:
 * the line before there is a quote (loading, or none waits), and the button
 * row (Cancel or Close, and the send button only while there is something to
 * send, disabled while it goes out).
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md
 */

import { mount } from '@vue/test-utils'
import { beforeAll, describe, expect, it, vi } from 'vitest'
import { h } from 'vue'

vi.mock('@nextcloud/vue', () => ({
	NcButton: {
		name: 'NcButton',
		props: { disabled: Boolean, variant: String },
		emits: ['click'],
		render() {
			return h(
				'button',
				{ onClick: () => this.$emit('click') },
				this.$slots.default?.(),
			)
		},
	},
}))

let Notice
let Actions

beforeAll(async () => {
	globalThis.t = (_app, text) => text
	Notice = (await import('../../src/components/WaitingQuoteNotice.vue')).default
	Actions = (await import('../../src/components/WaitingQuoteSendActions.vue'))
		.default
})

describe('WaitingQuoteNotice', () => {
	it('says the quote is loading', () => {
		const w = mount(Notice, { props: { loading: true, testidPrefix: 'x' } })
		expect(w.text()).toBe('Loading the quote')
		expect(w.find('[data-testid="x-no-quote"]').exists()).toBe(false)
	})

	it('says no quote waits once loaded', () => {
		const w = mount(Notice, { props: { testidPrefix: 'x' } })
		expect(w.find('[data-testid="x-no-quote"]').text()).toBe(
			'This lead has no sent quote that waits for the client.',
		)
	})
})

describe('WaitingQuoteSendActions', () => {
	const props = { label: 'Send it', testid: 'x-send' }
	const buttons = (w) => w.findAllComponents({ name: 'NcButton' })

	it('offers Cancel and the send button while there is something to send', async () => {
		const w = mount(Actions, { props: { ...props, canSend: true } })
		const [cancel, send] = buttons(w)
		expect(cancel.text()).toBe('Cancel')
		expect(send.text()).toBe('Send it')
		expect(send.attributes('data-testid')).toBe('x-send')
		expect(send.props()).toEqual({ disabled: false, variant: 'primary' })
		await send.trigger('click')
		await cancel.trigger('click')
		expect(w.emitted('send')).toHaveLength(1)
		expect(w.emitted('close')).toHaveLength(1)
	})

	it('disables the send while it goes out', () => {
		const w = mount(Actions, {
			props: { ...props, canSend: true, sending: true },
		})
		expect(buttons(w)[1].props('disabled')).toBe(true)
	})

	it('shows only Close once sent, and only Cancel with nothing to send', () => {
		const sent = mount(Actions, { props: { ...props, sent: true } })
		expect(buttons(sent).map((b) => b.text())).toEqual(['Close'])
		const nothing = mount(Actions, { props })
		expect(buttons(nothing).map((b) => b.text())).toEqual(['Cancel'])
	})
})
