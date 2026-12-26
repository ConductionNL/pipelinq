/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A contact person created with only a name and the client it works for:
 * it is saved, linked to that client, and every optional field stays empty.
 *
 *   @e2e client-management::create-a-contact-person-with-minimal-fields
 *
 * The client is made through OpenRegister's object API; the contact person is
 * made on the page and read back from the API. Both are removed afterwards.
 *
 * @spec openspec/specs/client-management/spec.md
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import { resolveBaseUrl } from './base-url.ts'
import { gotoAppRoute } from './helpers/pipelinq.ts'

const BASE_URL = resolveBaseUrl()
const RUN = Date.now().toString(36)
const OR = '/index.php/apps/openregister/api/objects/pipelinq'
const ADMIN = {
	username: process.env.ADMIN_USER ?? process.env.NC_ADMIN_USER ?? 'admin',
	password: process.env.ADMIN_PASSWORD ?? process.env.NC_ADMIN_PASS ?? 'admin',
}

let api: APIRequestContext
const made: Array<{ schema: string; id: string }> = []

/**
 * The objects of a schema whose field holds exactly this value.
 *
 * @param schema The schema slug.
 * @param field The field.
 * @param value The value.
 * @return The matching objects.
 */
async function find(
	schema: string,
	field: string,
	value: string,
): Promise<Array<Record<string, unknown>>> {
	const response = await api.get(`${OR}/${schema}`, {
		params: { [field]: value, _limit: '20' },
	})
	expect(response.ok(), `reading ${schema}: ${response.status()}`).toBeTruthy()
	return (
		((await response.json()).results ?? []) as Array<Record<string, unknown>>
	).filter((row) => row[field] === value)
}

/**
 * The id of an object as the API returns it.
 *
 * @param row The object.
 * @return Its id.
 */
function idOf(row: Record<string, unknown>): string {
	return String(
		row.id
			?? (row['@self'] as Record<string, unknown> | undefined)?.id
			?? row.uuid,
	)
}

test.describe('a contact person with only a name and a client', () => {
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
		for (const { schema, id } of made.reverse()) {
			await api.delete(`${OR}/${schema}/${id}`).catch(() => undefined)
		}
		await api.dispose()
	})

	test('is created, linked to the client, with every optional field empty', async ({
		page,
	}) => {
		test.setTimeout(150_000)
		const clientName = `${RUN} Acme B.V.`
		const response = await api.post(`${OR}/client`, {
			data: {
				name: clientName,
				type: 'organization',
				contactsUid: `e2e-cpm-${RUN}`,
			},
		})
		expect(
			response.ok(),
			`creating the client: ${response.status()}`,
		).toBeTruthy()
		const clientId = idOf(await response.json())
		made.push({ schema: 'client', id: clientId })

		const name = `Petra Jansen ${RUN}`
		await gotoAppRoute(page, '/contacts')
		await page.getByRole('button', { name: 'Add Contact' }).click()
		const dialog = page.getByRole('dialog', { name: 'Create Contact' })
		await expect(
			dialog.getByRole('textbox', { name: 'Name', exact: true }),
		).toBeVisible({ timeout: 30_000 })
		await dialog.getByRole('textbox', { name: 'Name', exact: true }).fill(name)
		const picker = dialog.getByRole('combobox', { name: /^Client/ })
		await picker.click()
		await picker.fill(clientName)
		await page
			.getByRole('option')
			.filter({ hasText: clientName })
			.first()
			.click()

		const create = dialog.getByRole('button', { name: 'Create', exact: true })
		await expect(create).toBeEnabled()
		await create.click()
		await expect(dialog).toHaveCount(0, { timeout: 30_000 })

		await expect
			.poll(async () => (await find('contact', 'name', name)).length, {
				timeout: 20_000,
			})
			.toBe(1)
		const [contact] = await find('contact', 'name', name)
		made.unshift({ schema: 'contact', id: idOf(contact) })
		expect(String(contact.client ?? ''), 'linked to the client').toContain(
			clientId,
		)
		for (const field of ['email', 'phone', 'telephone', 'role', 'jobTitle']) {
			expect(contact[field] ?? null, `${field} stays empty`).toBeFalsy()
		}
	})
})
