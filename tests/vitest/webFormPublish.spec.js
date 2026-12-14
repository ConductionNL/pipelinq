// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Publishing a website form from its page, board PqIntakeForm panel
 * "Publiceren": the panel shows the source, destination, fields and key, runs
 * the check and lists its findings, keeps Publish off while there is one, and
 * publishing saves status published (the server checks again). HTTP and the
 * toasts are mocked.
 *
 * @spec openspec/specs/public-intake-forms/spec.md#requirement-an-admin-publishes-a-website-form-from-its-page-after-the-check
 */

import { flushPromises, mount } from '@vue/test-utils'
import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { beforeEach, describe, expect, it, vi } from 'vitest'

const http = vi.hoisted(() => ({ get: vi.fn(), post: vi.fn(), patch: vi.fn() }))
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
 * A stand-in component that renders its slots and emits `click` unless disabled.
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
			disabled: { type: Boolean, default: false },
			primaryDisabled: { type: Boolean, default: false },
			primaryLabel: { type: String, default: '' },
			error: { type: String, default: '' },
			loading: { type: Boolean, default: false },
		},
		emits: ['click', 'closing', 'close', 'primary'],
		render() {
			return h(
				'div',
				{
					class: name,
					onClick: () => !this.disabled && this.$emit('click'),
				},
				Object.values(this.$slots).map((slot) => slot()),
			)
		},
	})
}

vi.mock('@nextcloud/vue', async () => ({
	NcLoadingIcon: await standIn('NcLoadingIcon'),
}))
vi.mock('@conduction/nextcloud-vue', async () => ({
	CnDialog: await standIn('CnDialog'),
}))

const {
	checkForm,
	findingLines,
	publishFacts,
	publishFields,
	publishForm,
	refusalText,
} = await import('../../src/utils/webFormPublish.js')
const WebFormPublishModal = (
	await import('../../src/modals/WebFormPublishModal.vue')
).default

const root = resolve(__dirname, '../..')
const read = (...parts) => JSON.parse(readFileSync(resolve(root, ...parts), 'utf8'))
function t(app, text, vars = {}) {
	return text.replace(/\{(\w+)\}/g, (match, name) =>
		name in vars ? vars[name] : match,
	)
}

/** The board's draft public form. */
const CONTACT = {
	'@self': { id: 'f-contact' },
	id: 'f-contact',
	title: 'Contactformulier website',
	key: 'contact',
	status: 'draft',
	destination: { register: 'pipelinq', schema: 'ticket' },
	mapping: {
		fields: [
			{ field: 'name', label: 'Naam', property: 'reporterName' },
			{ field: 'email', label: 'E-mail', property: 'reporterEmail' },
			{ field: 'subject', label: 'Onderwerp', property: 'title' },
			{
				field: 'question',
				label: 'Uw vraag',
				property: 'description',
				required: true,
			},
		],
		fixed: {
			ticketType: 'request',
			category: 'Dienstverlening',
			channel: 'website',
		},
	},
}

/**
 * Mount the panel and let the read and the check settle.
 *
 * @return {Promise<object>} The wrapper.
 */
async function open() {
	const wrapper = mount(WebFormPublishModal, {
		props: { formId: 'f-contact' },
		global: { mocks: { t } },
	})
	await flushPromises()
	return wrapper
}

/**
 * The dialog, whose built-in primary button is Publish.
 *
 * @param {object} wrapper The wrapper.
 * @return {object} The dialog.
 */
function dialog(wrapper) {
	return wrapper.findComponent({ name: 'CnDialog' })
}

beforeEach(() => {
	vi.clearAllMocks()
	http.get.mockResolvedValue({ data: CONTACT })
})

describe('what the panel shows of the form', () => {
	it('lists the fields with the required ones marked, each once', () => {
		expect(publishFields(CONTACT)).toBe(
			'Naam, E-mail, Onderwerp, Uw vraag (required)',
		)
		expect(
			publishFields({
				writes: [
					{ mapping: { fields: [{ field: 'name' }] } },
					{
						mapping: {
							fields: [{ field: 'name' }, { field: 'company' }],
						},
					},
				],
			}),
		).toBe('name, company')
		expect(publishFields({})).toBe('')
	})

	it("shows source, destination, fields and key in the board's order", () => {
		expect(publishFacts(CONTACT)).toEqual([
			{ label: 'Source', value: 'An external website' },
			{
				label: 'Destination',
				value: 'Request, category Dienstverlening, channel website',
			},
			{
				label: 'Fields',
				value: 'Naam, E-mail, Onderwerp, Uw vraag (required)',
			},
			{ label: 'Key', value: 'contact' },
		])
	})

	it('lists each finding by its message', () => {
		expect(
			findingLines([
				{
					code: 'key-taken',
					property: 'key',
					message: 'This key is already in use.',
				},
				{ code: 'required-unmapped' },
			]).map((line) => line.text),
		).toEqual(['This key is already in use.', 'required-unmapped'])
		expect(findingLines(null)).toEqual([])
	})
})

describe('the calls', () => {
	it('checks the form without its metadata and with its id', async () => {
		http.post.mockResolvedValue({
			data: { publishable: false, findings: [{ code: 'key-taken' }] },
		})
		const answer = await checkForm(CONTACT, http, (path) => path)

		expect(http.post).toHaveBeenCalledWith(
			'/apps/pipelinq/api/web-forms/check',
			{ form: expect.not.objectContaining({ '@self': expect.anything() }) },
		)
		expect(http.post.mock.calls[0][1].form.id).toBe('f-contact')
		expect(answer).toEqual({
			publishable: false,
			findings: [{ code: 'key-taken' }],
		})
	})

	it('publishes by saving status published on the form', async () => {
		http.patch.mockResolvedValue({ data: { ...CONTACT, status: 'published' } })
		await publishForm('f-contact', http, (path) => path)
		expect(http.patch).toHaveBeenCalledWith(
			'/apps/openregister/api/objects/pipelinq/webForm/f-contact',
			{ status: 'published' },
		)
	})

	it('tells why a publish was refused', () => {
		expect(
			refusalText({
				response: {
					data: {
						message:
							'Another published form already uses the key "contact".',
					},
				},
			}),
		).toBe('Another published form already uses the key "contact".')
		expect(refusalText(new Error('network'))).toBe(
			'The form was not published. Check it again and try once more.',
		)
	})
})

describe('the panel', () => {
	it('shows the findings and keeps Publish off: "Deze sleutel is al in gebruik", "Titel is niet gekoppeld"', async () => {
		http.post.mockResolvedValue({
			data: {
				publishable: false,
				findings: [
					{
						property: 'key',
						code: 'key-taken',
						message:
							'Another published form already uses the key "contact".',
					},
					{
						property: 'title',
						code: 'required-unmapped',
						message: 'Title is not linked.',
					},
				],
			},
		})
		const wrapper = await open()

		expect(wrapper.text()).toContain(
			'Request, category Dienstverlening, channel website',
		)
		expect(wrapper.text()).toContain('Title is not linked.')
		expect(dialog(wrapper).props('primaryLabel')).toBe('Publish')
		expect(dialog(wrapper).props('primaryDisabled')).toBe(true)
		dialog(wrapper).vm.$emit('primary')
		await flushPromises()
		expect(http.patch).not.toHaveBeenCalled()
	})

	it('publishes a form without findings', async () => {
		http.post.mockResolvedValue({ data: { publishable: true, findings: [] } })
		http.patch.mockResolvedValue({ data: { ...CONTACT, status: 'published' } })
		const reload = vi.fn()
		Object.defineProperty(window, 'location', {
			configurable: true,
			value: { reload },
		})
		const wrapper = await open()

		expect(dialog(wrapper).props('primaryDisabled')).toBe(false)
		dialog(wrapper).vm.$emit('primary')
		await flushPromises()

		expect(http.patch).toHaveBeenCalledWith(
			'/apps/openregister/api/objects/pipelinq/webForm/f-contact',
			{ status: 'published' },
		)
		expect(toasts.showSuccess).toHaveBeenCalled()
		expect(wrapper.emitted('close')).toHaveLength(1)
		expect(reload).toHaveBeenCalled()
	})

	it("shows the server's refusal and stays open", async () => {
		http.post.mockResolvedValue({ data: { publishable: true, findings: [] } })
		http.patch.mockRejectedValue({
			response: {
				data: { message: 'The required properties (title) are not linked.' },
			},
		})
		const wrapper = await open()

		dialog(wrapper).vm.$emit('primary')
		await flushPromises()

		expect(dialog(wrapper).props('error')).toBe(
			'The required properties (title) are not linked.',
		)
		expect(dialog(wrapper).props('loading')).toBe(false)
		expect(wrapper.emitted('close')).toBeUndefined()
	})

	it('says so when the form cannot be read', async () => {
		http.get.mockRejectedValue(new Error('404'))
		const wrapper = await open()

		expect(wrapper.text()).toContain('This form could not be read.')
		expect(http.post).not.toHaveBeenCalled()
	})
})

describe('the page and the registry', () => {
	const fragment = read('src', 'manifest.d', '26-intake-forms.json')
	const nl = read('l10n', 'source', 'nl.json').translations

	it('opens each form on its own page, with Publish for a form that is not published', () => {
		const list = fragment.pages.find((page) => page.id === 'IntakeForms')
		expect(list.config.actions).toEqual([
			expect.objectContaining({
				handler: 'navigate',
				route: 'IntakeFormDetail',
			}),
		])
		const detail = fragment.pages.find((page) => page.id === 'IntakeFormDetail')
		expect(detail).toMatchObject({
			type: 'detail',
			route: '/intake-forms/:id',
			config: { register: 'pipelinq', schema: 'webForm' },
		})
		expect(
			detail.config.headerActions.find((action) => action.id === 'publish'),
		).toEqual(
			expect.objectContaining({
				type: 'open-modal',
				target: 'WebFormPublishModal',
				props: { formId: '@objectId' },
				visibleWhen: { field: 'status', op: 'neq', value: 'published' },
			}),
		)
	})

	it('registers the panel as a modal, and its icon', () => {
		const registry = readFileSync(resolve(root, 'src', 'registry.js'), 'utf8')
		expect(registry).toMatch(
			/WebFormPublishModal: \{\s*kind: 'modal',\s*component: WebFormPublishModal,/,
		)
		expect(readFileSync(resolve(root, 'src', 'icons.js'), 'utf8')).toMatch(
			/^\tPublish,$/m,
		)
	})

	it('has its strings in Dutch', () => {
		for (const text of [
			'Intake form',
			'Publish',
			'Publish: {form}',
			'Publishing…',
			'This form could not be read.',
			'{field} (required)',
			'Publishing checks the key and the required fields and refuses on any finding.',
			'Published. Submits of this form now become what it names.',
			'The form was not published. Check it again and try once more.',
			'This form cannot be published yet.',
		]) {
			expect(nl[text], text).toBeTruthy()
		}
	})
})

describe('closing', () => {
	it('tells the parent to close on Cancel and on Escape', async () => {
		http.post.mockResolvedValue({ data: { publishable: true, findings: [] } })
		const wrapper = await open()
		dialog(wrapper).vm.$emit('close')
		dialog(wrapper).vm.$emit('closing')
		expect(wrapper.emitted('close')).toHaveLength(2)
	})
})
