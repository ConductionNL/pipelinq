// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The confirmation a portal form shows: announced politely, and nothing
 * without a message.
 */

import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import PortalStatusMessage from '../../src/portal/components/PortalStatusMessage.vue'

describe('PortalStatusMessage', () => {
	it('shows the message as a polite status', () => {
		const w = mount(PortalStatusMessage, { props: { message: 'Access has been granted.' } })
		const p = w.find('p')
		expect(p.text()).toBe('Access has been granted.')
		expect(p.attributes('role')).toBe('status')
		expect(p.attributes('aria-live')).toBe('polite')
		expect(p.classes()).toContain('portal-success')
	})

	it('renders nothing without a message', () => {
		expect(mount(PortalStatusMessage).find('p').exists()).toBe(false)
		expect(mount(PortalStatusMessage, { props: { message: '' } }).find('p').exists()).toBe(false)
	})
})

describe('PortalStatusMessage with slot content', () => {
	it('shows the slot instead of the message text', () => {
		const w = mount(PortalStatusMessage, {
			slots: { default: '<a href="/export.zip">Your export is ready to download.</a>' },
		})
		expect(w.find('p').attributes('role')).toBe('status')
		expect(w.find('a').attributes('href')).toBe('/export.zip')
	})
})
