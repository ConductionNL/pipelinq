import { mount } from '@vue/test-utils'
// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A section that takes the page's period reads it from the dashboard's
 * workspace when it is a tab of a declared page.
 *
 * @spec openspec/changes/declarative-pages-g3-2-search-queries/specs/marketing-campaign-attribution/spec.md
 */
import { describe, expect, it } from 'vitest'
import { h, ref } from 'vue'
import { workspaceTabWidget, workspaceValues } from '../../src/components/widgets/workspaceTabWidget.js'

const Section = {
	name: 'Section',
	props: { days: { type: Number, default: 0 }, embedded: { type: Boolean, default: false } },
	render() {
		return h('p', { class: 'section' }, `${this.embedded ? 'embedded' : 'page'} ${this.days}`)
	},
}

const Widget = workspaceTabWidget({
	name: 'SectionWidget',
	section: Section,
	mapProps: ({ workspace }) => ({
		days: Number(workspace.days) || 28,
		embedded: true,
	}),
})

describe('workspaceValues', () => {
	it('unwraps a ref and accepts a plain object', () => {
		expect(workspaceValues(ref({ days: 7 }))).toEqual({ days: 7 })
		expect(workspaceValues({ days: 90 })).toEqual({ days: 90 })
		expect(workspaceValues(null)).toEqual({})
		expect(workspaceValues(ref(null))).toEqual({})
	})
})

describe('workspaceTabWidget', () => {
	it('passes the page filter value from the workspace to the section', async () => {
		const workspace = ref({ days: 7 })
		const wrapper = mount(Widget, { global: { provide: { cnWorkspaceContext: workspace } } })
		expect(wrapper.find('.section').text()).toBe('embedded 7')
		workspace.value = { days: 90 }
		await wrapper.vm.$nextTick()
		expect(wrapper.find('.section').text()).toBe('embedded 90')
	})

	it('falls back to the mapped default without a workspace', () => {
		const wrapper = mount(Widget)
		expect(wrapper.find('.section').text()).toBe('embedded 28')
	})
})
