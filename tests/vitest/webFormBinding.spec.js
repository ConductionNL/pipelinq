// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The binding of a Nextcloud Forms form, board PqIntakeForm "Koppeling:
 * Melding openbare ruimte (Nextcloud Forms), per vraag het veld van het
 * verzoek": one row per question as Forms holds it now with the field it
 * fills, an unknown question that can be removed, and Save binding writing
 * the mapping while the fixed values stay. HTTP and toasts are mocked.
 *
 * @spec openspec/specs/public-intake-forms/spec.md#requirement-an-admin-links-each-question-of-a-nextcloud-forms-form-to-a-field-of-the-destination
 */

import { flushPromises, mount } from '@vue/test-utils'
import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { beforeEach, describe, expect, it, vi } from 'vitest'

const http = vi.hoisted(() => ({ get: vi.fn(), patch: vi.fn() }))
const toasts = vi.hoisted(() => ({ showSuccess: vi.fn() }))

vi.mock('@nextcloud/axios', () => ({ default: http }))
vi.mock('@nextcloud/router', () => ({ generateUrl: (path) => path }))
vi.mock('@nextcloud/dialogs', () => toasts)
vi.mock('@nextcloud/l10n', async (orig) => ({
	...(await orig()),
	translate: (app, text, vars = {}) =>
		text.replace(/\{(\w+)\}/g, (match, name) =>
			name in vars ? vars[name] : match,
		),
}))

/**
 * A stand-in component that renders its slots.
 *
 * @param {string} name Component name.
 * @return {Promise<object>} The component.
 */
async function standIn(name) {
	const { defineComponent, h } = await import('vue')
	return defineComponent({
		name,
		inheritAttrs: false,
		props: {
			primaryDisabled: { type: Boolean, default: false },
			primaryLabel: { type: String, default: '' },
			error: { type: String, default: '' },
			modelValue: { type: Object, default: null },
			options: { type: Array, default: () => [] },
		},
		emits: ['closing', 'close', 'primary', 'update:modelValue'],
		render() {
			return h(
				'div',
				{ class: name },
				Object.values(this.$slots).map((slot) => slot()),
			)
		},
	})
}

vi.mock('@nextcloud/vue', async () => ({
	NcLoadingIcon: await standIn('NcLoadingIcon'),
	NcSelect: await standIn('NcSelect'),
}))
vi.mock('@conduction/nextcloud-vue', async () => ({
	CnDialog: await standIn('CnDialog'),
}))

const { bindingMapping, bindingRows, propertyOptions, questionLine } =
	await import('../../src/utils/webFormBinding.js')
const WebFormBindingModal = (
	await import('../../src/modals/WebFormBindingModal.vue')
).default

const root = resolve(__dirname, '../..')
const read = (...parts) => JSON.parse(readFileSync(resolve(root, ...parts), 'utf8'))
function t(app, text, vars = {}) {
	return text.replace(/\{(\w+)\}/g, (match, name) =>
		name in vars ? vars[name] : match,
	)
}

/** The board's form: four questions on Forms, and a fifth linked one (Kenteken) that is gone. */
const QUESTIONS = [
	{ id: '11', text: 'Waar is het?', type: 'text', required: true },
	{ id: '12', text: 'Wat is er aan de hand?', type: 'textarea', required: true },
	{ id: '13', text: 'Uw e-mailadres', type: 'email', required: false },
	{ id: '14', text: 'Foto', type: 'file', required: false },
]
const MAPPING = {
	fields: [
		{ field: '11', property: 'title' },
		{ field: '12', property: 'description' },
		{ field: '13', property: 'reporterEmail', type: 'email' },
		{ field: '99', property: 'licencePlate', label: 'Kenteken' },
	],
	fixed: {
		ticketType: 'melding',
		category: 'Openbare ruimte',
		channel: 'website',
	},
}
const FORM = {
	id: 'f-melding',
	title: 'Melding openbare ruimte',
	formsFormId: 5,
	destination: { register: 'pipelinq', schema: 'ticket' },
	mapping: MAPPING,
}
const PROPERTIES = [
	{ name: 'title', title: 'Subject', required: true },
	{ name: 'description', title: 'Description', required: false },
	{ name: 'reporterEmail', title: 'Reporter email', required: false },
	{ name: 'attachment', title: 'Attachment', required: false },
]

/**
 * Mount the dialog and let its reads settle.
 *
 * @return {Promise<object>} The wrapper.
 */
async function open() {
	const wrapper = mount(WebFormBindingModal, {
		props: { formId: 'f-melding' },
		global: { mocks: { t } },
	})
	await flushPromises()
	return wrapper
}

beforeEach(() => {
	vi.clearAllMocks()
	http.get.mockImplementation(async (url) =>
		url.includes('binding-options')
			? {
					data: {
						formsAvailable: true,
						questions: QUESTIONS,
						properties: PROPERTIES,
					},
				}
			: { data: FORM },
	)
})

describe('the rows', () => {
	it("names each question's type as the board does", () => {
		expect(questionLine(QUESTIONS[0])).toBe('text, required')
		expect(questionLine(QUESTIONS[1])).toBe('long text, required')
		expect(questionLine(QUESTIONS[2])).toBe('email')
		expect(questionLine(QUESTIONS[3])).toBe('file')
		expect(questionLine({ type: 'grid' })).toBe('grid')
	})

	it('has one row per question with the field it fills, then the linked question that is gone', () => {
		const rows = bindingRows(QUESTIONS, MAPPING)
		expect(
			rows.map((row) => [row.questionId, row.property, row.unknown]),
		).toEqual([
			['11', 'title', false],
			['12', 'description', false],
			['13', 'reporterEmail', false],
			['14', '', false],
			['99', 'licencePlate', true],
		])
		expect(rows.at(-1).text).toBe('Kenteken')
	})

	it("saves the links as fields, keeps each field's other settings and the fixed values, and drops unlinked rows", () => {
		const rows = bindingRows(QUESTIONS, MAPPING).filter((row) => !row.unknown)
		rows[3].property = 'attachment'
		rows[1].property = ''
		expect(bindingMapping(rows, MAPPING)).toEqual({
			fields: [
				{ field: '11', property: 'title' },
				{ field: '13', property: 'reporterEmail', type: 'email' },
				{ field: '14', property: 'attachment' },
			],
			fixed: MAPPING.fixed,
		})
	})

	it("offers the destination's fields, Not linked first and the required ones marked", () => {
		expect(propertyOptions(PROPERTIES).slice(0, 3)).toEqual([
			{ id: '', label: 'Not linked' },
			{ id: 'title', label: 'Subject (required)' },
			{ id: 'description', label: 'Description' },
		])
		expect(propertyOptions(null)).toEqual([{ id: '', label: 'Not linked' }])
	})
})

describe('the dialog', () => {
	it("reads the questions of the bound form and the destination's fields", async () => {
		const wrapper = await open()
		expect(http.get).toHaveBeenCalledWith(
			'/apps/pipelinq/api/web-forms/binding-options',
			{ params: { formsFormId: 5, schema: 'ticket' } },
		)
		expect(wrapper.text()).toContain('Wat is er aan de hand?')
		expect(wrapper.text()).toContain('long text, required')
		expect(wrapper.text()).toContain('Unknown question: no longer on the form')
		expect(wrapper.findAll('tr.web-form-binding__row--unknown')).toHaveLength(1)
		expect(wrapper.findAllComponents({ name: 'NcSelect' })).toHaveLength(5)
	})

	it('removes the unknown line and saves the binding with the picked field', async () => {
		http.patch.mockResolvedValue({ data: FORM })
		const reload = vi.fn()
		Object.defineProperty(window, 'location', {
			configurable: true,
			value: { reload },
		})
		const wrapper = await open()

		wrapper
			.findAllComponents({ name: 'NcSelect' })[3]
			.vm.$emit('update:modelValue', { id: 'attachment', label: 'Attachment' })
		await wrapper.find('button.web-form-binding__remove').trigger('click')
		expect(wrapper.text()).not.toContain('Unknown question')
		wrapper.findComponent({ name: 'CnDialog' }).vm.$emit('primary')
		await flushPromises()

		const saved = http.patch.mock.calls[0][1].mapping
		expect(http.patch.mock.calls[0][0]).toBe(
			'/apps/openregister/api/objects/pipelinq/webForm/f-melding',
		)
		expect(saved.fields.map((field) => field.field)).toEqual([
			'11',
			'12',
			'13',
			'14',
		])
		expect(saved.fixed).toEqual(MAPPING.fixed)
		expect(toasts.showSuccess).toHaveBeenCalled()
		expect(wrapper.emitted('close')).toHaveLength(1)
	})

	it("shows the server's refusal and stays open", async () => {
		http.patch.mockRejectedValue({
			response: {
				data: {
					message: 'Question "99" is not on the Nextcloud Forms form.',
				},
			},
		})
		const wrapper = await open()
		wrapper.findComponent({ name: 'CnDialog' }).vm.$emit('primary')
		await flushPromises()
		expect(wrapper.findComponent({ name: 'CnDialog' }).props('error')).toBe(
			'Question "99" is not on the Nextcloud Forms form.',
		)
		expect(wrapper.emitted('close')).toBeUndefined()
	})

	it('says so when Nextcloud Forms is not installed, and offers no save', async () => {
		http.get.mockImplementation(async (url) =>
			url.includes('binding-options')
				? {
						data: {
							formsAvailable: false,
							questions: [],
							properties: PROPERTIES,
						},
					}
				: { data: FORM },
		)
		const wrapper = await open()
		expect(wrapper.text()).toContain('Nextcloud Forms is not installed')
		expect(
			wrapper.findComponent({ name: 'CnDialog' }).props('primaryDisabled'),
		).toBe(true)
	})
})

describe('the page and the registry', () => {
	it("offers Link questions on a Nextcloud Forms form's page", () => {
		const detail = read('src', 'manifest.d', '26-intake-forms.json').pages.find(
			(page) => page.id === 'IntakeFormDetail',
		)
		expect(detail.config.headerActions[0]).toMatchObject({
			type: 'open-modal',
			target: 'WebFormBindingModal',
			props: { formId: '@objectId' },
			visibleWhen: { field: 'formsFormId', op: 'notEmpty' },
		})
		const registry = readFileSync(resolve(root, 'src', 'registry.js'), 'utf8')
		expect(registry).toMatch(
			/WebFormBindingModal: \{\s*kind: 'modal',\s*component: WebFormBindingModal,/,
		)
	})

	it('has its strings in Dutch', () => {
		const nl = read('l10n', 'source', 'nl.json').translations
		for (const text of [
			'Link questions',
			'Save binding',
			'Binding: {form} (Nextcloud Forms)',
			'Question in the form',
			'Field of the destination',
			'Unknown question: no longer on the form',
			'Remove this line',
			'Not linked',
			'{type}, required',
			'long text',
			'The binding is saved.',
		]) {
			expect(nl[text], text).toBeTruthy()
		}
	})
})
