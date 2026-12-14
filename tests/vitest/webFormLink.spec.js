// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Link a form from Nextcloud Forms, board PqIntakeForm button
 * "Formulier uit Nextcloud Forms koppelen": the reader's Forms forms are
 * offered, picking one names the website form and its key, and Link saves a
 * draft bound to it (into a ticket of the chosen type, channel website) and
 * opens its page. HTTP is mocked.
 *
 * @spec openspec/specs/public-intake-forms/spec.md#requirement-an-admin-links-a-form-from-nextcloud-forms-as-a-draft-website-form
 */

import { flushPromises, mount } from '@vue/test-utils'
import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { beforeEach, describe, expect, it, vi } from 'vitest'

const http = vi.hoisted(() => ({ get: vi.fn(), post: vi.fn() }))

vi.mock('@nextcloud/axios', () => ({ default: http }))
vi.mock('@nextcloud/router', () => ({
	generateUrl: (path) => path,
	generateOcsUrl: (path) => `/ocs/v2.php/${path}`,
}))
vi.mock('@nextcloud/dialogs', () => ({ showSuccess: vi.fn() }))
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
			error: { type: String, default: '' },
			modelValue: { type: [Object, String], default: null },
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
	NcTextField: await standIn('NcTextField'),
}))
vi.mock('@conduction/nextcloud-vue', async () => ({
	CnDialog: await standIn('CnDialog'),
}))

const { draftWebForm, keyFromTitle, readFormsForms } =
	await import('../../src/utils/webFormLink.js')
const WebFormLinkFormsModal = (
	await import('../../src/modals/WebFormLinkFormsModal.vue')
).default

const root = resolve(__dirname, '../..')
const read = (...parts) => JSON.parse(readFileSync(resolve(root, ...parts), 'utf8'))
function t(app, text, vars = {}) {
	return text.replace(/\{(\w+)\}/g, (match, name) =>
		name in vars ? vars[name] : match,
	)
}

/**
 * Forms answering two owned forms and one shared form that is also owned.
 *
 * @return {void}
 */
function formsAnswers() {
	http.get.mockImplementation(async (url, config) => ({
		data: {
			ocs: {
				data:
					config.params.type === 'owned'
						? [
								{ id: 5, title: 'Melding openbare ruimte' },
								{ id: 6, title: 'Afspraak balie' },
							]
						: [{ id: 6, title: 'Afspraak balie' }],
			},
		},
	}))
}

beforeEach(() => {
	vi.clearAllMocks()
	formsAnswers()
})

describe('the draft', () => {
	it('makes a key from the title', () => {
		expect(keyFromTitle('Melding openbare ruimte')).toBe(
			'melding-openbare-ruimte',
		)
		expect(keyFromTitle('  Café & Terras! ')).toBe('cafe-terras')
		expect(keyFromTitle('---')).toBe('')
		expect(keyFromTitle('a'.repeat(120))).toHaveLength(100)
	})

	it('is a draft bound to the Forms form, into a ticket of the chosen type on channel website', () => {
		expect(
			draftWebForm({
				formsForm: { id: 5, title: 'Melding openbare ruimte' },
				ticketType: 'melding',
			}),
		).toEqual({
			title: 'Melding openbare ruimte',
			key: 'melding-openbare-ruimte',
			status: 'draft',
			formsFormId: 5,
			destination: { register: 'pipelinq', schema: 'ticket' },
			mapping: {
				fields: [],
				fixed: { ticketType: 'melding', channel: 'website' },
			},
		})
	})

	it("reads the reader's owned and shared Forms forms, each once, by title", async () => {
		expect(await readFormsForms()).toEqual([
			{ id: 6, title: 'Afspraak balie' },
			{ id: 5, title: 'Melding openbare ruimte' },
		])
		expect(http.get).toHaveBeenCalledWith(
			'/ocs/v2.php/apps/forms/api/v3/forms',
			expect.objectContaining({ params: { type: 'shared' } }),
		)
	})

	it('reads no forms when Forms does not answer', async () => {
		http.get.mockRejectedValue(new Error('404'))
		expect(await readFormsForms()).toEqual([])
	})
})

describe('the dialog', () => {
	it('names the website form after the picked Forms form and saves the draft, then opens its page', async () => {
		http.post.mockResolvedValue({ data: { '@self': { id: 'f-new' } } })
		const assign = vi.fn()
		Object.defineProperty(window, 'location', {
			configurable: true,
			value: { assign },
		})
		const wrapper = mount(WebFormLinkFormsModal, { global: { mocks: { t } } })
		await flushPromises()
		const dialog = wrapper.findComponent({ name: 'CnDialog' })
		expect(dialog.props('primaryDisabled')).toBe(true)

		wrapper
			.findAllComponents({ name: 'NcSelect' })[0]
			.vm.$emit('update:modelValue', {
				id: 5,
				title: 'Melding openbare ruimte',
			})
		wrapper
			.findAllComponents({ name: 'NcSelect' })[1]
			.vm.$emit('update:modelValue', { id: 'melding', label: 'Report' })
		await flushPromises()
		expect(wrapper.vm.key).toBe('melding-openbare-ruimte')
		expect(dialog.props('primaryDisabled')).toBe(false)
		dialog.vm.$emit('primary')
		await flushPromises()

		expect(http.post).toHaveBeenCalledWith(
			'/apps/openregister/api/objects/pipelinq/webForm',
			expect.objectContaining({
				title: 'Melding openbare ruimte',
				status: 'draft',
				formsFormId: 5,
				mapping: {
					fields: [],
					fixed: { ticketType: 'melding', channel: 'website' },
				},
			}),
		)
		expect(assign).toHaveBeenCalledWith('/apps/pipelinq/intake-forms/f-new')
		expect(wrapper.emitted('close')).toHaveLength(1)
	})

	it('keeps a typed name when another Forms form is picked', async () => {
		const wrapper = mount(WebFormLinkFormsModal, { global: { mocks: { t } } })
		await flushPromises()
		wrapper.vm.pickForm({ id: 5, title: 'Melding openbare ruimte' })
		wrapper.vm.title = 'Meldingen'
		wrapper.vm.pickForm({ id: 6, title: 'Afspraak balie' })
		expect(wrapper.vm.title).toBe('Meldingen')
		expect(wrapper.vm.key).toBe('afspraak-balie')
	})

	it('shows a refused save and stays open', async () => {
		http.post.mockRejectedValue({
			response: { data: { message: 'Key must match the pattern.' } },
		})
		const wrapper = mount(WebFormLinkFormsModal, { global: { mocks: { t } } })
		await flushPromises()
		wrapper.vm.pickForm({ id: 5, title: 'Melding openbare ruimte' })
		await wrapper.vm.create()
		expect(wrapper.findComponent({ name: 'CnDialog' }).props('error')).toBe(
			'Key must match the pattern.',
		)
		expect(wrapper.emitted('close')).toBeUndefined()
	})

	it('says so when there is no Forms form to link', async () => {
		http.get.mockResolvedValue({ data: { ocs: { data: [] } } })
		const wrapper = mount(WebFormLinkFormsModal, { global: { mocks: { t } } })
		await flushPromises()
		expect(wrapper.text()).toContain('No Nextcloud Forms form to link')
	})
})

describe('the list and the registry', () => {
	it('offers the link on the Intake forms list', () => {
		const list = read('src', 'manifest.d', '26-intake-forms.json').pages.find(
			(page) => page.id === 'IntakeForms',
		)
		expect(list.config.headerActions).toEqual([
			expect.objectContaining({
				type: 'open-modal',
				target: 'WebFormLinkFormsModal',
			}),
		])
		expect(readFileSync(resolve(root, 'src', 'registry.js'), 'utf8')).toMatch(
			/WebFormLinkFormsModal: \{\s*kind: 'modal',\s*component: WebFormLinkFormsModal,/,
		)
	})

	it('has its strings in Dutch', () => {
		const nl = read('l10n', 'source', 'nl.json').translations
		for (const text of [
			'Link a form from Nextcloud Forms',
			'Link',
			'Form in Nextcloud Forms',
			'A submit becomes',
			'Name in pipelinq',
			'Form {id}',
			'The questions stay in Nextcloud Forms. After linking, link each question to a field and publish the form on its page.',
			'No Nextcloud Forms form to link: make one in Nextcloud Forms first, or ask its owner to share it with you.',
		]) {
			expect(nl[text], text).toBeTruthy()
		}
	})
})
