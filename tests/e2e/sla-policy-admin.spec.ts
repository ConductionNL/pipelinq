/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * SLA-beleid on the Algemeen tab (change sla-policy-admin, board PqAdmin): the
 * policies in words, an edit that names the change and needs a reason, and the
 * history the server writes. Also guards the half-width column: every Edit
 * button can be clicked, it is not covered by the Feestdagenkalender next to it.
 *
 * @e2e sla-engine-and-escalation::an-admin-keeps-the-sla-policies-on-the-admin-page
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'

const ADMIN = '/index.php/settings/admin/pipelinq'
const POLICIES = '/index.php/apps/pipelinq/api/sla/policies'
const NAME = `E2E SLA ${Date.now() % 100000}`

/**
 * Call the pipelinq API in the page's session.
 *
 * @param page The page.
 * @param method HTTP method.
 * @param url The URL.
 * @param body The JSON body.
 * @return The status.
 */
async function call(
	page: Page,
	method: string,
	url: string,
	body: Record<string, unknown>,
): Promise<number> {
	return await page.evaluate(
		async ({ method, url, body }) => {
			const res = await fetch(url, {
				method,
				headers: {
					'Content-Type': 'application/json',
					requesttoken:
						document
							.querySelector('head[data-requesttoken]')
							?.getAttribute('data-requesttoken') ?? '',
				},
				body: JSON.stringify(body),
			})
			return res.status
		},
		{ method, url, body },
	)
}

test.describe('SLA-beleid on the admin page', () => {
	test.setTimeout(180_000)

	test('lists a policy in words, needs a reason to change it and shows the history', async ({
		page,
	}) => {
		await page.goto(`${ADMIN}#general`)
		const section = page.locator('.sla-policies')
		await expect(section).toBeVisible({ timeout: 30000 })
		test.skip(
			(await section.getByTestId('sla-policies-table').count()) === 0
				&& (await section
					.getByText('The SLA register is not configured yet.')
					.count()) > 0,
			'SLA register not configured on this instance',
		)

		const created = await call(page, 'POST', POLICIES, {
			name: NAME,
			appliesTo: 'request',
			customerTier: '*',
			active: true,
			justification: 'E2E setup',
			targets: [
				{
					kind: 'firstResponse',
					duration: 'PT1H',
					calendar: 'business-hours',
				},
				{
					kind: 'resolution',
					duration: 'PT40H',
					calendar: 'business-hours',
				},
			],
			escalationChain: [
				{
					triggerAt: 0.5,
					notify: 'team-lead',
					channel: 'nextcloud-notification',
				},
				{ triggerAt: 0.8, notify: 'manager', channel: 'email' },
			],
		})
		expect(created, 'creating the policy').toBe(200)

		await page.reload()
		const row = section.getByTestId('sla-policy-row').filter({ hasText: NAME })
		await expect(row).toContainText('1 working hour', { timeout: 30000 })
		await expect(row).toContainText('40 working hours')
		await expect(row).toContainText('team lead at 50%, manager at 80%')

		// The first save reads as created, not as "renamed from {from}".
		const history = section.getByTestId('sla-policy-history')
		await expect(
			history.locator('li').filter({ hasText: NAME }).first(),
		).toContainText(`${NAME}: created`)
		await expect(history).not.toContainText('{from}')

		// Every Edit button is on top once scrolled to: the table scrolls inside its own card, never under the next one.
		const covered = await section.getByTestId('sla-policy-edit').evaluateAll(
			(buttons) =>
				buttons.filter((button) => {
					button.scrollIntoView({ block: 'center' })
					const box = button.getBoundingClientRect()
					return !button.contains(
						document.elementFromPoint(
							box.left + box.width / 2,
							box.top + box.height / 2,
						),
					)
				}).length,
		)
		expect(covered, 'Edit buttons covered by another section').toBe(0)

		await row.getByTestId('sla-policy-edit').click()
		const form = section.getByTestId('sla-policy-form')
		await form
			.locator(
				'input[data-testid=sla-policy-resolution], [data-testid=sla-policy-resolution] input',
			)
			.first()
			.fill('32')
		await expect(form.getByTestId('sla-policy-change')).toHaveText(
			`You are changing ${NAME}: resolution from 40 to 32 working hours.`,
		)

		let sent = 0
		page.on('request', (request) => {
			if (
				request.url().includes('/api/sla/policies')
				&& request.method() === 'PUT'
			) {
				sent++
			}
		})
		await form.getByTestId('sla-policy-save').click()
		await expect(form).toContainText(
			'A reason is required to change the SLA policy',
		)
		expect(sent, 'saved without a reason').toBe(0)

		await form
			.locator(
				'[data-testid=sla-policy-justification]:is(input, textarea), [data-testid=sla-policy-justification] :is(input, textarea)',
			)
			.first()
			.fill('New service standards')
		const saved = page.waitForResponse(
			(response) =>
				response.url().includes('/api/sla/policies')
				&& response.request().method() === 'PUT',
		)
		await form.getByTestId('sla-policy-save').click()
		expect((await saved).status()).toBe(200)

		await expect(row).toContainText('32 working hours')
		await expect(history.locator('li').first()).toContainText(
			`${NAME}: resolution from 40 to 32 working hours`,
		)
		await expect(history.locator('li').first()).toContainText(
			'New service standards',
		)
	})
})
