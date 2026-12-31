/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * pipelinq's dialogs on the nextcloud-vue dialog shell (CnDialog): one form
 * dialog and one confirm dialog, both on the Saved replies index. The shell
 * draws the title in its own header with the close button on that line,
 * labels the dialog by the title alone, and puts Cancel before the primary at
 * the end of the footer; the delete confirm's primary carries the error fill.
 *
 * The reply is made through the form itself, with a stamp in its title, and
 * deleted through the confirm, so the spec leaves nothing behind.
 */

import type { Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { gotoAppRoute } from './helpers/pipelinq.ts'

const TITLE = `Dialog shell reply ${Date.now()}`

/**
 * The open dialog, waited for.
 *
 * @param page The page.
 * @return The dialog.
 */
async function openDialog(page: Page): Promise<Locator> {
	const dialog = page.getByRole('dialog').last()
	await expect(dialog).toBeVisible({ timeout: 20_000 })
	return dialog
}

/**
 * Assert the shell's header on an open dialog.
 *
 * @param dialog The dialog.
 * @param title  The title the dialog shows.
 * @return Resolves once checked.
 */
async function expectShell(dialog: Locator, title: string): Promise<void> {
	const heading = dialog.getByTestId('cn-dialog-title')
	await expect(heading).toHaveText(title)
	await expect(dialog).toHaveAccessibleName(title)
	await expect(dialog.getByTestId('cn-dialog-header')).toHaveCount(1)

	const close = dialog.locator('.cn-dialog-header__close')
	const titleBox = await heading.boundingBox()
	const closeBox = await close.boundingBox()
	expect(titleBox && closeBox).toBeTruthy()
	const titleMiddle = titleBox!.y + titleBox!.height / 2
	expect(closeBox!.y).toBeLessThan(titleMiddle)
	expect(closeBox!.y + closeBox!.height).toBeGreaterThan(titleMiddle)
	expect(closeBox!.x).toBeGreaterThan(titleBox!.x + titleBox!.width)
}

/**
 * The first and the last footer button, by label: Cancel and the primary.
 * A form dialog may show a hint between them naming the fields still empty.
 *
 * @param dialog The dialog.
 * @return Their labels.
 */
async function footerEnd(dialog: Locator): Promise<string[]> {
	const labels = await dialog.locator('.dialog__actions button').allInnerTexts()
	const shown = labels.map((label) => label.trim()).filter((label) => label !== '')
	return [shown[0], shown[shown.length - 1]]
}

test.describe('dialog shell: a form dialog and a confirm dialog in pipelinq', () => {
	test('the create form and the delete confirm are drawn by the shell', async ({
		page,
	}) => {
		test.setTimeout(120_000)
		await gotoAppRoute(page, '/saved-replies')

		// Form dialog: a new saved reply.
		await page.getByRole('button', { name: 'Add Saved reply' }).click()
		let dialog = await openDialog(page)
		await expectShell(dialog, 'Create Saved reply')
		expect(await footerEnd(dialog)).toEqual(['Cancel', 'Create'])
		await dialog.getByLabel('Title').first().fill(TITLE)
		await dialog
			.getByLabel('Text')
			.first()
			.fill('We are open on weekdays from 8:30 to 17:00.')
		await dialog
			.locator('.dialog__actions button')
			.filter({ hasText: 'Create' })
			.click()
		await expect(dialog).toBeHidden({ timeout: 20_000 })
		const row = page.locator('tbody tr').filter({ hasText: TITLE })
		await expect(row).toHaveCount(1, { timeout: 20_000 })

		// Confirm dialog: delete it.
		await row.getByRole('button', { name: `Actions for ${TITLE}` }).click()
		await page.getByRole('menuitem', { name: 'Delete' }).click()
		dialog = await openDialog(page)
		await expectShell(dialog, 'Delete item')
		await expect(dialog).toContainText(
			`Are you sure you want to permanently delete ${TITLE}?`,
		)
		expect(await footerEnd(dialog)).toEqual(['Cancel', 'Delete'])
		const confirm = dialog
			.locator('.dialog__actions button')
			.filter({ hasText: 'Delete' })
		await expect(confirm).toHaveClass(/button-vue--(error|danger)/)
		await confirm.click()
		await expect(row).toHaveCount(0, { timeout: 20_000 })
	})
})
