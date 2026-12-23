// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A client attaches files to a request they file in the portal: the files
 * they pick go up one by one once the request exists, as a multipart upload
 * with the portal's token and no JSON content type, and a file the server
 * refuses is named while the request stays filed.
 *
 * @spec openspec/specs/customer-portal/spec.md#requirement-a-client-files-a-request-in-the-portal-and-follows-it
 */

import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/router', () => ({ generateUrl: (p) => '/index.php' + p }))

function t(app, text, vars) {
	return text.replace(/\{(\w+)\}/g, (m, k) => (vars && k in vars ? vars[k] : m))
}
globalThis.t = t

describe('the portal upload call', () => {
	afterEach(() => {
		vi.unstubAllGlobals()
	})

	it('posts the file as multipart form data with the token and lets the browser set the type', async () => {
		const { portalApi, setToken } = await import('../../src/portal/portalApi.js')
		setToken('tok-1', '2026-12-01T00:00:00Z')
		const fetchMock = vi.fn(async () => ({
			ok: true,
			status: 201,
			json: async () => ({ id: '501', attachmentCount: 1 }),
		}))
		vi.stubGlobal('fetch', fetchMock)

		const file = new File(['%PDF-1.4'], 'meterstand.pdf', {
			type: 'application/pdf',
		})
		expect(await portalApi.attachToRequest('req 1', file)).toEqual({
			id: '501',
			attachmentCount: 1,
		})

		const [url, init] = fetchMock.mock.calls[0]
		expect(url).toBe(
			'/index.php/apps/pipelinq/portal/api/requests/req%201/attachments',
		)
		expect(init.method).toBe('POST')
		expect(init.headers).toEqual({
			Accept: 'application/json',
			Authorization: 'Bearer tok-1',
		})
		expect(init.body).toBeInstanceOf(FormData)
		expect(init.body.get('file').name).toBe('meterstand.pdf')
	})
})

describe('the new request form with attachments', () => {
	let api
	let PortalRequests

	beforeEach(async () => {
		vi.resetModules()
		api = {
			requests: vi.fn().mockResolvedValue({ items: [] }),
			request: vi.fn(),
			replyRequest: vi.fn(),
			submitRequest: vi.fn().mockResolvedValue({
				requestId: 'req-9',
				estimatedResponseTime: '24 uur',
			}),
			requestCategories: vi.fn().mockResolvedValue({ categories: [] }),
			attachToRequest: vi.fn(),
		}
		vi.doMock('../../src/portal/portalApi.js', () => ({ portalApi: api }))
		PortalRequests = (await import('../../src/portal/views/PortalRequests.vue'))
			.default
	})

	/**
	 * Mount the page, fill the form and pick these files.
	 *
	 * @param {Array<File>} files The files to pick.
	 * @return {Promise<object>} The wrapper, after submitting.
	 */
	async function submitWith(files) {
		const wrapper = mount(PortalRequests, { global: { mocks: { t } } })
		await flushPromises()
		await wrapper.find('#portal-subject').setValue('Lekkage')
		await wrapper.find('#portal-body').setValue('Water in de kelder')
		const input = wrapper.find('[data-testid="portal-request-attachments"]')
		Object.defineProperty(input.element, 'files', {
			value: files,
			configurable: true,
		})
		await input.trigger('change')
		await wrapper.findAll('form').at(-1).trigger('submit')
		await flushPromises()
		return wrapper
	}

	it('files the request first, then uploads every picked file onto it', async () => {
		api.attachToRequest.mockResolvedValue({ id: '1' })
		const pdf = new File(['%PDF'], 'meterstand.pdf')
		const photo = new File(['png'], 'kelder.png')

		const wrapper = await submitWith([pdf, photo])

		expect(api.submitRequest).toHaveBeenCalledWith({
			subject: 'Lekkage',
			body: 'Water in de kelder',
			categoryId: '',
			attachments: [],
		})
		expect(api.attachToRequest.mock.calls).toEqual([
			['req-9', pdf],
			['req-9', photo],
		])
		expect(api.submitRequest.mock.invocationCallOrder[0]).toBeLessThan(
			api.attachToRequest.mock.invocationCallOrder[0],
		)
		expect(wrapper.find('.portal-success').text()).toContain('req-9')
		expect(wrapper.vm.files).toEqual([])
	})

	it('names a refused file and keeps the request filed', async () => {
		api.attachToRequest
			.mockResolvedValueOnce({ id: '1' })
			.mockRejectedValueOnce(
				Object.assign(
					new Error('Dit soort bestand kan niet worden toegevoegd.'),
					{ status: 415 },
				),
			)

		const wrapper = await submitWith([
			new File(['%PDF'], 'a.pdf'),
			new File(['MZ'], 'setup.exe'),
		])

		expect(wrapper.find('.portal-success').text()).toContain('req-9')
		expect(wrapper.vm.error).toBe(
			'Your request was filed, but these files were not added: setup.exe: Dit soort bestand kan niet worden toegevoegd.',
		)
	})

	it('uploads nothing when no file was picked', async () => {
		await submitWith([])
		expect(api.submitRequest).toHaveBeenCalledTimes(1)
		expect(api.attachToRequest).not.toHaveBeenCalled()
	})
})
