// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Relatietypen section's edges: starting and cancelling an edit, a type
 * that connects nothing, a declined removal, and a save that fails.
 *
 * @spec openspec/specs/contact-relationship-mapping/spec.md#requirement-relationship-types-v1
 */

import { beforeAll, beforeEach, describe, expect, it, vi } from 'vitest'

const settings = vi.hoisted(() => ({
	store: { error: null, saveSettings: vi.fn() },
}))
vi.mock('../../src/store/modules/settings.js', () => ({
	useSettingsStore: () => settings.store,
}))
vi.mock('@conduction/nextcloud-vue', () => ({ CnSettingsSection: {} }))
vi.mock('@nextcloud/vue', () => ({
	NcButton: {},
	NcNoteCard: {},
	NcSelect: {},
	NcTextField: {},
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
		await import('../../src/views/settings/RelationshipTypeSettings.vue')
	).default
}, 60000)

beforeEach(() => {
	settings.store.error = null
	settings.store.saveSettings.mockReset()
})

/**
 * The section as a plain context: data, computed values as getters, methods bound.
 *
 * @param {object} config The app configuration it reads.
 * @param {Function|null} usageCheck The usage counter.
 * @return {object} The context.
 */
function section(config = {}, usageCheck = null) {
	const ctx = {}
	Object.assign(ctx, component.data.call({ config }))
	ctx.$emit = vi.fn()
	ctx.$nextTick = (callback) => callback()
	ctx.$refs = {}
	ctx.usageCheck = usageCheck
	for (const [name, def] of Object.entries(component.computed)) {
		Object.defineProperty(ctx, name, { get: () => def.call(ctx) })
	}
	for (const mixin of component.mixins ?? []) {
		for (const [name, method] of Object.entries(mixin.methods ?? {})) {
			ctx[name] = method.bind(ctx)
		}
	}
	for (const [name, method] of Object.entries(component.methods)) {
		ctx[name] = method.bind(ctx)
	}
	return ctx
}

describe('editing', () => {
	it("starts an edit with the pair's labels and cancels it", () => {
		const ctx = section()
		const pair = ctx.pairs[0]
		ctx.error = 'old'

		ctx.startEdit(pair)

		expect(ctx.editing).toBe(pair.type.value)
		expect(ctx.editForm).toEqual({
			label: pair.type.label,
			inverseLabel: pair.inverse.label,
		})
		expect(ctx.error).toBe('')

		ctx.cancelEdit()
		expect(ctx.editing).toBeNull()
	})

	it('names what a type connects, and a dash when it connects nothing known', () => {
		const ctx = section()
		const first = ctx.pairs[0].type

		expect(ctx.betweenLabel(first)).toBe(
			ctx.betweenOptions.find((o) => o.label === ctx.betweenLabel(first))
				.label,
		)
		expect(ctx.betweenLabel(first)).not.toBe('—')
		expect(
			ctx.betweenLabel({
				value: 'x',
				sourceType: 'other',
				targetType: 'other',
			}),
		).toBe('—')
	})
})

describe('add', () => {
	it('does nothing for an empty form and says so for a type that connects nothing', async () => {
		const ctx = section()

		await ctx.add()
		expect(settings.store.saveSettings).not.toHaveBeenCalled()
		expect(ctx.error).toBe('')

		ctx.addForm = { label: 'Mentor', inverseLabel: 'Mentee', between: '' }
		await ctx.add()
		expect(ctx.error).toBe('Choose what the type connects.')
		expect(settings.store.saveSettings).not.toHaveBeenCalled()
	})
})

describe('remove', () => {
	it('keeps the pair when the confirmation is declined', async () => {
		const ctx = section({}, vi.fn().mockResolvedValue(0))
		vi.stubGlobal(
			'confirm',
			vi.fn(() => false),
		)

		await ctx.confirmRemove(ctx.pairs[0])

		expect(settings.store.saveSettings).not.toHaveBeenCalled()
		vi.unstubAllGlobals()
	})

	it('adds up the usage of both sides of a pair, in the singular and the plural', async () => {
		const first = section().pairs.find(
			(pair) => pair.type.value !== pair.inverse.value,
		)
		const usage = vi.fn(async (value) => (value === first.type.value ? 1 : 0))
		const ctx = section({}, usage)

		await ctx.confirmRemove(first)
		expect(ctx.error).toContain('cannot be removed: 1 relationship uses it.')

		const two = section({}, vi.fn().mockResolvedValue(1))
		const distinct = two.pairs.find(
			(pair) => pair.type.value !== pair.inverse.value,
		)
		await two.confirmRemove(distinct)
		expect(two.error).toContain('cannot be removed: 2 relationships use it.')
	})
})

describe('store', () => {
	it('says so and keeps the list when the save fails or returns nothing', async () => {
		const ctx = section()
		const before = ctx.types
		settings.store.saveSettings.mockResolvedValue(null)

		expect(await ctx.store([])).toBe(false)
		expect(ctx.error).toBe('The relationship types could not be saved.')
		expect(ctx.types).toBe(before)
		expect(ctx.saving).toBe(false)
		expect(ctx.$emit).not.toHaveBeenCalled()

		settings.store.saveSettings.mockRejectedValue(new Error('offline'))
		expect(await ctx.store([])).toBe(false)
		expect(ctx.error).toBe('The relationship types could not be saved.')
	})
})
