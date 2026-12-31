/*!
 * SPDX-FileCopyrightText: 2026 Pipelinq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A gift card pays (part of) a sale at the register. The test issues and
 * activates a gift card through Pipelinq's own API, rings up a sale on the POS
 * form, adds the card in the Payment received dialog with its number and PIN,
 * reads the balance the dialog says is left, checks out, and then reads the
 * card and its ledger back: the balance, the status and the one movement the
 * checkout wrote.
 *
 * @spec openspec/specs/loyalty-program/spec.md#REQ-LOY-007
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import { resolveBaseUrl } from './base-url.ts'
import { dismissSupportDialog, gotoAppRoute } from './helpers/pipelinq.ts'

const BASE_URL = resolveBaseUrl()
const OR = '/index.php/apps/openregister/api/objects/pipelinq'
const API = '/index.php/apps/pipelinq/api'
const ADMIN = {
	username: process.env.ADMIN_USER ?? process.env.NC_ADMIN_USER ?? 'admin',
	password: process.env.ADMIN_PASSWORD ?? process.env.NC_ADMIN_PASS ?? 'admin',
}

let api: APIRequestContext
const made: Array<{ schema: string; id: string }> = []

/**
 * Issue and activate a gift card.
 *
 * @param balance The starting balance in euros.
 * @return The card's id, serial and one-time PIN.
 */
async function giftCard(
	balance: number,
): Promise<{ id: string; serial: string; pin: string }> {
	const issued = await api.post(`${API}/loyalty/gift-card/issue`, {
		data: { initialBalance: balance, channel: 'purchased' },
	})
	expect(
		issued.ok(),
		`issuing a gift card: ${issued.status()} ${await issued.text()}`,
	).toBeTruthy()
	const body = await issued.json()
	const card = body.card ?? body
	const id = String(card?.['@self']?.id ?? card?.id ?? card?.giftCardId ?? '')
	expect(id).not.toBe('')
	made.push({ schema: 'giftCard', id })
	const activated = await api.post(`${API}/loyalty/gift-card/activate/${id}`)
	expect(
		activated.ok(),
		`activating the gift card: ${activated.status()}`,
	).toBeTruthy()
	return { id, serial: String(card.serial), pin: String(body.pin) }
}

/**
 * The card as stored, and the movements written for it.
 *
 * @param id The card's id.
 * @return The card and its ledger.
 */
async function readCard(id: string): Promise<{
	card: Record<string, unknown>
	ledger: Array<Record<string, unknown>>
}> {
	const card = await (await api.get(`${OR}/giftCard/${id}`)).json()
	const list = await (
		await api.get(`${OR}/giftCardTransaction`, {
			params: { giftCardId: id, _limit: '50' },
		})
	).json()
	const ledger = ((list?.results ?? []) as Array<Record<string, unknown>>).filter(
		(t) => t.giftCardId === id,
	)
	return { card, ledger }
}

/**
 * Ring up one line at 0% VAT, so the total equals the price.
 *
 * @param page The page under test.
 * @param amount The price in euros.
 */
async function ringUp(page: Page, amount: number): Promise<void> {
	await gotoAppRoute(page, '/pos/new')
	await dismissSupportDialog(page)
	await page.getByRole('button', { name: /Add line/i }).click()
	const row = page.locator('.pos-form__lines tbody tr').first()
	await row.locator('.pos-line-row__description input').fill('Cadeauverpakking')
	const nums = row.locator('.pos-line-row__num input[type="number"]')
	for (const [input, value] of [
		[nums.nth(0), '1'],
		[nums.nth(1), String(amount)],
	] as const) {
		await input.click()
		await input.fill(value)
		await input.blur()
	}
	await row.locator('.pos-line-row__num').last().getByRole('combobox').click()
	await page
		.locator('li[role="option"], .vs__dropdown-option')
		.filter({ hasText: '0%' })
		.first()
		.click()
	await page.getByTestId('checkout').click()
	await expect(page.getByTestId('pos-payment-total')).toHaveText(euro(amount))
}

/**
 * Add a gift card in the payment dialog.
 *
 * @param page The page under test.
 * @param card The card.
 * @param card.serial Its number.
 * @param card.pin Its PIN.
 */
async function addCard(
	page: Page,
	card: { serial: string; pin: string },
): Promise<void> {
	const dialog = page.getByTestId('pos-payment-dialog')
	await dialog.getByRole('button', { name: 'Add gift card' }).click()
	await dialog.getByLabel('Gift card number').fill(card.serial)
	await dialog.getByLabel('PIN').fill(card.pin)
	await dialog.getByRole('button', { name: 'Add', exact: true }).click()
	await expect(dialog.getByTestId('pos-payment-gift-card')).toContainText(
		`Gift card ${card.serial}`,
	)
}

/**
 * Format euros the way the English-reading admin sees them.
 *
 * @param amount The amount.
 * @return The formatted amount.
 */
function euro(amount: number): string {
	return new Intl.NumberFormat('en', {
		style: 'currency',
		currency: 'EUR',
		minimumFractionDigits: 2,
	}).format(amount)
}

/**
 * Check out and wait for the sale's detail page.
 *
 * @param page The page under test.
 */
async function checkOut(page: Page): Promise<void> {
	const redeemed = page.waitForResponse((r) =>
		r.url().includes('/api/loyalty/gift-card/redeem'),
	)
	await page.getByTestId('payment-confirm').click()
	expect((await redeemed).ok(), 'the gift card was redeemed').toBeTruthy()
	await page.waitForURL(/pos\/[0-9a-f-]{36}/i, { timeout: 30_000 })
	made.push({
		schema: 'posTransaction',
		id: page.url().match(/pos\/([0-9a-f-]{36})/i)![1],
	})
}

test.describe('a gift card pays at the register', () => {
	test.describe.configure({ timeout: 150_000 })

	test.beforeAll(async () => {
		api = await request.newContext({
			baseURL: BASE_URL,
			httpCredentials: ADMIN,
			extraHTTPHeaders: {
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})
	})

	test.afterAll(async () => {
		test.setTimeout(120_000)
		for (const { schema, id } of made.reverse()) {
			await api.delete(`${OR}/${schema}/${id}`)
		}
		await api.dispose()
	})

	// @e2e loyalty-program::full-balance-consumption-req-loy-007-01
	test('a EUR 50 card on a EUR 50 sale is used up and depleted', async ({
		page,
	}) => {
		const card = await giftCard(50)
		await ringUp(page, 50)
		await addCard(page, card)
		const dialog = page.getByTestId('pos-payment-dialog')
		await expect(dialog.getByTestId('pos-payment-gift-card')).toContainText(
			`balance after this sale ${euro(0)}`,
		)
		await expect(dialog.getByTestId('pos-payment-rest')).toContainText(euro(0))
		await checkOut(page)

		const { card: stored, ledger } = await readCard(card.id)
		expect(Number(stored.currentBalance)).toBe(0)
		expect(stored.status).toBe('depleted')
		const debits = ledger.filter((t) =>
			['redeem', 'partial_redeem'].includes(String(t.type)),
		)
		expect(debits).toHaveLength(1)
		expect(debits[0].type).toBe('redeem')
		expect(Math.abs(Number(debits[0].amount))).toBe(50)
		expect(Number(debits[0].balanceAfter)).toBe(0)
	})

	// @e2e loyalty-program::partial-balance-consumption-with-remainder-req-loy-007-02
	test('a EUR 50 card on a EUR 30 sale keeps EUR 20 and stays active', async ({
		page,
	}) => {
		const card = await giftCard(50)
		await ringUp(page, 30)
		await addCard(page, card)
		const dialog = page.getByTestId('pos-payment-dialog')
		await expect(dialog.getByTestId('pos-payment-gift-card')).toContainText(
			`balance after this sale ${euro(20)}`,
		)
		await expect(dialog.getByTestId('pos-payment-note')).toContainText(
			'Payment closes',
		)
		await checkOut(page)

		const { card: stored, ledger } = await readCard(card.id)
		expect(Number(stored.currentBalance)).toBe(20)
		expect(stored.status).toBe('active')
		const debits = ledger.filter((t) =>
			['redeem', 'partial_redeem'].includes(String(t.type)),
		)
		expect(debits).toHaveLength(1)
		expect(debits[0].type).toBe('partial_redeem')
		expect(Math.abs(Number(debits[0].amount))).toBe(30)
		expect(Number(debits[0].balanceAfter)).toBe(20)
	})
})
