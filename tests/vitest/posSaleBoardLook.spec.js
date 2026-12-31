// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The new sale reads as the board PqPointOfSale (a record page with Lines,
 * Transaction and Purchase history beside Totals, Customer and Receipt
 * preview; a barcode adds the product it finds), and checking out goes
 * through the Payment received dialog (PqPointOfSaleCheckout): the points are
 * spent, the gift cards redeemed and every part booked as a tender.
 *
 * @spec openspec/specs/pos-transactions/spec.md#requirement-the-sale-page-reads-as-the-board
 * @spec openspec/specs/pos-transactions/spec.md#requirement-a-payment-can-be-split
 */

import { flushPromises, mount } from '@vue/test-utils'
import { readFileSync } from 'fs'
import { resolve } from 'path'
import { describe, expect, it, vi } from 'vitest'
import { h } from 'vue'

/**
 * A stub that renders its slots and keeps its props readable.
 *
 * @param {string} name The component name.
 * @param {string} [tag] The element it renders.
 * @return {object} The stub.
 */
function passthrough(name, tag = 'div') {
	return {
		name,
		inheritAttrs: false,
		props: [
			'title',
			'subtitle',
			'label',
			'items',
			'columns',
			'rows',
			'variant',
			'modelValue',
			'inputLabel',
			'options',
			'object',
			'typePill',
			'breadcrumb',
			'headerMeta',
			'line',
			'total',
			'loyalty',
			'restLabel',
			'eyebrow',
			'customerName',
		],
		emits: ['click', 'update:modelValue', 'confirm', 'close', 'sellGiftCard'],
		render() {
			const slots = Object.entries(this.$slots).map(([key, fn]) =>
				h(
					'div',
					{ 'data-slot': key },
					fn?.({ row: (this.rows || [])[0] || {} }),
				),
			)
			return h(
				tag,
				{
					'data-stub': name,
					'data-title': this.title || this.label || this.inputLabel || '',
					onClick: () => this.$emit('click'),
				},
				slots,
			)
		},
	}
}

vi.mock('@conduction/nextcloud-vue', () => ({
	CnDetailPage: passthrough('CnDetailPage'),
	CnDetailCard: passthrough('CnDetailCard', 'section'),
	CnDataTable: passthrough('CnDataTable'),
	CnResourceSelect: passthrough('CnResourceSelect'),
	CnDialog: passthrough('CnDialog'),
}))
vi.mock('@nextcloud/vue', () => ({
	NcButton: passthrough('NcButton', 'button'),
	NcCheckboxRadioSwitch: passthrough('NcCheckboxRadioSwitch'),
	NcLoadingIcon: passthrough('NcLoadingIcon'),
	NcNoteCard: passthrough('NcNoteCard'),
	NcSelect: passthrough('NcSelect'),
	NcTextField: passthrough('NcTextField'),
}))
vi.mock('../../src/components/pos/PosLineItemRow.vue', () => ({
	default: passthrough('PosLineItemRow', 'tr'),
}))
vi.mock('../../src/components/pos/PaymentMethodSelector.vue', () => ({
	default: passthrough('PaymentMethodSelector'),
}))
vi.mock('../../src/modals/CustomerLookupModal.vue', () => ({
	default: passthrough('CustomerLookupModal'),
}))
vi.mock('@nextcloud/dialogs', () => ({
	showError: vi.fn(),
	showSuccess: vi.fn(),
	showWarning: vi.fn(),
}))
vi.mock('@nextcloud/router', () => ({ generateUrl: (url) => url }))
vi.mock('@nextcloud/l10n', () => ({
	getLocale: () => 'nl',
	getLanguage: () => 'nl',
	translate: (app, text) => text,
}))

const posts = []
const server = { sale: { transaction: {}, lines: [] } }
vi.mock('@nextcloud/axios', () => ({
	default: {
		post: vi.fn(async (url, body) => {
			posts.push([url, body])
			if (url.endsWith('/recalculate')) {
				return { data: server.sale }
			}
			if (url.endsWith('/barcode-lookup')) {
				return {
					data: {
						product: {
							'@self': { id: 'p-map' },
							name: 'City map',
							unitPrice: 4.95,
							taxRate: 9,
						},
					},
				}
			}
			return { data: {} }
		}),
		get: vi.fn(async (url) => {
			if (url.endsWith('/customerLoyaltyAccount')) {
				return {
					data: {
						results: [
							{
								'@self': { id: 'acc-1' },
								programmeId: 'prog-1',
								currentBalance: 340,
							},
						],
					},
				}
			}
			if (url.endsWith('/loyaltyProgramme/prog-1')) {
				return { data: { pointValue: 0.05 } }
			}
			if (url.endsWith('/tender-types')) {
				return {
					data: {
						results: [
							{ id: 't-pin', code: 'PIN' },
							{ id: 't-bon', code: 'BON' },
							{ id: 't-pts', code: 'LOYALTY' },
						],
					},
				}
			}
			return { data: { results: [] } }
		}),
	},
}))

const collections = {}
const records = {}
const store = {
	fetchCollection: vi.fn(async () => {}),
	getCollection: (type) => collections[type] || [],
	fetchObject: vi.fn(async (type, id) => records[`${type}/${id}`] || {}),
	saveObject: vi.fn(async (type, payload) => ({
		id: type === 'posTransaction' ? 'tx-1' : 'line',
		...payload,
	})),
	deleteObject: vi.fn(),
}
vi.mock('../../src/store/modules/object.js', () => ({ useObjectStore: () => store }))

globalThis.t = (app, text, vars = {}) =>
	String(text).replace(/\{(\w+)\}/g, (whole, key) => vars[key] ?? whole)
globalThis.n = (app, one, other, count, vars = {}) =>
	(count === 1 ? one : other)
		.replace('%n', String(count))
		.replace(/\{(\w+)\}/g, (m, k) => (k in vars ? String(vars[k]) : m))
window.OC = {
	getCurrentUser: () => ({ uid: 'pieter', displayName: 'Pieter Jansen' }),
}

const { default: PosTransactionForm } =
	await import('../../src/views/pos/PosTransactionForm.vue')

/**
 * Mount the new sale.
 *
 * @return {Promise<object>} The wrapper.
 */
async function mountNew() {
	const push = vi.fn()
	const wrapper = mount(PosTransactionForm, {
		global: {
			mocks: {
				t: globalThis.t,
				n: globalThis.n,
				$route: { params: {} },
				$router: { push },
			},
		},
	})
	await flushPromises()
	return wrapper
}

describe('the new sale (PqPointOfSale)', () => {
	it('is a record page with a Draft pill, the Transactions breadcrumb and the register and cashier', async () => {
		const wrapper = await mountNew()
		const page = wrapper.findComponent({ name: 'CnDetailPage' })
		expect(page.props('title')).toBe('New transaction')
		expect(page.props('typePill')).toEqual({ text: 'Draft' })
		expect(page.props('breadcrumb')).toMatchObject({
			label: 'Transactions',
			route: 'PosTransactions',
		})
		expect(page.props('headerMeta')).toBe(
			'{terminalId} · cashier {cashierName} · shift open since {shiftSince}',
		)
		expect(page.props('object').cashierName).toBe('Pieter Jansen')
		expect(wrapper.text()).not.toContain('Back to list')
	})

	it('draws the board cards; purchase history only with a customer', async () => {
		const wrapper = await mountNew()
		const titles = () =>
			wrapper
				.findAllComponents({ name: 'CnDetailCard' })
				.map((card) => card.props('title'))
		expect(titles()).toEqual([
			'Lines',
			'Transaction',
			'Totals',
			'Customer',
			'Preview of the receipt',
		])
		wrapper.vm.selectedCustomer = { id: 'c1', name: 'Sanne de Vries' }
		await flushPromises()
		expect(titles()).toEqual([
			'Lines',
			'Transaction',
			'Purchase history',
			'Totals',
			'Customer',
			'Preview of the receipt',
		])
	})

	it('adds the product a barcode finds, and one more of it on a second scan', async () => {
		const wrapper = await mountNew()
		wrapper.vm.barcode = '8712345000124'
		await wrapper.vm.addFromBarcode()
		wrapper.vm.barcode = '8712345000124'
		await wrapper.vm.addFromBarcode()
		expect(
			posts.filter(([url]) => url.endsWith('/barcode-lookup'))[0][1],
		).toEqual({ barcode: '8712345000124' })
		expect(wrapper.vm.lines).toHaveLength(1)
		expect(wrapper.vm.lines[0]).toMatchObject({
			product: 'p-map',
			description: 'City map',
			quantity: 2,
			taxRate: 9,
		})
		expect(wrapper.vm.linesHint).toContain(
			'The barcode found City map in Products.',
		)
	})

	it('shows the totals and line total the server worked out, and previews the receipt', async () => {
		server.sale = {
			transaction: {
				subtotal: 10,
				totalTax: 2.1,
				total: 12.1,
				taxBreakdown: [{ rate: 21, base: 10, tax: 2.1 }],
			},
			lines: [{ id: 'line', taxAmount: 2.1, lineTotal: 12.1 }],
		}
		const wrapper = await mountNew()
		wrapper.vm.addProductLine({
			id: 'p1',
			name: 'Waste pass, extra',
			unitPrice: 10,
			taxRate: 21,
		})
		await wrapper.vm.syncCart()
		expect(posts.map(([url]) => url)).toContain(
			'/apps/pipelinq/api/pos-transactions/tx-1/recalculate',
		)
		expect(store.saveObject).toHaveBeenCalledWith(
			'posTransactionLine',
			expect.not.objectContaining({ lineTotal: expect.anything() }),
		)
		expect(wrapper.vm.lines[0].lineTotal).toBe(12.1)
		expect(wrapper.vm.totals.total).toBe(12.1)
		expect(wrapper.vm.vatRows).toEqual([
			{ key: 'vat', label: 'VAT 21%', tax: 2.1 },
		])
		expect(wrapper.vm.receiptText).toMatch(/Waste pass, extra €\s?12,10/)
	})

	it('checks out through the payment dialog and books points, gift card and the rest', async () => {
		server.sale = {
			transaction: {
				subtotal: 96.41,
				totalTax: 0,
				total: 96.41,
				taxBreakdown: [{ rate: 0, base: 96.41, tax: 0 }],
			},
			lines: [{ id: 'line', taxAmount: 0, lineTotal: 96.41 }],
		}
		const wrapper = await mountNew()
		wrapper.vm.addProductLine({
			id: 'p1',
			name: 'Parking permit',
			unitPrice: 96.41,
			taxRate: 0,
		})
		wrapper.vm.transaction.tenderType = 'card'
		wrapper.vm.loyalty = { accountId: 'acc-1', balance: 340, pointValue: 0.05 }
		wrapper.vm.openPayment()
		await flushPromises()
		const dialog = wrapper.findComponent({ name: 'PosPaymentDialog' })
		expect(dialog.exists()).toBe(true)
		expect(dialog.props('total')).toBe(96.41)

		posts.length = 0
		await wrapper.vm.checkout({
			points: 200,
			pointsValue: 10,
			giftCards: [
				{ giftCardId: 'g1', serial: 'ZD-GC-7731', pin: '1234', amount: 25 },
			],
			rest: 61.41,
		})
		const urls = posts.map(([url]) => url)
		expect(urls).toContain('/apps/pipelinq/api/pos-transactions/tx-1/confirm')
		expect(
			posts.find(
				([url]) => url === '/apps/pipelinq/api/loyalty/accounts/acc-1/pay',
			)[1],
		).toEqual({ points: 200, posTransactionId: 'tx-1' })
		expect(
			posts.find(([url]) => url.endsWith('/gift-card/redeem'))[1],
		).toMatchObject({ giftCardId: 'g1', amount: 25, posTransactionId: 'tx-1' })
		const tenders = posts
			.filter(([url]) => url.endsWith('/tx-1/tenders'))
			.map(([, body]) => [body.tenderType, body.amount])
		expect(tenders).toEqual([
			['t-pts', 10],
			['t-bon', 25],
			['t-pin', 61.41],
		])
	})

	it('opens the parked sale of a client as the board draws it', async () => {
		records['posTransaction/tx-parked'] = {
			id: 'tx-parked',
			status: 'parked',
			terminalId: 'Balie 2, stadskantoor',
			cashier: 'pieter',
			client: 'client-sanne',
		}
		records['client/client-sanne'] = { name: 'Sanne de Vries' }
		collections.posTransaction = [
			{
				id: 'tx-0871',
				client: 'client-sanne',
				status: 'settled',
				reference: 'POS-2026-0871',
				confirmedAt: '2026-09-12T10:12:00Z',
				total: 75,
				tenderType: 'card',
			},
			{
				id: 'tx-other',
				client: 'client-other',
				status: 'settled',
				reference: 'POS-2026-0001',
				total: 5,
			},
		]
		collections.cashShift = [
			{
				status: 'open',
				drawer: 'Balie 2, stadskantoor',
				floatAt: '2026-10-07T08:30:00',
			},
		]
		collections.posTransactionLine = [
			{ id: 'l1', transaction: 'tx-0871' },
			{ id: 'l2', transaction: 'tx-other' },
		]
		const wrapper = mount(PosTransactionForm, {
			global: {
				mocks: {
					t: globalThis.t,
					n: globalThis.n,
					$route: { params: { id: 'tx-parked' } },
					$router: { push: vi.fn() },
				},
			},
		})
		await flushPromises()
		const page = wrapper.findComponent({ name: 'CnDetailPage' })
		expect(page.props('title')).toBe('New transaction')
		expect(page.props('typePill')).toEqual({ text: 'Draft' })
		expect(page.props('object')).toMatchObject({
			cashierName: 'Pieter Jansen',
			shiftSince: '08:30',
		})
		expect(wrapper.vm.selectedCustomer).toMatchObject({
			id: 'client-sanne',
			name: 'Sanne de Vries',
			isClient: true,
		})
		expect(
			wrapper.vm.history.map((row) => [row.reference, row.itemCount]),
		).toEqual([['POS-2026-0871', 1]])
		expect(wrapper.vm.loyalty).toEqual({
			accountId: 'acc-1',
			balance: 340,
			pointValue: 0.05,
		})
	})

	it('names the customer contact of a parked sale, not its id', async () => {
		records['posTransaction/tx-contact'] = {
			id: 'tx-contact',
			status: 'parked',
			terminalId: 'Balie 2, stadskantoor',
			cashier: 'pieter',
			customer: 'contact-sanne',
		}
		records['contact/contact-sanne'] = { name: 'Sanne de Vries' }
		const wrapper = mount(PosTransactionForm, {
			global: {
				mocks: {
					t: globalThis.t,
					n: globalThis.n,
					$route: { params: { id: 'tx-contact' } },
					$router: { push: vi.fn() },
				},
			},
		})
		await flushPromises()
		expect(wrapper.vm.selectedCustomer).toMatchObject({
			id: 'contact-sanne',
			name: 'Sanne de Vries',
		})
	})

	it('lines the totals up in a label column as wide as the longest label', () => {
		const source = readFileSync(
			resolve(__dirname, '../../src/views/pos/PosTransactionForm.vue'),
			'utf8',
		)
		const rule = (selector) =>
			(source.match(
				new RegExp(
					selector.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')
						+ ' \\{([^}]*)\\}',
				),
			) || [])[1] || ''
		expect(rule('.pos-totals')).toMatch(/grid-template-columns: max-content 1fr/)
		expect(rule('.pos-totals__row')).toMatch(/display: contents/)
	})

	it('puts a gift card sold in the dialog on the sale without VAT', async () => {
		const wrapper = await mountNew()
		wrapper.vm.addGiftCardLine({ amount: 25 })
		expect(wrapper.vm.lines[0]).toMatchObject({
			_giftCard: true,
			description: 'Gift card',
			unitPrice: 25,
			taxRate: 0,
		})
	})
})

describe('the marketing consent at the till (pos-customer-link)', () => {
	/**
	 * The consent checkbox of the sale.
	 *
	 * @param {object} wrapper The mounted sale.
	 * @return {object} The checkbox.
	 */
	function consent(wrapper) {
		return wrapper
			.findAllComponents({ name: 'NcCheckboxRadioSwitch' })
			.find((box) => box.vm.$attrs['data-testid'] === 'marketing-consent')
	}

	it('cannot be ticked without a customer, nor for one who may not be contacted', async () => {
		const wrapper = await mountNew()
		expect(consent(wrapper).vm.$attrs.disabled).toBe(true)

		await wrapper.vm.onCustomerSelected({ id: 'c1', name: 'Sanne de Vries' })
		await flushPromises()
		expect(consent(wrapper).vm.$attrs.disabled).toBeFalsy()

		wrapper.vm.transaction.marketingConsent = true
		await wrapper.vm.onCustomerSelected({
			id: 'c2',
			name: 'Jan Bakker',
			doNotContact: true,
		})
		await flushPromises()
		expect(consent(wrapper).vm.$attrs.disabled).toBe(true)
		expect(consent(wrapper).props('modelValue')).toBe(false)
		expect(wrapper.vm.transaction.customer).toBe('c2')
	})
})

describe('the tender at the till (pos-customer-link)', () => {
	it('offers on account beside cash and card, and shows the chosen one', async () => {
		const wrapper = await mountNew()
		const tender = () =>
			wrapper
				.findAllComponents({ name: 'NcSelect' })
				.find((select) => select.vm.$attrs['data-testid'] === 'tender-type')

		expect(tender().props('options')).toEqual([
			{ id: 'cash', label: 'Cash' },
			{ id: 'card', label: 'Card' },
			{ id: 'onAccount', label: 'On account' },
		])
		expect(tender().props('modelValue')).toEqual({ id: 'cash', label: 'Cash' })

		wrapper.vm.onTenderSelect({ id: 'onAccount', label: 'On account' })
		await flushPromises()
		expect(wrapper.vm.transaction.tenderType).toBe('onAccount')
		expect(tender().props('modelValue')).toEqual({
			id: 'onAccount',
			label: 'On account',
		})
	})
})

describe('the sale as the board draws it (PqPointOfSale, PQB-7)', () => {
	it('has no More menu in its header, only Check out', async () => {
		const wrapper = await mountNew()
		const page = wrapper.findComponent({ name: 'CnDetailPage' })
		expect(page.attributes('actionsmenu') ?? page.vm.$attrs.actionsMenu).toEqual(
			{ showRefresh: false, showHelpLinks: false },
		)
	})

	it('labels the barcode, register and notes fields above them', async () => {
		const wrapper = await mountNew()
		const labels = wrapper
			.findAll('label.pos-form__label')
			.map((label) => [label.attributes('for'), label.text()])
		expect(labels).toEqual([
			['pos-form-barcode', 'Scan or type a barcode'],
			['pos-form-register', 'Register'],
			['pos-form-notes', 'Notes'],
		])
		const selects = wrapper.findAllComponents({ name: 'NcSelect' })
		expect(
			selects.every((select) => select.vm.$attrs.labelOutside === undefined),
		).toBe(true)
	})

	it('labels the price display and tender pickers by their input label', async () => {
		const wrapper = await mountNew()
		const labels = wrapper
			.findAllComponents({ name: 'NcSelect' })
			.map((select) => select.props('inputLabel'))
		expect(labels).toEqual(expect.arrayContaining(['Price display', 'Tender']))
	})

	it('heads the lines Product, Qty, Unit price, Discount %, VAT, Line total; a new empty line opens for editing', async () => {
		const wrapper = await mountNew()
		wrapper.vm.addProductLine({
			id: 'p1',
			name: 'City map',
			unitPrice: 4.95,
			taxRate: 9,
		})
		await flushPromises()
		const heads = wrapper
			.findAll('[data-testid="pos-lines"] th')
			.map((th) => th.text())
		expect(heads).toEqual([
			'Product',
			'Qty',
			'Unit price',
			'Discount %',
			'VAT',
			'Line total',
			'Actions',
		])
		expect(wrapper.vm.editingKey).toBe(null)
		wrapper.vm.addLine()
		expect(wrapper.vm.editingKey).toBe(wrapper.vm.lines[1]._key)
		wrapper.vm.removeLine(1)
		expect(wrapper.vm.editingKey).toBe(null)
	})

	it('heads its side cards Totals, Customer and Preview of the receipt as 15px muted labels, as the board and Dq draw side cards', () => {
		const source = readFileSync(
			resolve(__dirname, '../../src/views/pos/PosTransactionForm.vue'),
			'utf8',
		)
		const rule = (selector) =>
			(source.match(
				new RegExp(
					selector.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')
						+ ' \\{([^}]*)\\}',
				),
			) || [])[1] || ''
		const title = rule(
			'.cn-look-board .pos-form__side :deep(.cn-detail-card__title)',
		)
		expect(title).toMatch(/font-size: var\(--cn-board-side-heading-size, 15px\)/)
		expect(title).toMatch(/font-weight: 600/)
		// The theme colours every heading with !important, so the tone needs it too.
		expect(title).toMatch(/color: var\(--color-text-maxcontrast\) !important/)
	})

	it("frees the Totals list from Nextcloud's own dl rules, so labels and amounts stand on 4px rows", () => {
		// server.css pads every dt/dd 12px and pins dt at 130px, right-aligned and unwrapped.
		const source = readFileSync(
			resolve(__dirname, '../../src/views/pos/PosTransactionForm.vue'),
			'utf8',
		)
		const rule = (selector) =>
			(source.match(
				new RegExp(
					selector.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')
						+ ' \\{([^}]*)\\}',
				),
			) || [])[1] || ''
		expect(rule('.pos-totals')).toMatch(/padding: 0;/)
		const cell = rule('.pos-totals__row dt,\n.pos-totals__row dd')
		expect(cell).toMatch(/padding: 0;/)
		const label = rule('.pos-totals__row dt')
		expect(label).toMatch(/width: auto;/)
		expect(label).toMatch(/white-space: normal;/)
		expect(label).toMatch(/text-align: start;/)
	})

	it('draws the customer initials 16px/700 in the soft ink on the grey disc, as the board draws them', () => {
		const source = readFileSync(
			resolve(__dirname, '../../src/views/pos/PosTransactionForm.vue'),
			'utf8',
		)
		const avatar =
			(source.match(/\n\.pos-form__avatar \{([^}]*)\}/) || [])[1] || ''
		expect(avatar).toMatch(/font-size: 16px/)
		expect(avatar).toMatch(/font-weight: 700/)
		expect(avatar).toMatch(
			/color: var\(--cn-board-text-soft, var\(--color-main-text\)\)/,
		)
	})
})
