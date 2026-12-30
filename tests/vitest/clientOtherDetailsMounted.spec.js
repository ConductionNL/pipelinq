// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The client page's "Other details" card: it shows the values of the fields
 * an administrator added to the client schema, label above value, and draws
 * nothing while no added field holds a value or the schema cannot be read.
 *
 * @spec openspec/specs/client-management/spec.md#requirement-a-field-an-administrator-adds-to-the-client-schema-shows-on-the-client-pages
 */

import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h } from 'vue'

const store = vi.hoisted(() => ({ fetchSchema: vi.fn() }))

vi.mock('@nextcloud/l10n', () => ({ translate: (app, text) => text }))
vi.mock('../../src/store/modules/object.js', () => ({ useObjectStore: () => store }))
vi.mock('@conduction/nextcloud-vue', () => ({
	CnDetailCard: defineComponent({
		name: 'CnDetailCard',
		props: ['title'],
		render() {
			return h(
				'section',
				{ 'data-title': this.title },
				this.$slots.default?.(),
			)
		},
	}),
}))

const { default: ClientOtherDetails } =
	await import('../../src/components/ClientOtherDetails.vue')

const translate = { mixins: [{ methods: { t: (app, text) => text } }] }

const schema = {
	properties: {
		name: { type: 'string' },
		loyaltyTier: {
			type: 'string',
			title: 'Loyalty tier',
			enum: ['gold', 'silver'],
		},
		staffCount: { type: 'integer', title: 'Staff' },
		isVip: { type: 'boolean', title: 'VIP' },
		secret: { type: 'string', readOnly: true },
	},
}

beforeEach(() => {
	store.fetchSchema.mockReset()
})

/**
 * @param {object|null} client The client the page holds.
 * @return {Promise<object>} The mounted card, after the schema read.
 */
async function card(client) {
	const wrapper = mount(ClientOtherDetails, {
		props: { client },
		global: translate,
	})
	await flushPromises()
	return wrapper
}

describe('ClientOtherDetails', () => {
	it('shows the added fields that hold a value, in schema order, and leaves the shipped and read-only ones out', async () => {
		store.fetchSchema.mockResolvedValue(schema)
		const wrapper = await card({
			name: 'Acme',
			loyaltyTier: 'gold',
			staffCount: 0,
			secret: 'hidden',
		})

		expect(store.fetchSchema).toHaveBeenCalledWith('client')
		expect(wrapper.find('section').attributes('data-title')).toBe(
			'Other details',
		)
		const rows = wrapper.findAll('[data-testid^="client-other-detail-"]')
		expect(
			rows.map((row) => [
				row.attributes('data-testid'),
				row.find('dt').text(),
				row.find('dd').text(),
			]),
		).toEqual([
			['client-other-detail-loyaltyTier', 'Loyalty tier', 'gold'],
			['client-other-detail-staffCount', 'Staff', '0'],
		])
	})

	it('writes a boolean as Yes or No and skips empty values', async () => {
		store.fetchSchema.mockResolvedValue(schema)

		const yes = await card({ isVip: true, loyaltyTier: '', staffCount: null })
		expect(yes.findAll('dd').map((dd) => dd.text())).toEqual(['Yes'])

		const no = await card({ isVip: false })
		expect(no.findAll('dd').map((dd) => dd.text())).toEqual(['No'])
	})

	it('draws nothing while no added field holds a value', async () => {
		store.fetchSchema.mockResolvedValue(schema)

		expect(
			(await card({ name: 'Acme' }))
				.find('[data-testid="client-other-details"]')
				.exists(),
		).toBe(false)
		expect((await card(null)).find('section').exists()).toBe(false)
	})

	it('draws nothing when the schema cannot be read', async () => {
		store.fetchSchema.mockRejectedValue(new Error('offline'))
		const wrapper = await card({ loyaltyTier: 'gold' })

		expect(wrapper.find('section').exists()).toBe(false)
	})
})
