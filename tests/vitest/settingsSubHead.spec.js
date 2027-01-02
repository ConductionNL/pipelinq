// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The sub-head above a list in a settings card: its title, its line and the
 * buttons it is given.
 *
 * @spec openspec/changes/archive/2026-07-06-outbound-messaging-provider-wiring/tasks.md#task-4.1
 */

import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import SettingsSubHead from '../../src/components/admin/SettingsSubHead.vue'

describe('SettingsSubHead', () => {
	it('shows the title, its line and the given buttons at the end', () => {
		const wrapper = mount(SettingsSubHead, {
			props: {
				heading: 'Providers',
				description: 'WhatsApp and SMS senders.',
			},
			slots: {
				default: '<button>Refresh</button><button>Add provider</button>',
			},
		})
		expect(wrapper.get('h3').text()).toBe('Providers')
		expect(wrapper.get('p').text()).toBe('WhatsApp and SMS senders.')
		expect(
			wrapper
				.findAll('.settings-sub-head__actions button')
				.map((b) => b.text()),
		).toEqual(['Refresh', 'Add provider'])
	})

	it('leaves out the line when there is none', () => {
		const wrapper = mount(SettingsSubHead, { props: { heading: 'Templates' } })
		expect(wrapper.find('p').exists()).toBe(false)
	})
})
