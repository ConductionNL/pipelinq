// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The requests the web form screens send, tested on their own with a stand-in
 * HTTP client: the binding options read, the binding save and its toast, the
 * new form post and the link it answers, and the read of one form that stays
 * quiet when it fails.
 *
 * @spec openspec/specs/public-intake-forms/spec.md
 */

import { beforeEach, describe, expect, it, vi } from 'vitest'

const toasts = vi.hoisted(() => ({ showSuccess: vi.fn() }))

vi.mock('@nextcloud/dialogs', () => toasts)
vi.mock('@nextcloud/l10n', () => ({
	translate: (app, text) => text,
}))

const { loadBindingOptions, saveBinding } =
	await import('../../src/utils/webFormBinding.js')
const { createWebForm } = await import('../../src/utils/webFormLink.js')
const { readWebForm } = await import('../../src/utils/webFormPublish.js')

const url = (path) => `/index.php${path}`

beforeEach(() => {
	toasts.showSuccess.mockReset()
})

describe('loadBindingOptions', () => {
	it('asks for the questions and properties of the form and its destination schema', async () => {
		const http = { get: vi.fn().mockResolvedValue({ data: {} }) }

		await loadBindingOptions(
			{ formsFormId: '12', destination: { schema: 'ticket' } },
			http,
			url,
		)

		expect(http.get).toHaveBeenCalledWith(
			'/index.php/apps/pipelinq/api/web-forms/binding-options',
			{
				params: { formsFormId: 12, schema: 'ticket' },
			},
		)
	})

	it('sends 0 and an empty schema for a form that has neither', async () => {
		const http = { get: vi.fn().mockResolvedValue({ data: {} }) }

		await loadBindingOptions(null, http, url)

		expect(http.get.mock.calls[0][1].params).toEqual({
			formsFormId: 0,
			schema: '',
		})
	})

	it('answers the lists as they came and the safe defaults for a thin answer', async () => {
		const full = {
			get: vi
				.fn()
				.mockResolvedValue({
					data: {
						formsAvailable: true,
						questions: [{ id: 1 }],
						properties: [{ name: 'a' }],
					},
				}),
		}
		const thin = {
			get: vi
				.fn()
				.mockResolvedValue({
					data: { formsAvailable: 'yes', questions: 'x', properties: {} },
				}),
		}

		expect(await loadBindingOptions({}, full, url)).toEqual({
			formsAvailable: true,
			questions: [{ id: 1 }],
			properties: [{ name: 'a' }],
		})
		expect(await loadBindingOptions({}, thin, url)).toEqual({
			formsAvailable: false,
			questions: [],
			properties: null,
		})
	})
})

describe('saveBinding', () => {
	it('patches the mapping onto the encoded form, says it is saved and answers the form', async () => {
		const mapping = { fields: [{ field: '1', property: 'name' }] }
		const http = { patch: vi.fn().mockResolvedValue({ data: { id: 'a/b' } }) }

		const data = await saveBinding('a/b', mapping, http, url)

		expect(http.patch).toHaveBeenCalledWith(
			'/index.php/apps/openregister/api/objects/pipelinq/webForm/a%2Fb',
			{ mapping },
		)
		expect(toasts.showSuccess).toHaveBeenCalledWith('The binding is saved.')
		expect(data).toEqual({ id: 'a/b' })
	})

	it('says nothing when the save fails', async () => {
		const http = { patch: vi.fn().mockRejectedValue(new Error('refused')) }

		await expect(saveBinding('7', {}, http, url)).rejects.toThrow('refused')
		expect(toasts.showSuccess).not.toHaveBeenCalled()
	})
})

describe('createWebForm', () => {
	it('posts the body and answers the link of the new form by its id', async () => {
		const body = { title: 'Report' }
		const http = { post: vi.fn().mockResolvedValue({ data: { id: 'f 1' } }) }

		const link = await createWebForm(body, http, url)

		expect(http.post).toHaveBeenCalledWith(
			'/index.php/apps/openregister/api/objects/pipelinq/webForm',
			body,
		)
		expect(link).toBe('/index.php/apps/pipelinq/intake-forms/f%201')
	})

	it('falls back to the @self id', async () => {
		const http = {
			post: vi.fn().mockResolvedValue({ data: { '@self': { id: 'u-9' } } }),
		}

		expect(await createWebForm({}, http, url)).toBe(
			'/index.php/apps/pipelinq/intake-forms/u-9',
		)
	})
})

describe('readWebForm', () => {
	it('reads the encoded form and answers it', async () => {
		const http = {
			get: vi.fn().mockResolvedValue({ data: { id: 'x', title: 'T' } }),
		}

		expect(await readWebForm('x/y', http, url)).toEqual({ id: 'x', title: 'T' })
		expect(http.get).toHaveBeenCalledWith(
			'/index.php/apps/openregister/api/objects/pipelinq/webForm/x%2Fy',
		)
	})

	it('answers null for an empty answer and for a failed read', async () => {
		const empty = { get: vi.fn().mockResolvedValue({ data: '' }) }
		const failing = { get: vi.fn().mockRejectedValue(new Error('404')) }

		expect(await readWebForm('1', empty, url)).toBeNull()
		expect(await readWebForm('1', failing, url)).toBeNull()
	})
})
