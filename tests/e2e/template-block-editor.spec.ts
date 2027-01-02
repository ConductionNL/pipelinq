/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A blocks template survives a save: the blocks come back in the order they
 * were saved, with their content (marketing-block-editor task 2.2).
 *
 *   @e2e mail-block-editor::a-marketer-builds-a-newsletter-without-html
 *   @e2e mail-block-editor::the-preview-follows-an-edit
 *
 * `mail-block-editor.spec.ts` covers the keyboard move and the HTML template.
 * This one covers the round trip: a heading, a text, a button and the articles
 * block are created, saved, and read back after reopening, in that order, and
 * the preview shows the button label.
 *
 * Written from the change's scenarios; not yet run (it needs a seeded instance).
 *
 * @spec openspec/changes/marketing-block-editor/specs/mail-block-editor/spec.md#requirement-a-marketer-builds-an-email-template-from-blocks-req-mbe-001
 */

import type { Locator } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { gotoAppRoute } from './helpers/pipelinq.ts'

const STAMP = Date.now().toString(36)
const NAME = `E2E round trip ${STAMP}`
/**
 * The block types in the editor, top to bottom. The editor is nextcloud-vue
 * CnBlockListEditor: each block's row starts with a button named after its
 * type ("Heading", "Text", ...), which opens its properties.
 *
 * @param editor The block editor.
 * @return The types, lower case.
 */
async function blockOrder(editor: Locator): Promise<string[]> {
	const names = await editor
		.getByRole('list', { name: 'Blocks' })
		.getByTestId('cn-block-list-toggle')
		.allTextContents()
	return names.map((name) => name.trim().toLowerCase())
}

/**
 * Open a block's properties unless they are open already.
 *
 * @param editor The block editor.
 * @param type The block's visible type, e.g. "Heading".
 */
async function openBlock(editor: Locator, type: string): Promise<void> {
	const toggle = editor
		.getByRole('list', { name: 'Blocks' })
		.getByRole('button', { name: type, exact: true })
		.last()
	if ((await toggle.getAttribute('aria-expanded')) !== 'true') {
		await toggle.click()
	}
}

test.describe('template block editor round trip', () => {
	test.setTimeout(180_000)

	test('a heading, a text, a button and the articles block come back in order after a save', async ({
		page,
	}) => {
		await gotoAppRoute(page, '/templates')
		await page.getByTestId('cn-cta-primary').click()
		const editor = page.getByTestId('template-block-editor')
		await expect(editor).toBeVisible({ timeout: 30_000 })

		await page.getByLabel('Template name').fill(NAME)

		// A new template starts with a heading, a text and the footer.
		await openBlock(editor, 'Heading')
		await page.getByLabel('Heading text').fill(`Autumn news ${STAMP}`)

		// It also starts with a text block, below the heading.
		await openBlock(editor, 'Text')
		const text = page.getByLabel('Text', { exact: true })
		await text.click()
		await page.keyboard.type(`Our opening hours change ${STAMP}`)

		const palette = editor.getByRole('group', { name: 'Add a block' })
		await palette.getByRole('button', { name: 'Button', exact: true }).click()
		await openBlock(editor, 'Button')
		await page.getByLabel('Button text').fill('Read more')
		await page.getByLabel('Link (https://)').fill('https://www.example.nl')

		await palette.getByRole('button', { name: 'Articles', exact: true }).click()

		const before = await blockOrder(editor)
		expect(before).toEqual(['heading', 'text', 'button', 'articles'])

		await page.getByRole('button', { name: 'Preview' }).click()
		const preview = page.frameLocator('iframe.template-form__preview')
		await expect(preview.getByText(`Autumn news ${STAMP}`)).toBeVisible({
			timeout: 15_000,
		})
		await expect(preview.getByRole('link', { name: 'Read more' })).toBeVisible()

		await page
			.getByLabel('Physical address')
			.fill('Voorbeeldstraat 1, 1234 AB Zuiddrecht')
		await page.getByRole('button', { name: 'Create template' }).click()
		await expect(page.getByText(NAME).first()).toBeVisible({ timeout: 30_000 })

		// Reopen and read the same blocks back, in the same order.
		// A press on the row selects it in the board-look table; Edit is in
		// the row's Actions menu.
		await page.getByRole('button', { name: `Actions for ${NAME}` }).click()
		await page.getByRole('menuitem', { name: 'Edit' }).click()
		const reopened = page.getByTestId('template-block-editor')
		await expect(reopened).toBeVisible({ timeout: 30_000 })
		expect(await blockOrder(reopened)).toEqual(before)

		await openBlock(reopened, 'Heading')
		await expect(page.getByLabel('Heading text')).toHaveValue(
			`Autumn news ${STAMP}`,
		)
		await openBlock(reopened, 'Button')
		await expect(page.getByLabel('Button text')).toHaveValue('Read more')
		await expect(page.getByLabel('Link (https://)')).toHaveValue(
			'https://www.example.nl',
		)
	})
})
