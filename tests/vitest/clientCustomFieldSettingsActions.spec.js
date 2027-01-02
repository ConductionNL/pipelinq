// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Eigen klantvelden section's actions: the details of each field type,
 * deleting a field, and what a failed load, count or delete says.
 *
 * @spec openspec/specs/client-management/spec.md#requirement-deleting-a-custom-client-field-names-its-cost-req-ccf-002
 */

import { beforeAll, beforeEach, describe, expect, it, vi } from 'vitest'

const http = vi.hoisted(() => ({
	get: vi.fn(),
	post: vi.fn(),
	put: vi.fn(),
	delete: vi.fn(),
}))
vi.mock('@nextcloud/axios', () => ({ default: http }))
vi.mock('@nextcloud/router', () => ({
	generateUrl: (path, vars = {}) =>
		path.replace(/\{(\w+)\}/g, (whole, key) => vars[key] ?? whole),
}))
vi.mock('@conduction/nextcloud-vue', () => ({ CnSettingsSection: {} }))
vi.mock('@nextcloud/vue', () => ({
	NcButton: {},
	NcNoteCard: {},
	NcSelect: {},
	NcTextField: {},
}))
vi.mock('../../src/components/admin/AdminDeleteConfirm.vue', () => ({ default: {} }))
vi.mock('../../src/components/admin/RowEditDeleteButtons.vue', () => ({
	default: {},
}))

let component

beforeAll(async () => {
	const fill = (text, vars = {}) =>
		String(text).replace(/\{(\w+)\}/g, (m, k) =>
			k in vars ? String(vars[k]) : m,
		)
	globalThis.t = (app, text, vars) => fill(text, vars)
	globalThis.n = (app, one, many, count, vars) =>
		fill(count === 1 ? one : many, vars).replace('%n', String(count))
	component = (
		await import('../../src/views/settings/ClientCustomFieldSettings.vue')
	).default
}, 60000)

beforeEach(() => {
	Object.values(http).forEach((mock) => mock.mockReset())
})

/**
 * The section as a plain context: data, computed values as getters, methods bound.
 *
 * @param {object} state Data to override.
 * @return {object} The context.
 */
function section(state = {}) {
	const ctx = { ...component.data(), ...state }
	ctx.$nextTick = (callback) => callback()
	ctx.$refs = {}
	for (const [name, def] of Object.entries(component.computed)) {
		Object.defineProperty(ctx, name, { get: () => def.call(ctx) })
	}
	for (const [name, method] of Object.entries(component.methods)) {
		ctx[name] = method.bind(ctx)
	}
	return ctx
}

describe('detailsOf', () => {
	it('says what each type offers', () => {
		const ctx = section()

		expect(ctx.detailsOf({ type: 'choice', options: ['A', 'B'] })).toBe(
			'A, B; can be filtered and sorted in the client list',
		)
		expect(ctx.detailsOf({ type: 'date' })).toBe('Date picker')
		expect(ctx.detailsOf({ type: 'text', maxLength: 1 })).toBe(
			'At most 1 character; on the form, detail page and CSV export',
		)
		expect(ctx.detailsOf({ type: 'text', maxLength: 40 })).toBe(
			'At most 40 characters; on the form, detail page and CSV export',
		)
		expect(ctx.detailsOf({ type: 'number' })).toBe(
			'On the form, detail page and CSV export',
		)
		expect(ctx.detailsOf({ type: 'choice' })).toBe(
			'; can be filtered and sorted in the client list',
		)
	})

	it('names a type and falls back to its id for an unknown one', () => {
		const ctx = section()
		expect(ctx.typeLabel('number')).toBe('Numeric')
		expect(ctx.typeLabel('colour')).toBe('colour')
	})
})

describe('errors', () => {
	it('shows a known server reason in words, an unknown one as it is, and a general line without one', () => {
		const ctx = section()

		expect(
			ctx.errorOf({
				response: { data: { error: 'This field does not exist.' } },
			}),
		).toBe('This field does not exist.')
		expect(ctx.errorOf({ response: { data: { error: 'Something new' } } })).toBe(
			'Something new',
		)
		expect(ctx.errorOf(new Error('offline'))).toBe(
			'The custom client fields could not be saved.',
		)
	})

	it('keeps an empty list and shows the reason when the fields cannot be read', async () => {
		http.get.mockRejectedValue({
			response: { data: { error: 'OpenRegister is not available.' } },
		})
		const ctx = section()

		await ctx.load()

		expect(ctx.fields).toEqual([])
		expect(ctx.error).toBe('OpenRegister is not available.')
		expect(ctx.loading).toBe(false)
	})
})

describe('removing', () => {
	it('asks for the count first and says how many clients lose a value', async () => {
		http.get.mockResolvedValue({ data: { count: 3 } })
		const ctx = section()
		const field = { key: 'size', label: 'Size' }

		const asking = ctx.askRemove(field)
		expect(ctx.removeQuestion).toBe(
			'Counting the clients with a value in "Size"…',
		)
		await asking

		expect(ctx.removing).toEqual({ field, count: 3 })
		expect(ctx.removeQuestion).toBe(
			'Delete field "Size"? 3 clients have a value here; it will be lost.',
		)
	})

	it('drops the question and shows the reason when the count cannot be read', async () => {
		http.get.mockRejectedValue({
			response: {
				data: {
					error: 'The client schema cannot be found in OpenRegister.',
				},
			},
		})
		const ctx = section()

		await ctx.askRemove({ key: 'size', label: 'Size' })

		expect(ctx.removing).toBeNull()
		expect(ctx.error).toBe('The client schema cannot be found in OpenRegister.')
	})

	it('deletes the field, says so and clears the form of the field being edited', async () => {
		http.delete.mockResolvedValue({})
		http.get.mockResolvedValue({ data: { fields: [] } })
		const field = { key: 'size', label: 'Size' }
		const ctx = section({ removing: { field, count: 1 }, editing: 'size' })

		await ctx.remove()

		expect(http.delete).toHaveBeenCalledTimes(1)
		expect(http.delete.mock.calls[0][0]).toContain('size')
		expect(ctx.message).toBe(
			'Field "Size" deleted. Its values are being cleared.',
		)
		expect(ctx.removing).toBeNull()
		expect(ctx.editing).toBeNull()
		expect(ctx.saving).toBe(false)
	})

	it('keeps the question and shows the reason when the delete fails', async () => {
		http.delete.mockRejectedValue({
			response: { data: { error: 'The client schema could not be updated.' } },
		})
		const field = { key: 'size', label: 'Size' }
		const ctx = section({ removing: { field, count: 1 } })

		await ctx.remove()

		expect(ctx.error).toBe('The client schema could not be updated.')
		expect(ctx.removing).toEqual({ field, count: 1 })
		expect(ctx.saving).toBe(false)
	})
})
