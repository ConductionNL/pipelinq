// @vitest-environment jsdom
// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

// The scope both XWiki views search in: space and tags, with empty defaults.

import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import { h } from 'vue'
import xwikiScopeMixin from '../../src/mixins/xwikiScopeMixin.js'

const Host = { mixins: [xwikiScopeMixin], render: () => h('div') }

describe('xwikiScopeMixin', () => {
	it('defaults to every space and no tags', () => {
		const w = mount(Host)
		expect(w.props('space')).toBe('')
		expect(w.props('tags')).toEqual([])
	})

	it('takes the space and tags the host gives', () => {
		const w = mount(Host, { props: { space: 'Help', tags: ['faq'] } })
		expect(w.props('space')).toBe('Help')
		expect(w.props('tags')).toEqual(['faq'])
	})

	it('gives each host its own tags array', () => {
		expect(mount(Host).props('tags')).not.toBe(mount(Host).props('tags'))
	})
})
