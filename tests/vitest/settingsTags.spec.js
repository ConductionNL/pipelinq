// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The requests the settings tag lists (lead sources, request channels) share:
 * the list URL, loading a list into a store, sending one change that must
 * answer success, keeping a failure's message in the store, and putting a
 * renamed tag in place.
 */

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/router', () => ({ generateUrl: (path) => '/index.php' + path }))

const {
	addSettingsTag,
	keepingError,
	loadSettingsTags,
	removeSettingsTag,
	renameSettingsTag,
	replaceTag,
	sendSettingsTagChange,
	settingsTagsUrl,
} = await import('../../src/store/modules/settingsTags.js')

beforeEach(() => {
	globalThis.OC = { requestToken: 'tok-1' }
	globalThis.fetch = vi.fn()
})

afterEach(() => {
	delete globalThis.OC
	vi.restoreAllMocks()
})

describe('settingsTagsUrl', () => {
	it('addresses a settings list of the app', () => {
		expect(settingsTagsUrl('lead-sources')).toBe(
			'/index.php/apps/pipelinq/api/settings/lead-sources',
		)
	})
})

describe('loadSettingsTags', () => {
	it('fills the store with the tags, with loading on meanwhile and off after', async () => {
		fetch.mockResolvedValue({
			ok: true,
			json: async () => ({ tags: [{ id: 'a' }] }),
		})
		const store = { loading: false, error: 'old', tags: [] }

		const pending = loadSettingsTags(store, {
			url: '/list',
			what: 'lead sources',
		})
		expect(store.loading).toBe(true)
		expect(store.error).toBeNull()
		await pending

		expect(store.tags).toEqual([{ id: 'a' }])
		expect(store.loading).toBe(false)
		expect(fetch).toHaveBeenCalledWith('/list', {
			headers: {
				'Content-Type': 'application/json',
				requesttoken: 'tok-1',
				'OCS-APIREQUEST': 'true',
			},
		})
	})

	it('reads an answer without tags as none', async () => {
		fetch.mockResolvedValue({ ok: true, json: async () => ({}) })
		const store = { loading: false, error: null, tags: [{ id: 'old' }] }

		await loadSettingsTags(store, { url: '/list', what: 'lead sources' })

		expect(store.tags).toEqual([])
	})

	it('keeps the failure, with its status, in the store and logs it', async () => {
		const log = vi.spyOn(console, 'error').mockImplementation(() => {})
		fetch.mockResolvedValue({ ok: false, status: 503 })
		const store = { loading: false, error: null, tags: [{ id: 'kept' }] }

		await loadSettingsTags(store, { url: '/list', what: 'request channels' })

		expect(store.error).toBe('Failed to fetch request channels (503)')
		expect(store.tags).toEqual([{ id: 'kept' }])
		expect(store.loading).toBe(false)
		expect(log).toHaveBeenCalled()
	})
})

describe('sendSettingsTagChange', () => {
	it('sends the method and the JSON body and answers what the server answered', async () => {
		fetch.mockResolvedValue({
			ok: true,
			json: async () => ({ success: true, tag: { id: 'a' } }),
		})

		const answer = await sendSettingsTagChange('/list', {
			method: 'POST',
			body: { name: 'Web' },
			failure: 'Failed to add',
		})

		expect(answer).toEqual({ success: true, tag: { id: 'a' } })
		expect(fetch.mock.calls[0][1].method).toBe('POST')
		expect(fetch.mock.calls[0][1].body).toBe('{"name":"Web"}')
	})

	it('sends no body for a change without one', async () => {
		fetch.mockResolvedValue({ ok: true, json: async () => ({ success: true }) })

		await sendSettingsTagChange('/list/a', {
			method: 'DELETE',
			failure: 'Failed to remove',
		})

		expect(fetch.mock.calls[0][1]).not.toHaveProperty('body')
	})

	it('throws the failure with the status when the request is refused', async () => {
		fetch.mockResolvedValue({ ok: false, status: 403 })

		await expect(
			sendSettingsTagChange('/list', {
				method: 'POST',
				body: {},
				failure: 'Failed to add',
			}),
		).rejects.toThrow('Failed to add (403)')
	})

	it("throws the server's message, else the failure, when the answer is not a success", async () => {
		fetch.mockResolvedValueOnce({
			ok: true,
			json: async () => ({ success: false, message: 'Name taken' }),
		})
		await expect(
			sendSettingsTagChange('/list', {
				method: 'POST',
				body: {},
				failure: 'Failed to add',
			}),
		).rejects.toThrow('Name taken')

		fetch.mockResolvedValueOnce({
			ok: true,
			json: async () => ({ success: false }),
		})
		await expect(
			sendSettingsTagChange('/list', {
				method: 'POST',
				body: {},
				failure: 'Failed to add',
			}),
		).rejects.toThrow('Failed to add')
	})
})

describe('keepingError', () => {
	it('answers what the change answers', async () => {
		const store = { error: null }

		expect(await keepingError(store, async () => 'done')).toBe('done')
		expect(store.error).toBeNull()
	})

	it('keeps the message of a failure in the store and passes the failure on', async () => {
		const store = { error: null }
		const failure = new Error('Name taken')

		await expect(
			keepingError(store, async () => {
				throw failure
			}),
		).rejects.toBe(failure)
		expect(store.error).toBe('Name taken')
	})
})

describe('replaceTag', () => {
	it('puts the renamed tag where the old one stood', () => {
		const store = {
			tags: [
				{ id: 'a', name: 'Web' },
				{ id: 'b', name: 'Mail' },
			],
		}

		replaceTag(store, { id: 'b', tag: { id: 'b', name: 'E-mail' } })

		expect(store.tags).toEqual([
			{ id: 'a', name: 'Web' },
			{ id: 'b', name: 'E-mail' },
		])
	})

	it('leaves the list alone when it does not have the tag', () => {
		const store = { tags: [{ id: 'a', name: 'Web' }] }

		replaceTag(store, { id: 'zzz', tag: { id: 'zzz', name: 'X' } })

		expect(store.tags).toEqual([{ id: 'a', name: 'Web' }])
	})
})

describe('addSettingsTag, removeSettingsTag and renameSettingsTag', () => {
	it('adds the tag the server answered, naming what the list holds when it fails', async () => {
		fetch.mockResolvedValueOnce({
			ok: true,
			json: async () => ({ success: true, tag: { id: 'n', name: 'Web' } }),
		})
		const store = { error: null, tags: [{ id: 'a' }] }

		const added = await addSettingsTag(store, '/list', {
			name: 'Web',
			noun: 'source',
		})

		expect(added).toEqual({ id: 'n', name: 'Web' })
		expect(store.tags).toEqual([{ id: 'a' }, { id: 'n', name: 'Web' }])
		expect(JSON.parse(fetch.mock.calls[0][1].body)).toEqual({ name: 'Web' })

		fetch.mockResolvedValueOnce({ ok: false, status: 500 })
		await expect(
			addSettingsTag(store, '/list', { name: 'X', noun: 'source' }),
		).rejects.toThrow('Failed to add source (500)')
		expect(store.error).toBe('Failed to add source (500)')
		expect(store.tags).toHaveLength(2)
	})

	it('removes the tag from the list and the store, and keeps a failure in error', async () => {
		fetch.mockResolvedValueOnce({
			ok: true,
			json: async () => ({ success: true }),
		})
		const store = { error: null, tags: [{ id: 'a' }, { id: 'b' }] }

		await removeSettingsTag(store, '/list', { id: 'a', noun: 'channel' })

		expect(fetch.mock.calls[0][0]).toBe('/list/a')
		expect(fetch.mock.calls[0][1].method).toBe('DELETE')
		expect(store.tags).toEqual([{ id: 'b' }])

		fetch.mockResolvedValueOnce({ ok: false, status: 404 })
		await expect(
			removeSettingsTag(store, '/list', { id: 'b', noun: 'channel' }),
		).rejects.toThrow('Failed to remove channel (404)')
		expect(store.tags).toEqual([{ id: 'b' }])
	})

	it('renames the tag in place and keeps a failure in error', async () => {
		fetch.mockResolvedValueOnce({
			ok: true,
			json: async () => ({ success: true, tag: { id: 'a', name: 'New' } }),
		})
		const store = { error: null, tags: [{ id: 'a', name: 'Old' }] }

		const renamed = await renameSettingsTag(store, '/list', {
			id: 'a',
			name: 'New',
			noun: 'source',
		})

		expect(renamed).toEqual({ id: 'a', name: 'New' })
		expect(store.tags).toEqual([{ id: 'a', name: 'New' }])
		expect(fetch.mock.calls[0][1].method).toBe('PUT')

		fetch.mockResolvedValueOnce({
			ok: true,
			json: async () => ({ success: false, message: 'Taken' }),
		})
		await expect(
			renameSettingsTag(store, '/list', {
				id: 'a',
				name: 'Dup',
				noun: 'source',
			}),
		).rejects.toThrow('Taken')
		expect(store.error).toBe('Taken')
	})
})
