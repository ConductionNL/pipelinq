/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The roles on a lead: the "Contacts and their role" card on the lead page
 * lists the contacts with the role each plays, the decision maker before the
 * gatekeeper whatever order they were stored in, and "Add contact role"
 * stores a relationship from the lead (fromType lead) that the card then
 * lists in its place.
 *
 * The lead, the contacts and the two stored roles are seeded through
 * OpenRegister's object API with a run tag in every name, and removed
 * afterwards.
 *
 * @spec openspec/specs/lead-management/spec.md
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import { resolveBaseUrl } from './base-url.ts'
import { gotoAppRoute } from './helpers/pipelinq.ts'

const BASE_URL = resolveBaseUrl()
const RUN = `e2ecr${Date.now().toString(36)}`
const OR = '/index.php/apps/openregister/api/objects/pipelinq'
const ADMIN = {
	username: process.env.ADMIN_USER ?? process.env.NC_ADMIN_USER ?? 'admin',
	password: process.env.ADMIN_PASSWORD ?? process.env.NC_ADMIN_PASS ?? 'admin',
}

let api: APIRequestContext
const made: Array<{ schema: string; id: string }> = []

/**
 * Create one object and remember it for removal.
 *
 * @param schema The schema slug.
 * @param data The object.
 * @return The new id.
 */
async function seed(schema: string, data: Record<string, unknown>): Promise<string> {
	const response = await api.post(`${OR}/${schema}`, { data })
	expect(
		response.ok(),
		`seeding a ${schema}: ${response.status()} ${(await response.text()).slice(0, 300)}`,
	).toBeTruthy()
	const body = await response.json()
	const id = String(body.id ?? body['@self']?.id)
	made.push({ schema, id })
	return id
}

/**
 * The CRM role relationships stored from one lead.
 *
 * @param leadId The lead.
 * @return The relationships.
 */
async function rolesOf(leadId: string): Promise<Array<Record<string, unknown>>> {
	const response = await api.get(`${OR}/relationship`, {
		params: { fromContact: leadId, category: 'CRM Rol', _limit: '50' },
	})
	expect(response.ok(), `reading the roles: ${response.status()}`).toBeTruthy()
	return (await response.json()).results ?? []
}

test.describe('the roles on a lead', () => {
	test.describe.configure({ timeout: 120_000 })

	let leadId = ''
	const contacts: Record<string, string> = {}

	test.beforeAll(async () => {
		api = await request.newContext({
			baseURL: BASE_URL,
			httpCredentials: ADMIN,
			extraHTTPHeaders: {
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})
		const response = await api.get(`${OR}/pipeline`, {
			params: { _limit: '50' },
		})
		expect(
			response.ok(),
			`reading the pipelines: ${response.status()}`,
		).toBeTruthy()
		const pipeline = ((await response.json()).results ?? []).find(
			(p: { stages?: unknown[] }) => (p.stages ?? []).length > 0,
		)
		expect(pipeline, 'the instance has a pipeline with stages').toBeTruthy()
		const stage = pipeline.stages[0]

		leadId = await seed('lead', {
			title: `${RUN} Woonportaal voor huurders`,
			pipeline: String(pipeline.id),
			stage: String(stage.name ?? stage.title),
			stageOrder: 0,
			status: 'open',
		})
		contacts.Hendriks = await seed('contact', {
			name: `${RUN} M. Hendriks`,
			contactsUid: `${RUN}-hendriks`,
		})
		contacts.Lam = await seed('contact', {
			name: `${RUN} Peter Lam`,
			contactsUid: `${RUN}-lam`,
		})
		contacts.Visser = await seed('contact', {
			name: `${RUN} Sanne Visser`,
			contactsUid: `${RUN}-visser`,
		})

		// The gatekeeper is stored first, so the order on screen is the role order, not the save order.
		for (const [contact, type] of [
			[contacts.Lam, 'gatekeeper'],
			[contacts.Hendriks, 'beslisser'],
		]) {
			await seed('relationship', {
				fromContact: leadId,
				toContact: contact,
				fromType: 'lead',
				toType: 'contact',
				type,
				inverseType: type,
				category: 'CRM Rol',
				strength: 'medium',
			})
		}
	})

	test.afterAll(async () => {
		// Removing a handful of objects outlasts the default 30 s hook budget on PostgreSQL.
		test.setTimeout(180_000)
		// The role added through the dialog is found from the lead.
		if (leadId) {
			for (const role of await rolesOf(leadId)) {
				const id = String(role.id ?? (role['@self'] as { id?: string })?.id)
				if (!made.some((m) => m.id === id)) {
					made.push({ schema: 'relationship', id })
				}
			}
		}
		for (const schema of ['relationship', 'lead', 'contact']) {
			for (const item of made.filter((m) => m.schema === schema)) {
				await api.delete(`${OR}/${schema}/${item.id}`)
			}
		}
		await api.dispose()
	})

	/*
	 * @e2e lead-management::the-roles-on-a-lead
	 */
	test('the card lists the decision maker before the gatekeeper, and Add contact role stores a role from the lead', async ({
		page,
	}) => {
		await gotoAppRoute(page, `/leads/${leadId}`)
		await expect(page.getByTestId('cn-detail-page')).toBeVisible({
			timeout: 30_000,
		})

		const card = page.getByTestId('cn-tabs-widget-stack-lead-contacts')
		await expect(card).toBeVisible({ timeout: 20_000 })
		const rows = card.locator('tbody tr')
		await expect(rows).toHaveCount(2, { timeout: 20_000 })
		await expect(rows.nth(0)).toContainText(`${RUN} M. Hendriks`)
		await expect(rows.nth(0)).toContainText('Decision maker')
		await expect(rows.nth(1)).toContainText(`${RUN} Peter Lam`)
		await expect(rows.nth(1)).toContainText('Gatekeeper')

		await card.getByRole('button', { name: 'Add contact role' }).click()
		const dialog = page
			.getByRole('dialog')
			.filter({ hasText: 'Add contact role' })
		await expect(dialog).toBeVisible({ timeout: 15_000 })
		const add = dialog.getByRole('button', { name: 'Add', exact: true })
		await expect(add).toBeDisabled()

		const contactInput = dialog.locator('#add-contact-role-contact input')
		await contactInput.click()
		await contactInput.fill(`${RUN} Sanne`)
		// The picker highlights the typed part, which splits the option's text: match on the surname.
		const option = page.getByRole('option').filter({ hasText: 'Visser' })
		await expect(option).toBeVisible({ timeout: 20_000 })
		await option.click()

		const roleInput = dialog.locator('#add-contact-role-type input')
		await roleInput.click()
		await page.getByRole('option', { name: 'Champion', exact: true }).click()
		await expect(add).toBeEnabled()
		await add.click()
		await expect(dialog).toBeHidden({ timeout: 20_000 })

		// The card lists the new role in its place: decision maker, champion, gatekeeper.
		await expect(rows).toHaveCount(3, { timeout: 20_000 })
		await expect(rows.nth(0)).toContainText('Decision maker')
		await expect(rows.nth(1)).toContainText(`${RUN} Sanne Visser`)
		await expect(rows.nth(1)).toContainText('Champion')
		await expect(rows.nth(2)).toContainText('Gatekeeper')

		// What was stored is a relationship from the lead to the contact.
		const stored = (await rolesOf(leadId)).find(
			(r) => r.toContact === contacts.Visser,
		)
		expect(stored, 'the new role is stored').toBeTruthy()
		expect(stored?.fromType).toBe('lead')
		expect(stored?.toType).toBe('contact')
		expect(stored?.type).toBe('kampioen')
	})
})
