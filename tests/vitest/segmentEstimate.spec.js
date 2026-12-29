// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The segment form's estimate (SegmentEstimate, the rules field's hint
 * widget): no preview while a condition is unfinished, one debounced preview
 * with the audience and the whole tree once every condition is filled in, the
 * count or the validator's message as the answer, and a pending preview
 * dropped on unmount.
 *
 * @spec openspec/specs/marketing-ui/spec.md#scenario-the-preview-counts-the-whole-tree
 */

import { mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

const post = vi.fn()
vi.mock('@nextcloud/axios', () => ({ default: { post: (...a) => post(...a) } }))
vi.mock('@nextcloud/router', () => ({ generateUrl: (p) => '/index.php' + p }))
vi.mock('@nextcloud/vue', () => ({
	NcLoadingIcon: { template: '<i />' },
	NcNoteCard: { template: '<div class="note"><slot /></div>' },
}))
vi.mock('vue-material-design-icons/AccountGroup.vue', () => ({
	default: { template: '<i />' },
}))

const { default: SegmentEstimate } =
	await import('../../src/components/SegmentEstimate.vue')

const LEAF = { field: 'place', operator: 'equals', value: 'Zuiddrecht' }
const tick = () => new Promise((r) => setTimeout(r, 0))

function open(value, formData = { entityType: 'customer' }) {
	return mount(SegmentEstimate, {
		props: { value, formData },
		global: { mocks: { t: (_a, s) => s } },
	})
}

beforeEach(() => {
	globalThis.t = (_a, s) => s
	post.mockReset()
	vi.useFakeTimers()
})
afterEach(() => {
	vi.useRealTimers()
})

describe('SegmentEstimate', () => {
	it('says there are no conditions and asks nothing for an empty tree', async () => {
		const w = open({ type: 'AND', children: [] })
		vi.advanceTimersByTime(1000)
		expect(post).not.toHaveBeenCalled()
		expect(w.text()).toContain('No conditions yet.')
	})

	it('asks nothing while a condition or a group is unfinished', async () => {
		const w = open({
			type: 'AND',
			children: [LEAF, { type: 'OR', children: [] }],
		})
		vi.advanceTimersByTime(1000)
		expect(post).not.toHaveBeenCalled()
		await w.vm.$nextTick()
		expect(w.text()).toContain('Complete every condition to see the estimate.')
	})

	it('sends one preview with the audience and the whole tree, and shows the count', async () => {
		post.mockResolvedValue({ data: { valid: true, estimatedSize: 12 } })
		const tree = {
			type: 'AND',
			children: [
				LEAF,
				{
					type: 'OR',
					children: [
						{ field: 'industry', operator: 'equals', value: 'horeca' },
					],
				},
			],
		}
		const w = open(tree)
		vi.advanceTimersByTime(399)
		expect(post).not.toHaveBeenCalled()
		vi.advanceTimersByTime(1)
		vi.useRealTimers()
		await tick()
		await tick()
		expect(post).toHaveBeenCalledTimes(1)
		expect(post).toHaveBeenCalledWith(
			'/index.php/apps/pipelinq/api/segments/preview',
			{ entityType: 'customer', rules: tree },
		)
		expect(w.text()).toContain('Estimated members:')
		expect(w.text()).toContain('12')
	})

	it('reads a bare stored condition as one AND group', async () => {
		post.mockResolvedValue({ data: { valid: true, estimatedSize: 1 } })
		open(LEAF)
		vi.advanceTimersByTime(400)
		expect(post.mock.calls[0][1].rules).toEqual({
			type: 'AND',
			children: [LEAF],
		})
	})

	it('puts a validator message with a node path on that node and holds Save with it', async () => {
		post.mockResolvedValue({
			data: {
				valid: false,
				error: '$.children[0]: field "x" is not declared.',
			},
		})
		const w = open({ type: 'AND', children: [LEAF] })
		vi.advanceTimersByTime(400)
		vi.useRealTimers()
		await tick()
		await tick()
		expect(w.emitted('nodeErrors').at(-1)[0]).toEqual({
			'$.children[0]': 'field "x" is not declared.',
		})
		expect(w.emitted('invalid').at(-1)[0]).toBe('field "x" is not declared.')
		expect(w.find('.note').exists()).toBe(false)
	})

	it('shows a root-level message here without its path', async () => {
		post.mockResolvedValue({
			data: { valid: false, error: '$: the group is empty.' },
		})
		const w = open({ type: 'AND', children: [LEAF] })
		vi.advanceTimersByTime(400)
		vi.useRealTimers()
		await tick()
		await tick()
		expect(w.find('.note').text()).toBe('the group is empty.')
		expect(w.emitted('nodeErrors')).toBeUndefined()
	})

	it('holds Save while checking and releases it once the rules are valid', async () => {
		post.mockResolvedValue({ data: { valid: true, estimatedSize: 2 } })
		const w = open({ type: 'AND', children: [LEAF] })
		await w.vm.$nextTick()
		expect(w.emitted('invalid').at(-1)[0]).toBe('Checking rules…')
		vi.advanceTimersByTime(400)
		vi.useRealTimers()
		await tick()
		await tick()
		expect(w.emitted('invalid').at(-1)[0]).toBeNull()
	})

	it('leaves Save to the form while the tree is empty or unfinished', () => {
		const w = open({ type: 'AND', children: [] })
		expect(w.emitted('invalid').at(-1)[0]).toBeNull()
	})

	it('says it could not validate when the preview fails', async () => {
		post.mockRejectedValue(new Error('offline'))
		const w = open({ type: 'AND', children: [LEAF] })
		vi.advanceTimersByTime(400)
		vi.useRealTimers()
		await tick()
		await tick()
		expect(w.find('.note').text()).toBe('Could not validate rules.')
		expect(w.emitted('invalid').at(-1)[0]).toBe('Could not validate rules.')
	})

	it('asks again when the audience changes, not when an equal tree comes back', async () => {
		post.mockResolvedValue({ data: { valid: true, estimatedSize: 3 } })
		const w = open({ type: 'AND', children: [LEAF] })
		vi.advanceTimersByTime(400)
		await w.setProps({ value: { type: 'AND', children: [{ ...LEAF }] } })
		vi.advanceTimersByTime(400)
		expect(post).toHaveBeenCalledTimes(1)
		await w.setProps({ formData: { entityType: 'contact' } })
		vi.advanceTimersByTime(400)
		expect(post).toHaveBeenCalledTimes(2)
		expect(post.mock.calls[1][1].entityType).toBe('contact')
	})

	it('drops a pending preview on unmount', () => {
		const w = open({ type: 'AND', children: [LEAF] })
		w.unmount()
		vi.advanceTimersByTime(1000)
		expect(post).not.toHaveBeenCalled()
	})
})
