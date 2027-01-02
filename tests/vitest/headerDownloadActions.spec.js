// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Download and Buildiq edit buttons in the header of the search queries
 * and send performance pages: Download carries the page's test id, is disabled
 * while there is nothing to download, and emits download when clicked.
 */

import { mount } from '@vue/test-utils'
import { beforeAll, describe, expect, it, vi } from 'vitest'
import { h } from 'vue'

vi.mock('@nextcloud/vue', () => ({
	NcButton: {
		name: 'NcButton',
		props: ['disabled', 'variant'],
		emits: ['click'],
		render() {
			return h(
				'button',
				{ disabled: this.disabled, onClick: () => this.$emit('click') },
				[this.$slots.icon?.(), this.$slots.default?.()],
			)
		},
	},
}))

vi.mock('@conduction/nextcloud-vue', () => ({
	CnBuildiqEditButton: { name: 'CnBuildiqEditButton', render: () => h('span', { class: 'edit' }) },
}))

vi.mock('vue-material-design-icons/Download.vue', () => ({
	default: { name: 'Download', render: () => h('i', 'download-icon') },
}))

globalThis.t = (_app, text) => text
const global = { mocks: { t: globalThis.t } }

let HeaderDownloadActions
beforeAll(async () => {
	HeaderDownloadActions = (await import('../../src/components/HeaderDownloadActions.vue'))
		.default
})

/**
 * @param {object} props The component props.
 * @return {object} The mounted component.
 */
function mountActions(props = {}) {
	return mount(HeaderDownloadActions, { props, global })
}

describe('HeaderDownloadActions', () => {
	it('offers Download with the test id and emits download on click', async () => {
		const wrapper = mountActions({ testid: 'search-queries-download' })
		const download = wrapper.find('button')
		expect(download.text()).toContain('Download')
		expect(download.attributes('data-testid')).toBe('search-queries-download')
		expect(download.element.disabled).toBe(false)
		await download.trigger('click')
		expect(wrapper.emitted('download')).toHaveLength(1)
	})

	it('disables Download while there is nothing to download', async () => {
		const wrapper = mountActions({ disabled: true })
		const download = wrapper.find('button')
		expect(download.element.disabled).toBe(true)
		expect(download.attributes('data-testid')).toBeUndefined()
		await download.trigger('click')
		expect(wrapper.emitted('download')).toBeUndefined()
	})

	it('shows the Buildiq edit button beside Download', () => {
		expect(mountActions().find('.edit').exists()).toBe(true)
	})
})
