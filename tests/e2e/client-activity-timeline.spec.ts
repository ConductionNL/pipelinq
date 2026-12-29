/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Activity timeline on a client's page: its entries newest first, a note
 * added from the page, and the type chips that narrow the list.
 *
 *   @e2e activity-timeline::view-contact-timeline
 *   @e2e activity-timeline::note-added
 *   @e2e customer-360::add-interaction-note-from-timeline
 *   @e2e activity-timeline::filter-by-activity-type
 *   @e2e activity-timeline::activity-type-icons-distinguish-entry-types
 *
 * The client and its contact moments are made through OpenRegister's object
 * API and removed afterwards; the note is typed into the page's own note box
 * and the page is reloaded to see that it was kept.
 *
 * @spec openspec/specs/activity-timeline/spec.md#requirement-every-entity-must-have-a-timeline-view
 * @spec openspec/specs/customer-360/spec.md#requirement-interaction-history
 * @spec openspec/specs/activity-timeline/spec.md#requirement-timeline-must-support-manual-entries
 * @spec openspec/specs/activity-timeline/spec.md#requirement-timeline-must-be-filterable-and-searchable
 * @spec openspec/specs/activity-timeline/spec.md#requirement-timeline-ui-must-display-entries-grouped-by-date
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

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
const HEADERS = { 'OCS-APIRequest': 'true', Accept: 'application/json' }

let api: APIRequestContext
const made: Array<{ schema: string; id: string }> = []

/**
 * Create one object and remember it for the clean-up.
 *
 * @param schema The pipelinq schema slug.
 * @param data The object.
 * @return The new object's id.
 */
async function create(
	schema: string,
	data: Record<string, unknown>,
): Promise<string> {
	const response = await api.post(`${OR}/${schema}`, { data })
	expect(
		response.ok(),
		`creating a ${schema}: ${response.status()} ${(await response.text()).slice(0, 300)}`,
	).toBeTruthy()
	const body = await response.json()
	const id = String(body.id ?? body['@self']?.id)
	made.push({ schema, id })
	return id
}

/**
 * A client with three contact moments, one a day apart, made out of order.
 *
 * @param name The client's name, after the run prefix.
 * @return The client's id and the three moment titles, oldest first.
 */
async function clientWithMoments(
	name: string,
): Promise<{ id: string; titles: string[] }> {
	const id = await create('client', {
		name: `${RUN} ${name}`,
		type: 'person',
		contactsUid: `e2e-cat-${RUN}-${made.length}`,
	})
	const titles = [
		`${RUN} Eerste gesprek`,
		`${RUN} Tweede gesprek`,
		`${RUN} Derde gesprek`,
	]
	const days = ['2026-11-03', '2026-11-04', '2026-11-05']
	for (const index of [1, 0, 2]) {
		await create('ticket', {
			title: titles[index],
			ticketType: 'interaction',
			status: 'new',
			client: id,
			channel: 'phone',
			direction: 'inbound',
			occurredAt: `${days[index]}T10:00:00Z`,
		})
	}
	return { id, titles }
}

/**
 * Open a client's page and wait for its Activity timeline.
 *
 * @param page The page.
 * @param id The client.
 * @return The timeline widget.
 */
async function openTimeline(page: Page, id: string): Promise<Locator> {
	await gotoAppRoute(page, `/clients/${id}`)
	await expect(page.getByTestId('cn-detail-page')).toBeVisible({ timeout: 60_000 })
	const timeline = page.getByTestId('cn-timeline-widget')
	await timeline.scrollIntoViewIfNeeded()
	await expect(timeline).toBeVisible({ timeout: 60_000 })
	return timeline
}

/**
 * The entries of a timeline, in the order they are listed.
 *
 * @param timeline The timeline widget.
 * @return The entry rows.
 */
function entries(timeline: Locator): Locator {
	return timeline.getByTestId('cn-timeline-widget-event')
}

test.describe('the activity timeline on a client page', () => {
	test.beforeAll(async () => {
		api = await request.newContext({
			baseURL: BASE_URL,
			httpCredentials: ADMIN,
			extraHTTPHeaders: HEADERS,
		})
	})

	test.afterAll(async () => {
		for (const { schema, id } of made.reverse()) {
			await api.delete(`${OR}/${schema}/${id}`)
		}
		await api.dispose()
	})

	test('lists every interaction newest first, each with its time, kind and description', async ({
		page,
	}) => {
		test.setTimeout(120_000)
		const { id, titles } = await clientWithMoments('Jan de Vries')

		const timeline = await openTimeline(page, id)

		await expect(entries(timeline)).toHaveCount(3, { timeout: 30_000 })
		await expect(entries(timeline).nth(0)).toContainText(titles[2])
		await expect(entries(timeline).nth(1)).toContainText(titles[1])
		await expect(entries(timeline).nth(2)).toContainText(titles[0])
		// Each entry says when it happened and what kind of entry it is.
		await expect(entries(timeline).nth(0)).toContainText(/Nov 5.*contact moment/)
		await expect(entries(timeline).nth(1)).toContainText(/Nov 4.*contact moment/)
		await expect(entries(timeline).nth(2)).toContainText(/Nov 3.*contact moment/)
		// Each entry carries the icon of its kind.
		for (let index = 0; index < 3; index++) {
			await expect(
				entries(timeline).nth(index).locator('svg').first(),
			).toBeVisible()
		}
	})

	test('a note typed on the page is added to the timeline and is still there after a reload', async ({
		page,
	}) => {
		test.setTimeout(120_000)
		const { id, titles } = await clientWithMoments('Piet Jansen')
		const text = `${RUN} Telefonisch gesproken, klant is geinteresseerd in uitbreiding`

		const timeline = await openTimeline(page, id)
		await expect(entries(timeline)).toHaveCount(3, { timeout: 30_000 })

		// The note box sits at the top of the timeline, ready to type in.
		await expect(timeline.getByTestId('cn-note-composer')).toBeVisible()
		await timeline
			.getByTestId('cn-note-composer')
			.getByRole('textbox')
			.fill(text)
		await timeline.getByRole('button', { name: 'Add note' }).click()

		await expect(entries(timeline)).toHaveCount(4, { timeout: 30_000 })
		// A note is dated now, so it comes first, before the older contact moments.
		await expect(entries(timeline).first()).toContainText(text)
		await expect(entries(timeline).first()).toContainText('note')
		await expect(entries(timeline).nth(1)).toContainText(titles[2])

		await page.reload()
		const reloaded = await openTimeline(page, id)
		await expect(entries(reloaded)).toHaveCount(4, { timeout: 30_000 })
		await expect(entries(reloaded).first()).toContainText(text)
	})

	test('the type chips narrow the timeline to one kind of entry and All brings the rest back', async ({
		page,
	}) => {
		test.setTimeout(120_000)
		const { id, titles } = await clientWithMoments('Maria Bakker')
		const text = `${RUN} Offerte verstuurd per post`

		const timeline = await openTimeline(page, id)
		await expect(entries(timeline)).toHaveCount(3, { timeout: 30_000 })
		await timeline
			.getByTestId('cn-note-composer')
			.getByRole('textbox')
			.fill(text)
		await timeline.getByRole('button', { name: 'Add note' }).click()
		await expect(entries(timeline)).toHaveCount(4, { timeout: 30_000 })

		await timeline.getByTestId('cn-timeline-widget-chip-note').click()
		await expect(entries(timeline)).toHaveCount(1, { timeout: 30_000 })
		await expect(entries(timeline).first()).toContainText(text)
		await expect(timeline.getByText(titles[0])).toHaveCount(0)

		await timeline.getByTestId('cn-timeline-widget-chip-interaction').click()
		await expect(entries(timeline)).toHaveCount(3, { timeout: 30_000 })
		await expect(timeline.getByText(text)).toHaveCount(0)
		await expect(entries(timeline).first()).toContainText(titles[2])

		// A kind with no entries leaves the list empty.
		await timeline.getByTestId('cn-timeline-widget-chip-task').click()
		await expect(entries(timeline)).toHaveCount(0, { timeout: 30_000 })

		await timeline.getByTestId('cn-timeline-widget-chip-all').click()
		await expect(entries(timeline)).toHaveCount(4, { timeout: 30_000 })
	})

	test('a note and a contact moment are drawn with different icons', async ({
		page,
	}) => {
		test.setTimeout(120_000)
		const { id } = await clientWithMoments('Fatima El Idrissi')

		const timeline = await openTimeline(page, id)
		await expect(entries(timeline)).toHaveCount(3, { timeout: 30_000 })
		await timeline
			.getByTestId('cn-note-composer')
			.getByRole('textbox')
			.fill(`${RUN} Een notitie`)
		await timeline.getByRole('button', { name: 'Add note' }).click()
		await expect(entries(timeline)).toHaveCount(4, { timeout: 30_000 })

		const icon = async (row: Locator): Promise<string> =>
			(await row
				.locator('.cn-timeline-widget__feed-icon svg path')
				.first()
				.getAttribute('d')) ?? ''
		const noteIcon = await icon(entries(timeline).first())
		const momentIcon = await icon(entries(timeline).nth(1))
		expect(noteIcon).not.toBe('')
		expect(momentIcon).not.toBe('')
		expect(noteIcon).not.toBe(momentIcon)
		// The three contact moments share one phone icon.
		expect(await icon(entries(timeline).nth(2))).toBe(momentIcon)
		expect(await icon(entries(timeline).nth(3))).toBe(momentIcon)
	})
})
