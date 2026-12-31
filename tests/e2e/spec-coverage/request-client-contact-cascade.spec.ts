/*!
 * SPDX-FileCopyrightText: 2026 Pipelinq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The request form carries the same client-create and contact cascade as the
 * lead form, reached from Customer Support rather than a sales dashboard.
 *
 * The lead side is covered by lead-client-contact-cascade.spec.ts. This exists
 * because the two forms are separate components that happen to share a
 * pattern: a change applied to one and not the other would leave this half
 * broken with every lead-side test still green, which is exactly how the
 * pipeline-select defect survived — it was in BOTH forms and only one was ever
 * looked at.
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { dismissSupportDialog, dismissWalkthrough } from '../helpers/pipelinq.ts'

/** Open the New Request dialog from the Customer Support header action. */
async function openNewRequestDialog(page: Page) {
	await page.goto('/apps/pipelinq/werkplek')
	await dismissWalkthrough(page)
	await dismissSupportDialog(page)

	const button = page.locator('[data-testid="cn-action-new-request"]')
	await expect(
		button,
		'New Request must be offered on Customer Support',
	).toBeVisible({ timeout: 20000 })
	await button.click()

	const dialog = page.locator('[data-testid="request-create-dialog"]')
	await expect(dialog).toBeVisible({ timeout: 15000 })
	return dialog
}

// Customer Support is a heavy page: a queue filter, two object lists, the
// interaction form, a knowledge-base search and a client-cases list all load
// before the header action is usable. Reaching it, opening the dialog and then
// driving two debounced pickers does not reliably fit the default 30s.
//
// This applies to EVERY test in the file, not one of them. The first run
// flaked on the cascade test and a repeat run flaked on the other — same
// ceiling, different victim — so widening only the one that happened to fail
// would have just moved the flake.
test.beforeEach(() => {
	test.slow()
})

/** The search input inside one of the form's pickers. */
function pickerInput(dialog: ReturnType<Page['locator']>, testid: string) {
	return dialog.locator(`[data-testid="${testid}"] input`).first()
}

// Board PqNewRequest: the client is a server search ("Search by name") with
// Look up in the BRP / KVK and New client beside it, so a name that is not
// found is created through New client, not through an option in the list.
// Contact sits under More details and stays disabled until a client is set.

/**
 * The client search box of the dialog. Found by its placeholder: the disabled
 * contact picker under More details also answers to the name "Client".
 */
function clientSearch(dialog: ReturnType<Page['locator']>) {
	return dialog.getByPlaceholder('Search by name')
}

// @e2e openspec/specs/lead-management/spec.md#requirement-linked-party-selection-on-the-create-form-mvp
test('the request client search finds a client and offers New client for a name it does not know', async ({
	page,
}) => {
	const dialog = await openNewRequestDialog(page)
	const search = clientSearch(dialog)
	await search.click()
	await search.pressSequentially('Bakkerij')
	await expect(
		page.getByRole('option').filter({ hasText: 'Bakkerij' }).first(),
		'the server search must find the seeded client',
	).toBeVisible({ timeout: 15000 })

	await search.fill('')
	await search.pressSequentially('Zzz Onbekend Bedrijf')
	await expect(page.getByText('No results').first()).toBeVisible({
		timeout: 15000,
	})

	await dialog.getByRole('button', { name: 'New client' }).click()
	await expect(
		page.locator('[data-testid="client-create-dialog"]'),
		'a name that is not found is created through New client',
	).toBeVisible({ timeout: 15000 })
})

// @e2e openspec/specs/lead-management/spec.md#requirement-linked-party-selection-on-the-create-form-mvp
test('the request contact picker unlocks and scopes to the chosen client', async ({
	page,
}) => {
	const dialog = await openNewRequestDialog(page)
	await dialog.getByRole('button', { name: 'More details' }).click()
	const contactField = dialog.locator('[data-testid="request-form-contact"]')
	await expect(contactField).toBeVisible({ timeout: 10000 })

	await expect(
		contactField.locator('.vs--disabled'),
		'contact must be disabled until a client is chosen',
	).toHaveCount(1, { timeout: 10000 })

	const search = clientSearch(dialog)
	await search.click()
	await search.pressSequentially('Bakkerij')
	const match = page.getByRole('option').filter({ hasText: 'Bakkerij' }).first()
	await expect(match).toBeVisible({ timeout: 15000 })
	await match.click()

	await expect(
		contactField.locator('.vs--disabled'),
		'choosing a client must enable the contact picker',
	).toHaveCount(0, { timeout: 10000 })

	await pickerInput(dialog, 'request-form-contact').click()
	const options = page.locator('.vs__dropdown-menu li')
	await expect(options.first()).toBeVisible({ timeout: 10000 })

	const shown = (await options.allTextContents()).map((t) => t.trim())
	const real = shown.filter((t) => !/^Create/i.test(t) && t !== 'No results')
	expect(
		real.length,
		`the contact list must be scoped to the chosen client; saw ${JSON.stringify(shown)}`,
	).toBeLessThanOrEqual(3)
})
