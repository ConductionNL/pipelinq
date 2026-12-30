// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The OpenRegister requests the dashboard's create widgets make on their own:
 * the objects URL of a registered type, a list read that answers null when the
 * server refuses, an object post that throws the widget's own failure text, and
 * the value a picked option stands for.
 */

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/router', () => ({ generateUrl: (path) => '/index.php' + path }))

const { createWidgetObject, optionValue, readWidgetObjects, widgetObjectsUrl } =
	await import('../../src/views/widgets/widgetObjects.js')

const type = { register: 'pipelinq', schema: 'lead' }

beforeEach(() => {
	globalThis.OC = { requestToken: 'tok-1' }
	globalThis.fetch = vi.fn()
})

afterEach(() => {
	delete globalThis.OC
})

describe('widgetObjectsUrl', () => {
	it('addresses the register and schema, with the query appended as given', () => {
		expect(widgetObjectsUrl(type, '')).toBe(
			'/index.php/apps/openregister/api/objects/pipelinq/lead',
		)
		expect(widgetObjectsUrl(type, '?_limit=5')).toBe(
			'/index.php/apps/openregister/api/objects/pipelinq/lead?_limit=5',
		)
	})
})

describe('readWidgetObjects', () => {
	it('reads with the request token, and answers the results of an envelope or a bare list', async () => {
		fetch.mockResolvedValueOnce({
			ok: true,
			json: async () => ({ results: [{ id: 1 }] }),
		})
		expect(await readWidgetObjects('/objects')).toEqual([{ id: 1 }])
		expect(fetch).toHaveBeenCalledWith('/objects', {
			headers: {
				'Content-Type': 'application/json',
				requesttoken: 'tok-1',
				'OCS-APIREQUEST': 'true',
			},
		})

		fetch.mockResolvedValueOnce({ ok: true, json: async () => [{ id: 2 }] })
		expect(await readWidgetObjects('/objects')).toEqual([{ id: 2 }])
	})

	it('answers null when the server refuses', async () => {
		fetch.mockResolvedValue({ ok: false, json: async () => ({}) })

		expect(await readWidgetObjects('/objects')).toBeNull()
	})
})

describe('createWidgetObject', () => {
	it("posts the body as JSON to the type's objects and answers the id, else the uuid", async () => {
		fetch.mockResolvedValueOnce({
			ok: true,
			json: async () => ({ id: 'new-1' }),
		})
		expect(
			await createWidgetObject(type, {
				body: { title: 'Deal' },
				failure: 'No',
			}),
		).toBe('new-1')

		const [url, init] = fetch.mock.calls[0]
		expect(url).toBe('/index.php/apps/openregister/api/objects/pipelinq/lead')
		expect(init.method).toBe('POST')
		expect(init.body).toBe('{"title":"Deal"}')
		expect(init.headers.requesttoken).toBe('tok-1')

		fetch.mockResolvedValueOnce({
			ok: true,
			json: async () => ({ uuid: 'u-2' }),
		})
		expect(await createWidgetObject(type, { body: {}, failure: 'No' })).toBe(
			'u-2',
		)
	})

	it("throws the widget's own failure text when the post is refused", async () => {
		fetch.mockResolvedValue({ ok: false, json: async () => ({}) })

		await expect(
			createWidgetObject(type, {
				body: {},
				failure: 'Could not create the lead.',
			}),
		).rejects.toThrow('Could not create the lead.')
	})
})

describe('optionValue', () => {
	it('answers the id of a picked option and a plain value as it is', () => {
		expect(optionValue({ id: 'c-1', label: 'Acme' })).toBe('c-1')
		expect(optionValue('c-2')).toBe('c-2')
	})
})
