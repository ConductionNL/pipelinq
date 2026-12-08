/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Eigen klantvelden on the admin page (board PqAdmin, Algemeen;
 * custom-client-fields-admin): a field lands in the client schema, a taken
 * key is refused, and deleting names how many clients lose their value.
 * Fields and clients the run makes are removed afterwards.
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { gotoAppRoute } from '../helpers/pipelinq.ts'

const OR = '/index.php/apps/openregister/api/objects/pipelinq'
const FIELDS = '/index.php/apps/pipelinq/api/settings/client-fields'

/** One JSON call issued from inside the logged-in page. */
async function api(
	page: Page,
	method: string,
	path: string,
	body?: unknown,
): Promise<{ status: number; json: any; text: string }> {
	return await page.evaluate(
		async ({ method, path, body }) => {
			const res = await fetch(path, {
				method,
				headers: {
					'Content-Type': 'application/json',
					requesttoken: (window as any).OC?.requestToken || '',
					'OCS-APIREQUEST': 'true',
				},
				body: body === undefined ? undefined : JSON.stringify(body),
			})
			const text = await res.text()
			let json: any = null
			try {
				json = text ? JSON.parse(text) : null
			} catch {
				/* not JSON */
			}
			return { status: res.status, json, text: text.slice(0, 600) }
		},
		{ method, path, body },
	)
}

/** Read the id off an OpenRegister object. */
function idOf(row: any): string {
	return String(row?.id || row?.['@self']?.id || row?.uuid || '')
}

const stamp = Date.now()
const keys: string[] = []
const clients: string[] = []

test.afterAll(async ({ browser }) => {
	const page = await browser.newPage()
	await gotoAppRoute(page, '/')
	for (const key of keys) {
		await api(page, 'DELETE', `${FIELDS}/${key}`)
	}
	for (const id of clients) {
		await api(page, 'DELETE', `${OR}/client/${id}`)
	}
	await page.close()
})

// @e2e client-management::admin-adds-a-text-field
test('a text field lands in the client schema and on the admin page', async ({ page }) => {
	await gotoAppRoute(page, '/')
	const label = `Contractnummer ${stamp}`
	const made = await api(page, 'POST', FIELDS, { label, type: 'text', maxLength: 50 })
	expect(made.status, made.text).toBe(201)
	keys.push(made.json.key)

	const schema = await api(page, 'GET', `/index.php/apps/openregister/api/schemas?slug=client&_limit=1`)
	const properties = schema.json?.results?.[0]?.properties ?? {}
	expect(properties[made.json.key]).toMatchObject({ type: 'string', title: label, maxLength: 50 })

	await page.goto('/settings/admin/pipelinq')
	const section = page.locator('.client-fields')
	await expect(section).toBeVisible({ timeout: 20000 })
	await expect(section.locator('tbody tr', { hasText: label })).toContainText(/50/)
})

// @e2e client-management::admin-adds-a-choice
test('a choice is facetable', async ({ page }) => {
	await gotoAppRoute(page, '/')
	const made = await api(page, 'POST', FIELDS, { label: `Accountniveau ${stamp}`, type: 'choice', options: 'Brons, Zilver, Goud, Platina' })
	expect(made.status, made.text).toBe(201)
	keys.push(made.json.key)
	expect(made.json.options).toEqual(['Brons', 'Zilver', 'Goud', 'Platina'])
})

// @e2e client-management::a-key-the-schema-already-uses-is-refused
test('a key the client schema already uses is refused', async ({ page }) => {
	await gotoAppRoute(page, '/')
	const res = await api(page, 'POST', FIELDS, { label: 'Email', type: 'text' })
	expect(res.status, res.text).toBe(409)
	expect(res.json?.error).toBe('The client schema already has a field with this name.')
})

// @e2e client-management::delete-a-field-with-values
test('deleting names how many clients lose their value', async ({ page }) => {
	await gotoAppRoute(page, '/')
	const label = `Oud ID ${stamp}`
	const made = await api(page, 'POST', FIELDS, { label, type: 'text' })
	expect(made.status, made.text).toBe(201)
	const key = made.json.key

	for (let i = 0; i < 2; i++) {
		const client = await api(page, 'POST', `${OR}/client`, { name: `Custom field client ${stamp} ${i}`, type: 'organization', [key]: `L-${i}` })
		expect(client.status, client.text).toBeLessThan(300)
		clients.push(idOf(client.json))
	}

	const usage = await api(page, 'GET', `${FIELDS}/${key}/usage`)
	expect(usage.json?.count).toBe(2)

	await page.goto('/settings/admin/pipelinq')
	const row = page.locator('.client-fields tbody tr', { hasText: label })
	await expect(row).toBeVisible({ timeout: 20000 })
	await row.getByRole('button', { name: /Delete|Verwijderen/ }).click()
	await expect(page.locator('.client-fields__confirm')).toContainText(/2 (clients have a value|klanten hebben hier een waarde)/)
	await page.getByTestId('client-field-confirm-delete').click()
	await expect(row).toHaveCount(0)
})
