// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The read both social post sections share through socialPostSectionMixin:
 * no read without a post id, `loading` while it runs, the section's own
 * error when it throws, and `loaded` once the first read ended.
 *
 * @spec openspec/specs/social-posts/spec.md#requirement-one-post-carries-per-network-variants
 */

import { flushPromises, shallowMount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import { h } from 'vue'

vi.mock('@nextcloud/event-bus', () => ({
	subscribe: vi.fn(),
	unsubscribe: vi.fn(),
}))

const { default: socialPostSectionMixin } =
	await import('../../src/components/marketing/socialPostSectionMixin.js')

/**
 * A section over the mixin whose read is the given function.
 *
 * @param {Function} read What `readSection(id)` does.
 * @param {string} postId The post id prop.
 * @return {object} The wrapper.
 */
function section(read, postId) {
	return shallowMount(
		{
			mixins: [socialPostSectionMixin],
			methods: {
				readSection: read,
				loadFailedMessage: () => 'The thing could not be loaded.',
			},
			render: () => h('div'),
		},
		{ props: { postId } },
	)
}

describe('socialPostSectionMixin load()', () => {
	it('does not read without a post id', async () => {
		const read = vi.fn(async () => {})
		const w = section(read, '')
		await flushPromises()
		expect(read).not.toHaveBeenCalled()
		expect(w.vm.loaded).toBe(false)
	})

	it('reads the post id, loading while it runs, then loaded', async () => {
		let finish
		const read = vi.fn(
			() =>
				new Promise((resolve) => {
					finish = resolve
				}),
		)
		const w = section(read, 'post-1')
		expect(read).toHaveBeenCalledWith('post-1')
		expect(w.vm.loading).toBe(true)
		finish()
		await flushPromises()
		expect(w.vm.loading).toBe(false)
		expect(w.vm.loaded).toBe(true)
		expect(w.vm.error).toBe('')
	})

	it("shows the section's own error when the read throws", async () => {
		const w = section(async () => {
			throw new Error('down')
		}, 'post-1')
		await flushPromises()
		expect(w.vm.error).toBe('The thing could not be loaded.')
		expect(w.vm.loading).toBe(false)
		expect(w.vm.loaded).toBe(true)
	})
})
