/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * What the campaign and journey form dialogs share through their mixin: the id
 * of the record being edited, whether one is, how the host page is re-read after
 * a save, and the error a failed request shows.
 */

import { beforeEach, describe, expect, it, vi } from 'vitest'

const emit = vi.fn()
vi.mock('@nextcloud/event-bus', () => ({ emit: (...args) => emit(...args) }))

const { default: mixin } = await import('../../src/dialogs/hostedFormDialogMixin.js')

/**
 * @param {object|null} item The record the host passed.
 * @return {string} The id the mixin reads from it.
 */
function recordId(item) {
	return mixin.computed.hostedRecordId.call({ item })
}

describe('hostedFormDialogMixin', () => {
	beforeEach(() => {
		emit.mockReset()
	})

	it('reads the id from the record, its @self block or its uuid, in that order', () => {
		expect(recordId({ id: 7, '@self': { id: 'self' }, uuid: 'u' })).toBe('7')
		expect(recordId({ '@self': { id: 'self' }, uuid: 'u' })).toBe('self')
		expect(recordId({ uuid: 'u' })).toBe('u')
	})

	it('has no id when creating a record', () => {
		expect(recordId(null)).toBe('')
		expect(recordId({})).toBe('')
	})

	it('is editing only when the record has an id', () => {
		expect(mixin.computed.isEditing.call({ hostedRecordId: 'c1' })).toBe(true)
		expect(mixin.computed.isEditing.call({ hostedRecordId: '' })).toBe(false)
	})

	it('re-reads the index list when the host passed refresh', () => {
		const refresh = vi.fn()
		mixin.methods.refreshHost.call({ refresh })
		expect(refresh).toHaveBeenCalledTimes(1)
		expect(emit).not.toHaveBeenCalled()
	})

	it('re-reads the whole page when the host passed no refresh', () => {
		mixin.methods.refreshHost.call({ refresh: null })
		expect(emit).toHaveBeenCalledWith('cn:page:refresh', {})
	})

	it('shows the error the server answered, else the fallback', () => {
		const requestError = mixin.methods.requestError
		expect(
			requestError({ response: { data: { error: 'Refused' } } }, 'Fallback'),
		).toBe('Refused')
		expect(requestError({ response: { data: {} } }, 'Fallback')).toBe('Fallback')
		expect(requestError(new Error('network'), 'Fallback')).toBe('Fallback')
	})
})
