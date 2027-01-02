// @vitest-environment jsdom
// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

// WaitingQuoteDialog is the shell the waiting-quote modals share: the
// no-quote line, the host's own lines, the error line and the button row.

import { mount } from '@vue/test-utils'
import { beforeAll, describe, expect, it, vi } from 'vitest'
import { h } from 'vue'

vi.mock('@conduction/nextcloud-vue', () => ({
	CnDialog: {
		name: 'CnDialog',
		props: ['name'],
		render() {
			return h('div', { role: 'dialog' }, [
				this.$slots.default?.(),
				this.$slots.actions?.(),
			])
		},
	},
}))
vi.mock('@nextcloud/vue', () => ({
	NcButton: {
		name: 'NcButton',
		props: { disabled: Boolean },
		emits: ['click'],
		render() {
			return h(
				'button',
				{ type: 'button', onClick: () => this.$emit('click') },
				this.$slots.default?.(),
			)
		},
	},
}))

let Dialog

beforeAll(async () => {
	globalThis.t = (app, text) => text
	Dialog = (await import('../../src/components/WaitingQuoteDialog.vue')).default
})

/**
 * @param {object} props The dialog's props.
 * @return {object} The wrapper, with a host line in the default slot.
 */
function mountDialog(props = {}) {
	return mount(Dialog, {
		props: { title: 'Send reminder', testidPrefix: 'reminder', ...props },
		slots: { default: '<p data-testid="host-line">host says</p>' },
		global: { mixins: [{ methods: { t: globalThis.t } }] },
	})
}

describe('WaitingQuoteDialog', () => {
	it('shows the loading line while the quote is read', () => {
		const w = mountDialog({ loading: true })
		expect(w.text()).toContain('Loading the quote')
		expect(w.find('[data-testid="host-line"]').exists()).toBe(false)
	})

	it('names the missing quote with the host prefix', () => {
		const w = mountDialog({ quote: null })
		expect(w.find('[data-testid="reminder-no-quote"]').exists()).toBe(true)
		expect(w.find('[data-testid="host-line"]').exists()).toBe(false)
	})

	it('shows the host lines and the send button once there is a quote to send', () => {
		const w = mountDialog({ quote: { id: 'q' }, canSend: true })
		expect(w.find('[data-testid="host-line"]').exists()).toBe(true)
		expect(w.find('[data-testid="reminder-send"]').text()).toBe('Send reminder')
	})

	it('emits send, and close from Cancel', async () => {
		const w = mountDialog({ quote: { id: 'q' }, canSend: true })
		await w.find('[data-testid="reminder-send"]').trigger('click')
		expect(w.emitted('send')).toHaveLength(1)
		await w.findAll('button')[0].trigger('click')
		expect(w.emitted('close')).toHaveLength(1)
	})

	it('reads Close once sent and hides the send button', () => {
		const w = mountDialog({ quote: { id: 'q' }, sent: true })
		expect(w.findAll('button')[0].text()).toBe('Close')
		expect(w.find('[data-testid="reminder-send"]').exists()).toBe(false)
	})

	it('shows the recipient line while nothing has been sent', () => {
		const w = mountDialog({ quote: { id: 'q' }, recipientText: 'Goes to Ann' })
		expect(w.find('[data-testid="reminder-recipient"]').text()).toBe('Goes to Ann')
		expect(w.find('[data-testid="reminder-no-recipient"]').exists()).toBe(false)
	})

	it('shows the no-recipient alert when there is no recipient line', () => {
		const w = mountDialog({ quote: { id: 'q' }, noRecipientText: 'Add an email' })
		const alert = w.find('[data-testid="reminder-no-recipient"]')
		expect(alert.text()).toBe('Add an email')
		expect(alert.attributes('role')).toBe('alert')
	})

	it('shows neither line once the send went out', () => {
		const w = mountDialog({
			quote: { id: 'q' },
			sent: true,
			recipientText: 'Goes to Ann',
			noRecipientText: 'Add an email',
		})
		expect(w.find('[data-testid="reminder-recipient"]').exists()).toBe(false)
		expect(w.find('[data-testid="reminder-no-recipient"]').exists()).toBe(false)
	})

	it('shows the error line as an alert', () => {
		const w = mountDialog({ quote: { id: 'q' }, error: 'Nope' })
		const alert = w.find('[role="alert"]')
		expect(alert.text()).toBe('Nope')
		expect(alert.classes()).toContain('waiting-quote-dialog__error')
	})
})
