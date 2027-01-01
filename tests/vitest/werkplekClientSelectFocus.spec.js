/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Customer Support page's client picker starts on the first client, keeps
 * a client in focus and writes the choice to the page workspace.
 *
 * @spec openspec/specs/kcc-werkplek/spec.md
 */

import { beforeAll, beforeEach, describe, expect, it, vi } from 'vitest'

const hoisted = vi.hoisted(() => ({
	store: { registerObjectType: vi.fn(), fetchCollectionForOptions: vi.fn() },
}))

vi.mock('../../src/store/modules/object.js', () => ({
	useObjectStore: () => hoisted.store,
}))
vi.mock('@conduction/nextcloud-vue', () => ({
	CnResourceSelect: { name: 'CnResourceSelect', render: () => null },
}))

let component

beforeAll(async () => {
	component = (
		await import('../../src/views/werkplek/widgets/WerkplekClientSelect.vue')
	).default
})

beforeEach(() => {
	hoisted.store.registerObjectType.mockReset()
	hoisted.store.fetchCollectionForOptions.mockReset()
})

/**
 * A stand-in for the component instance, bound to its methods and computed.
 *
 * @param {object|null} holder The injected workspace context.
 * @return {object} The instance.
 */
function instance(holder) {
	const vm = { cnWorkspaceContext: holder }
	Object.defineProperty(vm, 'workspace', {
		get: () => (holder && 'value' in holder ? holder.value : holder),
	})
	Object.defineProperty(vm, 'selectedClient', {
		get: () => component.computed.selectedClient.call(vm),
	})
	vm.onSelect = component.methods.onSelect.bind(vm)
	vm.selectFirstClient = component.methods.selectFirstClient.bind(vm)
	return vm
}

describe('onSelect', () => {
	it('writes the client into a ref-shaped workspace and keeps the other keys', () => {
		const holder = { value: { other: 1, selectedClient: 'a' } }
		instance(holder).onSelect('b')
		expect(holder.value).toEqual({ other: 1, selectedClient: 'b' })
	})

	it('writes the client onto a plain workspace bag', () => {
		const holder = { other: 1 }
		instance(holder).onSelect('b')
		expect(holder).toEqual({ other: 1, selectedClient: 'b' })
	})

	it('ignores an empty choice and a missing workspace', () => {
		const holder = { selectedClient: 'a' }
		instance(holder).onSelect('')
		expect(holder.selectedClient).toBe('a')
		expect(() => instance(null).onSelect('b')).not.toThrow()
	})
})

describe('selectedClient', () => {
	it('is the client id as text, or empty when there is none', () => {
		expect(instance({ selectedClient: 7 }).selectedClient).toBe('7')
		expect(instance({ value: {} }).selectedClient).toBe('')
		expect(instance(null).selectedClient).toBe('')
	})
})

describe('selectFirstClient', () => {
	it('selects the first client the store lists, by id or by @self id', async () => {
		hoisted.store.fetchCollectionForOptions.mockResolvedValueOnce([{ id: 'c1' }])
		const holder = { value: {} }
		await instance(holder).selectFirstClient()
		expect(hoisted.store.registerObjectType).toHaveBeenCalledWith(
			'pipelinq-client',
			'client',
			'pipelinq',
		)
		expect(hoisted.store.fetchCollectionForOptions).toHaveBeenCalledWith(
			'pipelinq-client',
			{ _limit: 1 },
		)
		expect(holder.value.selectedClient).toBe('c1')

		hoisted.store.fetchCollectionForOptions.mockResolvedValueOnce([
			{ '@self': { id: 'c2' } },
		])
		const other = { value: {} }
		await instance(other).selectFirstClient()
		expect(other.value.selectedClient).toBe('c2')
	})

	it('selects nothing when there are no clients and carries on when the type is registered already', async () => {
		hoisted.store.registerObjectType.mockImplementation(() => {
			throw new Error('registered')
		})
		hoisted.store.fetchCollectionForOptions.mockResolvedValueOnce([])
		const holder = { value: {} }
		await instance(holder).selectFirstClient()
		expect(holder.value.selectedClient).toBeUndefined()
	})

	it('does not overwrite a client chosen while the list was loading', async () => {
		const holder = { value: {} }
		hoisted.store.fetchCollectionForOptions.mockImplementationOnce(async () => {
			holder.value = { selectedClient: 'chosen' }
			return [{ id: 'c1' }]
		})
		await instance(holder).selectFirstClient()
		expect(holder.value.selectedClient).toBe('chosen')
	})
})

describe('created', () => {
	it('preselects only when the page has no client in focus', () => {
		const vm = instance({ value: { selectedClient: 'a' } })
		vm.selectFirstClient = vi.fn()
		component.created.call(vm)
		expect(vm.selectFirstClient).not.toHaveBeenCalled()

		const empty = instance({ value: {} })
		empty.selectFirstClient = vi.fn()
		component.created.call(empty)
		expect(empty.selectFirstClient).toHaveBeenCalledTimes(1)
	})
})
