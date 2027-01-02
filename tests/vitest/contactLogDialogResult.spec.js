// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Board PqTicketLogContact draws three fields the live dialog lacked (pixel
 * pass live-pipelinq-5, 7 Dec 2026): Doorverbonden (Ja/Nee, only for a phone
 * call), Toelichting and Resultaat (Afgehandeld, Doorverwezen,
 * Terugbelverzoek, Escalatie), and the clock that runs by itself for a call.
 *
 * @spec openspec/changes/contact-log-result-and-transfer/tasks.md#task-1
 */

import { flushPromises, mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import { h } from 'vue'

const store = vi.hoisted(() => ({
	fetchObject: vi.fn((type) =>
		Promise.resolve(
			type === 'ticket'
				? {
						id: 't-1',
						reference: 'PQ-2026-0417',
						title: 'Vraag over vergunning straatfeest Parkstraat',
						client: 'c-1',
					}
				: { id: 'c-1', name: 'Sanne de Vries' },
		),
	),
	saveObject: vi.fn(() => Promise.resolve({ id: 'cm-1' })),
	fetchCollectionForOptions: vi.fn(() =>
		Promise.resolve([
			{ id: 'c-1', name: 'Sanne de Vries' },
			{ id: 'c-2', name: 'Bakkerij De Graaf' },
		]),
	),
}))
vi.mock('../../src/store/modules/object.js', () => ({ useObjectStore: () => store }))
vi.mock('@nextcloud/event-bus', () => ({ emit: vi.fn() }))
vi.mock('@nextcloud/vue', () => ({
	NcButton: {
		props: ['disabled'],
		emits: ['click'],
		render() {
			return h(
				'button',
				{ disabled: this.disabled, onClick: () => this.$emit('click') },
				[this.$slots.icon?.(), this.$slots.default?.()],
			)
		},
	},
	NcSelect: {
		name: 'NcSelect',
		props: [
			'modelValue',
			'options',
			'ariaLabelCombobox',
			'clearable',
			'filterable',
		],
		emits: ['update:modelValue', 'search'],
		render() {
			return h('div', { class: 'nc-select-stub' }, [
				this.modelValue
					? this.$slots['selected-option']?.(this.modelValue)
					: null,
			])
		},
	},
}))
vi.mock('@conduction/nextcloud-vue', () => ({
	CnDurationField: {
		name: 'CnDurationField',
		props: {
			modelValue: String,
			timer: Boolean,
			autoStart: Boolean,
			inputLabel: String,
		},
		emits: ['update:modelValue'],
		template: '<div />',
	},
	CnDialog: {
		props: ['name', 'eyebrow', 'subtitle', 'width'],
		render() {
			return h('div', { 'data-eyebrow': this.eyebrow }, [
				this.$slots.default?.(),
				this.$slots.actions?.(),
			])
		},
	},
}))

const { default: Dialog } = await import('../../src/dialogs/ContactLogDialog.vue')

/**
 * Mount the dialog on the ticket page.
 *
 * @return {Promise<object>} The wrapper.
 */
async function open() {
	const w = mount(Dialog, {
		global: { mocks: { $route: { params: { id: 't-1' } } } },
	})
	await flushPromises()
	return w
}

describe('ContactLogDialog result and transfer (PqTicketLogContact)', () => {
	it('asks whether a phone call was transferred, No by default, and only for a call', async () => {
		const w = await open()
		expect(w.find('[data-testid="contact-log-transferred"]').text()).toContain(
			'Transferred',
		)
		expect(w.find('[data-testid="contact-log-transferred"]').text()).toContain(
			'Only for Phone',
		)
		expect(
			w.find('[data-testid="contact-log-transferred-no"]').element.checked,
		).toBe(true)
		await w.find('[data-testid="contact-log-channel"]').setValue('email')
		expect(w.find('[data-testid="contact-log-transferred"]').exists()).toBe(
			false,
		)
	})

	it('offers the four results of the board, Handled first', async () => {
		const w = await open()
		const options = w.findAll('[data-testid="contact-log-result"] option')
		expect(options.map((o) => o.element.value)).toEqual([
			'handled',
			'referred',
			'callbackRequest',
			'escalated',
		])
		expect(options.map((o) => o.text())).toEqual([
			'Handled',
			'Referred',
			'Callback request',
			'Escalation',
		])
		expect(w.find('[data-testid="contact-log-result"]').element.value).toBe(
			'handled',
		)
	})

	it('saves the explanation, the result and the transfer of a call', async () => {
		store.saveObject.mockClear()
		const w = await open()
		await w.find('[data-testid="contact-log-transferred-yes"]').setValue(true)
		await w
			.find('[data-testid="contact-log-subject"]')
			.setValue('Sanne vraagt hoe lang de vergunning duurt')
		await w
			.find('[data-testid="contact-log-explanation"]')
			.setValue(' Wil weten of de vergunning op tijd rond is ')
		await w.find('[data-testid="contact-log-result"]').setValue('escalated')
		await w.find('[data-testid="contact-log-save"]').trigger('click')
		await flushPromises()
		expect(store.saveObject.mock.calls[0][1]).toMatchObject({
			description: 'Wil weten of de vergunning op tijd rond is',
			outcome: 'escalated',
			channelMetadata: { transferred: true },
		})
	})

	it('writes no call metadata and no empty explanation for another channel', async () => {
		store.saveObject.mockClear()
		const w = await open()
		await w.find('[data-testid="contact-log-channel"]').setValue('balie')
		await w.find('[data-testid="contact-log-subject"]').setValue('Langs geweest')
		await w.find('[data-testid="contact-log-save"]').trigger('click')
		await flushPromises()
		const payload = store.saveObject.mock.calls[0][1]
		expect(payload.outcome).toBe('handled')
		expect(payload).not.toHaveProperty('channelMetadata')
		expect(payload).not.toHaveProperty('description')
	})

	it('starts the clock by itself for a call, not for another channel', async () => {
		const w = await open()
		const clock = w.findComponent({ name: 'CnDurationField' })
		expect(clock.props('autoStart')).toBe(true)
		expect(w.text()).toContain(
			'Runs by itself as soon as the form opens with the Phone channel',
		)
		await w.find('[data-testid="contact-log-channel"]').setValue('email')
		expect(clock.props('autoStart')).toBe(false)
	})

	it('keeps the explanation, the result and the transfer in the draft and restores them', async () => {
		const w = await open()
		await w.find('[data-testid="contact-log-transferred-yes"]').setValue(true)
		await w.find('[data-testid="contact-log-explanation"]').setValue('Wil weten')
		await w.find('[data-testid="contact-log-result"]').setValue('referred')
		expect(w.vm.draftableForm()).toMatchObject({
			description: 'Wil weten',
			outcome: 'referred',
			channelMetadata: { transferred: true },
		})
		const fresh = await open()
		fresh.vm.restoreDraftFields({
			description: 'Wil weten',
			outcome: 'referred',
			channelMetadata: { transferred: true },
		})
		expect(fresh.vm.form).toMatchObject({
			description: 'Wil weten',
			outcome: 'referred',
			transferred: 'yes',
		})
	})
})
