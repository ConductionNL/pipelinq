/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * What the create dialogs share: validity, saving and opening the created record.
 *
 * @spec openspec/specs/lead-management/spec.md#requirement-linked-party-selection-on-the-create-form-mvp
 */

import { beforeEach, describe, expect, it, vi } from 'vitest'

const dialogs = vi.hoisted(() => ({ showError: vi.fn() }))
vi.mock('@nextcloud/dialogs', () => dialogs)

const { default: mixin } = await import('../../src/mixins/createDialogMixin.js')

/**
 * @param {object|undefined} router The host's router.
 * @return {object} A host with the mixin bound and a spied `$emit`.
 */
function host(router) {
	const vm = { ...mixin.data(), $emit: vi.fn(), $router: router }
	vm.goToDetail = mixin.methods.goToDetail.bind(vm)
	return vm
}

describe('createDialogMixin', () => {
	it('starts invalid and not saving', () => {
		expect(mixin.data()).toEqual({ valid: false, saving: false })
	})

	it('closes and routes to the created record', () => {
		const router = { push: vi.fn(() => Promise.resolve()) }
		const vm = host(router)
		vm.goToDetail('LeadDetail', 'l-1')
		expect(vm.$emit).toHaveBeenCalledWith('close')
		expect(router.push).toHaveBeenCalledWith({
			name: 'LeadDetail',
			params: { id: 'l-1' },
		})
	})

	it('swallows a rejected navigation', async () => {
		const rejected = Promise.reject(new Error('duplicated'))
		const catcher = vi.spyOn(rejected, 'catch')
		const router = { push: vi.fn(() => rejected) }
		host(router).goToDetail('LeadDetail', 'l-1')
		expect(catcher).toHaveBeenCalledTimes(1)
		await expect(catcher.mock.results[0].value).resolves.toBeUndefined()
	})

	it('only closes without an id', () => {
		const router = { push: vi.fn() }
		const vm = host(router)
		vm.goToDetail('LeadDetail', '')
		expect(vm.$emit).toHaveBeenCalledWith('close')
		expect(router.push).not.toHaveBeenCalled()
	})

	it('only closes without a router', () => {
		const vm = host(undefined)
		expect(() => vm.goToDetail('LeadDetail', 'l-1')).not.toThrow()
		expect(vm.$emit).toHaveBeenCalledWith('close')
	})

	it('submit asks the form to validate and save', () => {
		const onSave = vi.fn()
		mixin.methods.submit.call({ $refs: { form: { onSave } } })
		expect(onSave).toHaveBeenCalledTimes(1)
	})
})

describe('createDialogMixin.saveCreated', () => {
	beforeEach(() => {
		dialogs.showError.mockReset()
	})

	/**
	 * @param {object} store The host's object store.
	 * @return {object} A host with `saveCreated` bound.
	 */
	function saver(store) {
		const vm = { ...mixin.data(), $emit: vi.fn(), objectStore: store }
		vm.saveCreated = mixin.methods.saveCreated.bind(vm)
		return vm
	}

	it('saves the record, says created with its id and returns it', async () => {
		const store = { saveObject: vi.fn().mockResolvedValue({ id: 'l-1' }), getError: vi.fn() }
		const vm = saver(store)
		const pending = vm.saveCreated('lead', { title: 'x' }, 'Failed')
		expect(vm.saving).toBe(true)
		expect(await pending).toEqual({ id: 'l-1' })
		expect(store.saveObject).toHaveBeenCalledWith('lead', { title: 'x' })
		expect(vm.$emit).toHaveBeenCalledWith('created', 'l-1')
		expect(vm.saving).toBe(false)
		expect(dialogs.showError).not.toHaveBeenCalled()
	})

	it("shows the store's error on a refusal and emits nothing", async () => {
		const store = {
			saveObject: vi.fn().mockResolvedValue(null),
			getError: vi.fn(() => ({ message: 'Title is required' })),
		}
		const vm = saver(store)
		expect(await vm.saveCreated('lead', {}, 'Failed to create lead.')).toBeNull()
		expect(store.getError).toHaveBeenCalledWith('lead')
		expect(dialogs.showError).toHaveBeenCalledWith('Title is required')
		expect(vm.$emit).not.toHaveBeenCalled()
		expect(vm.saving).toBe(false)
	})

	it('falls back to the given message when the store has no error', async () => {
		const store = { saveObject: vi.fn().mockResolvedValue(null), getError: vi.fn(() => null) }
		await saver(store).saveCreated('ticket', {}, 'Failed to create request.')
		expect(dialogs.showError).toHaveBeenCalledWith('Failed to create request.')
	})

	it('clears saving when the store throws', async () => {
		const store = { saveObject: vi.fn().mockRejectedValue(new Error('down')), getError: vi.fn() }
		const vm = saver(store)
		await expect(vm.saveCreated('lead', {}, 'Failed')).rejects.toThrow('down')
		expect(vm.saving).toBe(false)
	})
})
