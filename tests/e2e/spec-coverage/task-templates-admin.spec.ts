/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Taaksjablonen on the admin page (board PqAdmin, Algemeen;
 * task-templates-admin): a template is an OpenRegister record template of
 * pipelinq's crmTask, listed with what it fills in, offered on Plan a
 * callback, and deleted only after a confirmation. Templates the run makes
 * are removed afterwards.
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { gotoAppRoute } from '../helpers/pipelinq.ts'

const TEMPLATES = '/index.php/apps/openregister/api/record-templates'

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

const stamp = Date.now()
const made: string[] = []

/** Keep a public crmTask template through OpenRegister, as the section does. */
async function keepTemplate(
	page: Page,
	name: string,
	values: Record<string, string>,
): Promise<string> {
	const res = await api(page, 'POST', TEMPLATES, {
		name,
		register: 'pipelinq',
		schema: 'crmTask',
		isPublic: true,
		values,
	})
	expect(res.status, res.text).toBeLessThan(300)
	const id = String(res.json?.uuid || res.json?.id || '')
	made.push(id)
	return id
}

test.afterAll(async ({ browser }) => {
	const page = await browser.newPage()
	await gotoAppRoute(page, '/')
	for (const id of made) {
		await api(page, 'DELETE', `${TEMPLATES}/${id}`)
	}
	await page.close()
})

// @e2e callback-management::admin-adds-a-task-template
test('a template added on the admin page is listed with what it fills in', async ({
	page,
}) => {
	const name = `Terugbellen over vergunningsstatus ${stamp}`
	await page.goto('/settings/admin/pipelinq')
	const section = page.locator('.task-templates')
	await expect(section).toBeVisible({ timeout: 20000 })
	await page.getByTestId('task-template-name').fill(name)
	await page.getByTestId('task-template-subject').fill('Status van uw vergunning')
	await page.getByTestId('task-template-submit').click()
	const row = section.locator('tbody tr', { hasText: name })
	await expect(row).toBeVisible({ timeout: 20000 })
	await expect(row).toContainText(/Status van uw vergunning/)
	// The settings page sets white-space: nowrap; the table must still wrap
	// inside its card so Edit and Delete stay on it.
	const overflow = await section.evaluate((el) => {
		const table = el.querySelector('table')
		return table?.parentElement
			? table.scrollWidth - table.parentElement.clientWidth
			: 0
	})
	expect(overflow).toBeLessThanOrEqual(1)

	const list = await api(
		page,
		'GET',
		`${TEMPLATES}?register=pipelinq&schema=crmTask`,
	)
	const kept = (list.json?.results ?? []).find(
		(template: any) => template.name === name,
	)
	expect(kept).toMatchObject({
		register: 'pipelinq',
		schema: 'crmTask',
		isPublic: true,
		values: { subject: 'Status van uw vergunning' },
	})
	made.push(String(kept.uuid || kept.id))
})

// @e2e callback-management::a-template-without-values-is-refused
test('a template that fills in nothing cannot be saved', async ({ page }) => {
	await page.goto('/settings/admin/pipelinq')
	await expect(page.locator('.task-templates')).toBeVisible({ timeout: 20000 })
	await page.getByTestId('task-template-name').fill(`Leeg ${stamp}`)
	await expect(
		page.locator('.task-templates .record-templates__problem'),
	).toContainText(/at least one field|minstens één veld/)
	await expect(page.getByTestId('task-template-submit')).toBeDisabled()
})

// @e2e callback-management::a-term-of-zero-is-refused
test('a term of zero working days is named and not saved', async ({ page }) => {
	await page.goto('/settings/admin/pipelinq')
	const section = page.locator('.task-templates')
	await expect(section).toBeVisible({ timeout: 20000 })
	const name = `Termijn nul ${stamp}`
	await page.getByTestId('task-template-name').fill(name)
	await page.getByTestId('task-template-subject').fill('Terugbellen')
	await page.getByTestId('task-template-term').fill('0')
	await expect(section.locator('.record-templates__problem')).toContainText(
		/The term is a whole number of working days from 1 to 365\.|De termijn is een heel aantal werkdagen van 1 tot 365\./,
	)
	await expect(page.getByTestId('task-template-submit')).toBeDisabled()

	// Nothing was kept under that name.
	const list = await api(
		page,
		'GET',
		`${TEMPLATES}?register=pipelinq&schema=crmTask`,
	)
	expect(
		(list.json?.results ?? []).some((template: any) => template.name === name),
	).toBe(false)
})

// @e2e callback-management::agent-plans-a-callback-from-a-template
test('Plan a callback offers the template and fills the form', async ({ page }) => {
	await gotoAppRoute(page, '/')
	const name = `Terugbellen over een melding ${stamp}`
	await keepTemplate(page, name, { subject: `Melding ${stamp}`, priority: 'high' })

	await gotoAppRoute(page, '/tasks')
	await page
		.getByRole('button', { name: /Plan a callback|Terugbelverzoek plannen/ })
		.click()
	const picker = page.getByTestId('cn-form-dialog-templates')
	await expect(picker).toBeVisible({ timeout: 20000 })
	await picker.locator('input').fill(name)
	// NcSelect splits a long label over two spans for its middle ellipsis, so
	// the option's accessible name is not the template name; its title is.
	await page
		.getByRole('option')
		.filter({ has: page.locator(`[title="${name}"]`) })
		.click()
	await expect(
		page
			.getByRole('dialog')
			.getByLabel(/^(Subject|Onderwerp)/)
			.first(),
	).toHaveValue(`Melding ${stamp}`)
})

// @e2e callback-management::admin-deletes-a-task-template
test('deleting a template asks first', async ({ page }) => {
	await gotoAppRoute(page, '/')
	const name = `Afspraak bevestigen ${stamp}`
	await keepTemplate(page, name, { type: 'callbackRequest', priority: 'low' })

	await page.goto('/settings/admin/pipelinq')
	const row = page.locator('.task-templates tbody tr', { hasText: name })
	await expect(row).toBeVisible({ timeout: 20000 })
	await row.getByRole('button', { name: /Delete|Verwijderen/ }).click()
	// The section asks through the shared AdminDeleteConfirm (role alertdialog).
	await expect(
		page.locator('.task-templates .admin-delete-confirm'),
	).toContainText(name)
	await page.getByTestId('task-template-confirm-delete').click()
	await expect(row).toHaveCount(0)
})

/** Today plus n working days (Monday to Friday), as yyyy-mm-dd in local time. */
function workingDaysAhead(days: number, from = new Date()): string {
	const date = new Date(from.getFullYear(), from.getMonth(), from.getDate())
	let left = days
	while (left > 0) {
		date.setDate(date.getDate() + 1)
		if (date.getDay() !== 0 && date.getDay() !== 6) {
			left -= 1
		}
	}
	const pad = (value: number) => String(value).padStart(2, '0')
	return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`
}

// @e2e callback-management::a-callback-within-two-working-days
// @e2e callback-management::a-template-nobody-used
// @e2e callback-management::a-template-in-use
// @e2e callback-management::template-usage-statistics
test('a template term fills the deadline, and the task it starts is counted', async ({
	page,
}) => {
	await gotoAppRoute(page, '/')
	const name = `Terugbellen binnen termijn ${stamp}`
	const subject = `Termijn ${stamp}`
	await keepTemplate(page, name, { subject, deadline: '@today+2wd' })
	const list = await api(
		page,
		'GET',
		`${TEMPLATES}?register=pipelinq&schema=crmTask`,
	)
	// The create dialog records the template's numeric id, not its uuid.
	const id = String(
		(list.json?.results ?? []).find((template: any) => template.name === name)
			?.id ?? '',
	)
	expect(id).not.toBe('')

	await page.goto('/settings/admin/pipelinq')
	const before = page.locator('.task-templates tbody tr', { hasText: name })
	await expect(before).toContainText(
		/0 times, still needed\?|0 keer, nog nodig\?/,
		{ timeout: 20000 },
	)
	// The column says over which period it counts.
	await expect(page.locator('.task-templates thead')).toContainText(
		/Used, 30 days|Gebruikt, 30 dagen/,
	)

	await gotoAppRoute(page, '/tasks')
	await page
		.getByRole('button', { name: /Plan a callback|Terugbelverzoek plannen/ })
		.click()
	const picker = page.getByTestId('cn-form-dialog-templates')
	await expect(picker).toBeVisible({ timeout: 20000 })
	await picker.locator('input').fill(name)
	await page
		.getByRole('option')
		.filter({ has: page.locator(`[title="${name}"]`) })
		.click()
	const dialog = page.getByRole('dialog')
	await expect(dialog.getByLabel(/^(Subject|Onderwerp)/).first()).toHaveValue(
		subject,
	)
	const deadline = dialog.getByLabel(/^(Deadline)/).first()
	await expect(deadline).toHaveValue(new RegExp(`^${workingDaysAhead(2)}`))

	await dialog
		.getByRole('button', { name: /^(Create|Save|Aanmaken|Opslaan|Plan)/ })
		.last()
		.click()
	await expect(dialog).toHaveCount(0, { timeout: 20000 })
	const tasks = await api(
		page,
		'GET',
		`/index.php/apps/openregister/api/objects/pipelinq/crmTask?recordTemplate=${id}&_limit=5`,
	)
	const task = (tasks.json?.results ?? []).find(
		(row: any) => row.subject === subject,
	)
	expect(task, tasks.text).toBeTruthy()
	expect(String(task.recordTemplate)).toBe(id)
	expect(String(task.deadline)).toMatch(new RegExp(`^${workingDaysAhead(2)}`))

	await page.goto('/settings/admin/pipelinq')
	const after = page.locator('.task-templates tbody tr', { hasText: name })
	await expect(after).toContainText(/\b1 (time|keer)(?!s)/, { timeout: 20000 })

	const uuid = String(task['@self']?.id || task.id || task.uuid || '')
	if (uuid) {
		await api(
			page,
			'DELETE',
			`/index.php/apps/openregister/api/objects/pipelinq/crmTask/${uuid}`,
		)
	}
})

// @e2e callback-management::manage-task-templates
test('an admin adds a template, edits it, agents get the edited one, and a deleted one is no longer offered', async ({
	page,
}) => {
	const name = `Terugbellen over bezwaar ${stamp}`
	await page.goto('/settings/admin/pipelinq')
	const section = page.locator('.task-templates')
	await expect(section).toBeVisible({ timeout: 20000 })
	await page.getByTestId('task-template-name').fill(name)
	await page.getByTestId('task-template-subject').fill(`Bezwaar ${stamp}`)
	await page.getByTestId('task-template-term').fill('3')
	await page.getByTestId('task-template-submit').click()
	const row = section.locator('tbody tr', { hasText: name })
	await expect(row).toBeVisible({ timeout: 20000 })
	const list = await api(
		page,
		'GET',
		`${TEMPLATES}?register=pipelinq&schema=crmTask`,
	)
	const kept = (list.json?.results ?? []).find(
		(template: any) => template.name === name,
	)
	expect(kept, list.text).toBeTruthy()
	made.push(String(kept.uuid || kept.id))

	// Edit: the form takes the template back, a new subject is saved over it.
	await row.getByRole('button', { name: /^(Edit|Bewerken)$/ }).click()
	await expect(page.getByTestId('task-template-name')).toHaveValue(name)
	await expect(page.getByTestId('task-template-subject')).toHaveValue(
		`Bezwaar ${stamp}`,
	)
	await page
		.getByTestId('task-template-subject')
		.fill(`Bezwaar tegen besluit ${stamp}`)
	await page.getByTestId('task-template-submit').click()
	await expect(row).toContainText(`Bezwaar tegen besluit ${stamp}`, {
		timeout: 20000,
	})
	await expect(section.locator('tbody tr', { hasText: name })).toHaveCount(1)

	// An agent planning a callback gets the edited values.
	await gotoAppRoute(page, '/tasks')
	await page
		.getByRole('button', { name: /Plan a callback|Terugbelverzoek plannen/ })
		.click()
	const picker = page.getByTestId('cn-form-dialog-templates')
	await expect(picker).toBeVisible({ timeout: 20000 })
	await picker.locator('input').fill(name)
	await page
		.getByRole('option')
		.filter({ has: page.locator(`[title="${name}"]`) })
		.click()
	await expect(
		page
			.getByRole('dialog')
			.getByLabel(/^(Subject|Onderwerp)/)
			.first(),
	).toHaveValue(`Bezwaar tegen besluit ${stamp}`)
	await page.keyboard.press('Escape')

	// Deleted on the admin page, the template is no longer offered.
	await page.goto('/settings/admin/pipelinq')
	const again = page.locator('.task-templates tbody tr', { hasText: name })
	await expect(again).toBeVisible({ timeout: 20000 })
	await again.getByRole('button', { name: /^(Delete|Verwijderen)$/ }).click()
	await page.getByTestId('task-template-confirm-delete').click()
	await expect(again).toHaveCount(0, { timeout: 20000 })
	await gotoAppRoute(page, '/tasks')
	await page
		.getByRole('button', { name: /Plan a callback|Terugbelverzoek plannen/ })
		.click()
	await expect(picker).toBeVisible({ timeout: 20000 })
	await picker.locator('input').fill(name)
	await expect(
		page.getByRole('option').filter({ has: page.locator(`[title="${name}"]`) }),
	).toHaveCount(0)
})

// @e2e callback-management::use-a-template-for-common-callback
test('a template fills subject, priority, group and deadline, and the agent can change any of them', async ({
	page,
}) => {
	await gotoAppRoute(page, '/')
	const name = `Terugbellen over de status van een aanvraag ${stamp}`
	const subject = `Vergunningsstatus ${stamp}`
	await keepTemplate(page, name, {
		type: 'callbackRequest',
		subject,
		priority: 'normal',
		assigneeGroupId: 'admin',
		deadline: '@today+2wd',
	})
	const list = await api(
		page,
		'GET',
		`${TEMPLATES}?register=pipelinq&schema=crmTask`,
	)
	const kept = (list.json?.results ?? []).find(
		(template: any) => template.name === name,
	)
	// The template is an OpenRegister record template of pipelinq's crmTask.
	expect(kept).toMatchObject({ register: 'pipelinq', schema: 'crmTask' })
	const id = String(kept?.id ?? '')

	await gotoAppRoute(page, '/tasks')
	await page
		.getByRole('button', { name: /Plan a callback|Terugbelverzoek plannen/ })
		.click()
	const picker = page.getByTestId('cn-form-dialog-templates')
	await expect(picker).toBeVisible({ timeout: 20000 })
	await picker.locator('input').fill(name)
	await page
		.getByRole('option')
		.filter({ has: page.locator(`[title="${name}"]`) })
		.click()
	const dialog = page.getByRole('dialog')
	const subjectField = dialog.getByLabel(/^(Subject|Onderwerp)/).first()
	await expect(subjectField).toHaveValue(subject)
	await expect(dialog.getByLabel(/^(Deadline)/).first()).toHaveValue(
		new RegExp(`^${workingDaysAhead(2)}`),
	)
	// A select shows its choice beside its search box, inside the select.
	const chosen = (key: string) =>
		dialog
			.locator(`#cn-form-${key}`)
			.locator('xpath=ancestor::div[contains(@class, "v-select")][1]')
	await expect(chosen('priority')).toContainText(/Normal|Normaal/)
	await expect(chosen('assigneeGroupId')).toContainText(/admin/)

	// The agent overrides the subject; the rest stays as the template filled it.
	const own = `Vergunningsstatus dakkapel ${stamp}`
	await subjectField.fill(own)
	await dialog.getByRole('button', { name: /^(Create|Aanmaken)$/ }).click()
	await expect(dialog).toHaveCount(0, { timeout: 20000 })
	const tasks = await api(
		page,
		'GET',
		`/index.php/apps/openregister/api/objects/pipelinq/crmTask?subject=${encodeURIComponent(own)}&_limit=5`,
	)
	const task = (tasks.json?.results ?? []).find((row: any) => row.subject === own)
	expect(task, tasks.text).toBeTruthy()
	expect(task.priority).toBe('normal')
	expect(task.assigneeGroupId).toBe('admin')
	expect(task.type).toBe('callbackRequest')
	expect(String(task.deadline)).toMatch(new RegExp(`^${workingDaysAhead(2)}`))
	expect(String(task.recordTemplate)).toBe(id)
})
