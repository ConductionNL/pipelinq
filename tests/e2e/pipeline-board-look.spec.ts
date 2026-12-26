/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The pipeline board in the board look, in the browser: where it opens, the
 * notice that names leads on no board, Download, the toolbar's chips with the
 * active filters and Clear all, the lead cards, the stage headings, the
 * header's rhythm and a lead dragged to another stage column.
 *
 * Every pipeline and lead is seeded through OpenRegister's object API with a
 * run tag in its title, and removed after each test, so the board's opening
 * choice (the pipeline with the most open leads) only ever sees this test's
 * leads.
 *
 * @spec openspec/specs/pipeline/spec.md
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import * as fs from 'fs'
import { resolveBaseUrl } from './base-url.ts'
import { gotoAppRoute } from './helpers/pipelinq.ts'

const BASE_URL = resolveBaseUrl()
const RUN = `e2ebl${Date.now().toString(36)}`
const OR = '/index.php/apps/openregister/api/objects/pipelinq'
const ADMIN = {
	username: process.env.ADMIN_USER ?? process.env.NC_ADMIN_USER ?? 'admin',
	password: process.env.ADMIN_PASSWORD ?? process.env.NC_ADMIN_PASS ?? 'admin',
}
const OWNER = { uid: `${RUN}fy`, name: 'Fatma Yildiz' }

type Stage = {
	name: string
	order: number
	probability?: number
	color?: string
	isClosed?: boolean
	isWon?: boolean
}

const VERKOOP: Stage[] = [
	{ name: 'Nieuw', order: 0, probability: 10 },
	{ name: 'Benaderd', order: 1, probability: 30, color: '#0ea5e9' },
	{ name: 'Gekwalificeerd', order: 2, probability: 50 },
	{ name: 'Voorstel', order: 3, probability: 70 },
	{ name: 'Gewonnen', order: 4, probability: 100, isClosed: true, isWon: true },
	{ name: 'Verloren', order: 5, probability: 0, isClosed: true },
]

let api: APIRequestContext
let leads = new Set<string>()
let pipelines = new Set<string>()

/**
 * The id an OpenRegister object answer carries.
 *
 * @param body The answer.
 * @return The id.
 */
function idOf(body: Record<string, unknown>): string {
	const self = body['@self'] as { id?: string } | undefined
	return String(body.id ?? self?.id ?? body.uuid)
}

/**
 * Seed a lead pipeline.
 *
 * @param title Its title (the run tag is added).
 * @param stages Its stages.
 * @param extra Other fields (isDefault).
 * @return Its id.
 */
async function seedPipeline(
	title: string,
	stages: Stage[] = VERKOOP,
	extra: Record<string, unknown> = {},
): Promise<string> {
	const response = await api.post(`${OR}/pipeline`, {
		data: {
			title: `${RUN} ${title}`,
			totalsLabel: 'EUR',
			propertyMappings: [
				{
					schemaSlug: 'lead',
					columnProperty: 'stage',
					totalsProperty: 'value',
				},
			],
			stages,
			...extra,
		},
	})
	expect(
		response.ok(),
		`seeding a pipeline: ${response.status()} ${(await response.text()).slice(0, 300)}`,
	).toBeTruthy()
	const id = idOf(await response.json())
	pipelines.add(id)
	return id
}

/**
 * Seed an open lead.
 *
 * @param title Its title (the run tag is added).
 * @param pipeline The pipeline it is on.
 * @param stage Its stage.
 * @param extra Other fields (value, assignee).
 * @return Its id.
 */
async function seedLead(
	title: string,
	pipeline: string,
	stage: string,
	extra: Record<string, unknown> = {},
): Promise<string> {
	const response = await api.post(`${OR}/lead`, {
		data: {
			title: `${RUN} ${title}`,
			pipeline,
			stage,
			status: 'open',
			priority: 'normal',
			value: 1000,
			...extra,
		},
	})
	expect(
		response.ok(),
		`seeding a lead: ${response.status()} ${(await response.text()).slice(0, 300)}`,
	).toBeTruthy()
	const id = idOf(await response.json())
	leads.add(id)
	return id
}

/**
 * Seed several open leads on one stage.
 *
 * @param count How many.
 * @param prefix Their title prefix.
 * @param pipeline The pipeline.
 * @param stage The stage.
 * @param extra Other fields.
 * @return Their full titles.
 */
async function seedLeads(
	count: number,
	prefix: string,
	pipeline: string,
	stage: string,
	extra: Record<string, unknown> = {},
): Promise<string[]> {
	const titles: string[] = []
	for (let i = 1; i <= count; i++) {
		await seedLead(`${prefix} ${i}`, pipeline, stage, extra)
		titles.push(`${RUN} ${prefix} ${i}`)
	}
	return titles
}

/**
 * Every stored pipeline and lead, as the board reads them.
 *
 * @return The pipelines and the leads.
 */
async function stored(): Promise<{
	pipelines: Record<string, unknown>[]
	leads: Record<string, unknown>[]
}> {
	const p = await api.get(`${OR}/pipeline`, { params: { _limit: '500' } })
	const l = await api.get(`${OR}/lead`, { params: { _limit: '2000' } })
	expect(p.ok() && l.ok(), 'reading pipelines and leads').toBeTruthy()
	return {
		pipelines: (await p.json()).results ?? [],
		leads: (await l.json()).results ?? [],
	}
}

/**
 * How many leads the board's notice counts before this test adds any: a lead
 * whose pipeline does not exist, or whose stage is not one of its stages.
 *
 * @return The count.
 */
async function orphanCount(): Promise<number> {
	const { pipelines: all, leads: everyLead } = await stored()
	const byId = new Map(all.map((p) => [idOf(p), p]))
	return everyLead.filter((lead) => {
		if (!lead.pipeline) {
			return false
		}
		const pipeline = byId.get(String(lead.pipeline))
		if (!pipeline) {
			return true
		}
		return (
			Boolean(lead.stage)
			&& !((pipeline.stages ?? []) as Stage[]).some(
				(s) => s.name === lead.stage,
			)
		)
	}).length
}

/**
 * Open leads per pipeline id (a lead without a status counts as open).
 *
 * @param everyLead The leads.
 * @return The counts.
 */
function openCounts(everyLead: Record<string, unknown>[]): Map<string, number> {
	const counts = new Map<string, number>()
	for (const lead of everyLead) {
		if ((lead.status && lead.status !== 'open') || !lead.pipeline) {
			continue
		}
		counts.set(
			String(lead.pipeline),
			(counts.get(String(lead.pipeline)) ?? 0) + 1,
		)
	}
	return counts
}

/**
 * A stage column on the board.
 *
 * @param page The page.
 * @param stage The stage name.
 * @return The column.
 */
function column(page: Page, stage: string): Locator {
	return page.locator('.kanban-column').filter({
		has: page.locator('.column-title', {
			hasText: new RegExp(`^\\s*${stage}\\s*$`),
		}),
	})
}

/**
 * A lead's card on the board.
 *
 * @param page The page.
 * @param title The lead's full title.
 * @return The card.
 */
function card(page: Page, title: string): Locator {
	const exact = new RegExp(
		`^\\s*${title.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')}\\s*$`,
	)
	return page
		.locator('.pipeline-card')
		.filter({ has: page.locator('.pipeline-card__title', { hasText: exact }) })
}

/**
 * The board's pipeline select.
 *
 * @param page The page.
 * @return The select.
 */
function pipelineSelect(page: Page): Locator {
	return page.getByTestId('pipeline-select').locator('select')
}

/**
 * Open the board as it opens by itself.
 *
 * @param page The page.
 */
async function openBoardAsItOpens(page: Page): Promise<void> {
	await gotoAppRoute(page, '/pipeline')
	await expect(pipelineSelect(page)).toBeVisible({ timeout: 30_000 })
	await expect(page.locator('.kanban-column').first()).toBeVisible({
		timeout: 30_000,
	})
}

/**
 * Open the board on a pipeline.
 *
 * @param page The page.
 * @param id The pipeline.
 */
async function openBoard(page: Page, id: string): Promise<void> {
	await openBoardAsItOpens(page)
	const select = pipelineSelect(page)
	await expect(select.locator(`option[value="${id}"]`)).toHaveCount(1, {
		timeout: 30_000,
	})
	await select.selectOption(id)
	await expect(select).toHaveValue(id)
	await expect(page.locator('.kanban-column').first()).toBeVisible({
		timeout: 30_000,
	})
}

/**
 * The labels of the toolbar's active filter chips.
 *
 * @param page The page.
 * @return The labels.
 */
async function activeChips(page: Page): Promise<string[]> {
	return (
		await page
			.getByTestId('cn-actions-bar-filter-chip')
			.locator('.cn-actions-bar__filter-chip-label')
			.allInnerTexts()
	).map((label) => label.trim())
}

/**
 * Drag a card onto another column with real mouse steps (the columns are
 * SortableJS lists, which ignore a synthetic drop).
 *
 * @param page The page.
 * @param from The card.
 * @param target The column to drop on.
 */
async function drag(page: Page, from: Locator, target: Locator): Promise<void> {
	const a = await from.boundingBox()
	const b = await target.locator('.kanban-column__body').boundingBox()
	expect(a && b, 'card and column are on screen').toBeTruthy()
	if (!a || !b) {
		return
	}
	await page.mouse.move(a.x + a.width / 2, a.y + a.height / 2)
	await page.mouse.down()
	await page.mouse.move(a.x + a.width / 2 + 10, a.y + a.height / 2 + 10, {
		steps: 5,
	})
	await page.mouse.move(b.x + b.width / 2, b.y + 40, { steps: 20 })
	await page.mouse.move(b.x + b.width / 2, b.y + 50, { steps: 5 })
	await page.mouse.up()
}

test.beforeAll(async () => {
	api = await request.newContext({
		baseURL: BASE_URL,
		httpCredentials: ADMIN,
		extraHTTPHeaders: { 'OCS-APIRequest': 'true', Accept: 'application/json' },
	})
	// The owner of the card in the Benaderd scenario, a real account so the
	// card can draw the initials of its display name.
	const created = await api.post('/ocs/v2.php/cloud/users', {
		form: {
			userid: OWNER.uid,
			password: `Pw-${RUN}-x9!Q`,
			displayName: OWNER.name,
		},
	})
	expect(created.ok(), `creating ${OWNER.uid}: ${created.status()}`).toBeTruthy()
})

test.afterEach(async () => {
	test.setTimeout(180_000)
	for (const id of leads) {
		await api.delete(`${OR}/lead/${id}`).catch(() => undefined)
	}
	for (const id of pipelines) {
		await api.delete(`${OR}/pipeline/${id}`).catch(() => undefined)
	}
	leads = new Set()
	pipelines = new Set()
})

test.afterAll(async () => {
	await api.delete(`/ocs/v2.php/cloud/users/${OWNER.uid}`).catch(() => undefined)
	await api.dispose()
})

test.describe('the pipeline board in the board look', () => {
	test.describe.configure({ timeout: 180_000 })

	/*
	 * @e2e pipeline::leads-on-a-deleted-pipeline
	 */
	test('leads whose pipeline was deleted are counted in a notice and listed on request', async ({
		page,
	}) => {
		const before = await orphanCount()
		const gone = await seedPipeline('deleted')
		const titles = await seedLeads(6, 'orphan', gone, 'Benaderd')
		const deleted = await api.delete(`${OR}/pipeline/${gone}`)
		expect(
			deleted.ok(),
			`deleting the pipeline: ${deleted.status()}`,
		).toBeTruthy()
		pipelines.delete(gone)
		// Another pipeline, so the board has one to show.
		const kept = await seedPipeline('kept')
		await seedLead('on a board', kept, 'Nieuw')

		await openBoardAsItOpens(page)
		const notice = page.getByTestId('pipeline-orphaned-leads')
		// The notice counts six more than before this test (a clean register: six).
		await expect(notice).toContainText(
			`${before + 6} leads are on no board, because their pipeline or stage no longer exists.`,
		)
		const list = notice.locator('.pipeline-board__orphan-list')
		await expect(list).toHaveCount(0)
		await notice.getByRole('button', { name: 'Show these leads' }).click()
		await expect(list.locator('li')).toHaveCount(before + 6)
		for (const title of titles) {
			const entry = list.locator('li').filter({ hasText: title })
			await expect(entry).toContainText('Its pipeline no longer exists.')
			await expect(entry.getByRole('link', { name: title })).toHaveAttribute(
				'href',
				/\/leads\//,
			)
		}
		await notice.getByRole('button', { name: 'Hide these leads' }).click()
		await expect(list).toHaveCount(0)
	})

	/*
	 * @e2e pipeline::the-default-pipeline-is-empty
	 */
	test('with an empty default pipeline the board opens on the pipeline with the open leads', async ({
		page,
	}) => {
		// The demo data can hold a default pipeline with open leads; for the
		// scenario's GIVEN every such default is set aside for this test and
		// put back afterwards.
		const { pipelines: all, leads: everyLead } = await stored()
		const counts = openCounts(everyLead)
		const setAside = all
			.filter((p) => p.isDefault === true && (counts.get(idOf(p)) ?? 0) > 0)
			.map(idOf)
		try {
			for (const id of setAside) {
				const patched = await api.patch(`${OR}/pipeline/${id}`, {
					data: { isDefault: false },
				})
				expect(
					patched.ok(),
					`setting ${id} aside: ${patched.status()}`,
				).toBeTruthy()
			}
			const empty = await seedPipeline('default empty', VERKOOP, {
				isDefault: true,
			})
			const busy = await seedPipeline('seven leads')
			// Seven, or one more than the busiest other pipeline holds.
			const seven = Math.max(7, ...[...counts.values()].map((c) => c + 1))
			const titles = await seedLeads(seven, 'busy', busy, 'Benaderd')

			await openBoardAsItOpens(page)
			await expect(pipelineSelect(page)).toHaveValue(busy)
			await expect(pipelineSelect(page)).not.toHaveValue(empty)
			await expect(
				column(page, 'Benaderd').locator('.pipeline-card'),
			).toHaveCount(seven)
			for (const title of titles) {
				await expect(card(page, title)).toBeVisible()
			}
		} finally {
			for (const id of setAside) {
				await api.patch(`${OR}/pipeline/${id}`, {
					data: { isDefault: true },
				})
			}
		}
	})

	/*
	 * @e2e pipeline::a-link-names-the-pipeline-by-its-id
	 */
	test('a link with ?pipeline=<id> opens the board on that pipeline', async ({
		page,
	}) => {
		const linked = await seedPipeline('linked by id')
		const title = (await seedLeads(1, 'linked', linked, 'Voorstel'))[0]

		await gotoAppRoute(page, `/pipeline?pipeline=${encodeURIComponent(linked)}`)
		await expect(pipelineSelect(page)).toHaveValue(linked, { timeout: 30_000 })
		await expect(card(page, title)).toBeVisible({ timeout: 30_000 })
	})

	/*
	 * @e2e pipeline::a-link-names-the-pipeline-by-its-slug
	 */
	test('a link with ?pipeline=<slug of the title> opens the board on that pipeline', async ({
		page,
	}) => {
		const linked = await seedPipeline('Uitbreidingen bij klanten')
		const title = (await seedLeads(1, 'slug', linked, 'Nieuw'))[0]

		await gotoAppRoute(
			page,
			`/pipeline?pipeline=${RUN}-uitbreidingen-bij-klanten`,
		)
		await expect(pipelineSelect(page)).toHaveValue(linked, { timeout: 30_000 })
		await expect(card(page, title)).toBeVisible({ timeout: 30_000 })
	})

	/*
	 * @e2e pipeline::a-link-names-no-pipeline-that-exists
	 */
	test('a link naming no pipeline opens the board where it opens by itself', async ({
		page,
	}) => {
		const id = await seedPipeline('unlinked')
		await seedLead('unlinked', id, 'Nieuw')

		await openBoardAsItOpens(page)
		const opening = await pipelineSelect(page).inputValue()
		await gotoAppRoute(page, '/pipeline?pipeline=bestaat-niet')
		await expect(page.locator('.kanban-column').first()).toBeVisible({
			timeout: 30_000,
		})
		await expect(pipelineSelect(page)).toHaveValue(opening)
	})

	/*
	 * @e2e pipeline::download-the-board
	 */
	test('Download saves the leads the board shows as a CSV file', async ({
		page,
	}) => {
		const id = await seedPipeline('download')
		const titles = [
			...(await seedLeads(8, 'download a', id, 'Nieuw')),
			...(await seedLeads(6, 'download b', id, 'Voorstel', { value: 2500 })),
		]
		await openBoard(page, id)
		await expect(page.locator('.pipeline-card')).toHaveCount(14)

		const download = page.waitForEvent('download')
		await page.getByTestId('pipeline-download').click()
		const file = await download
		expect(file.suggestedFilename()).toBe('pipeline.csv')
		const path = await file.path()
		const lines = fs
			.readFileSync(path, 'utf8')
			.replace(/^\uFEFF/, '')
			.trim()
			.split(/\r?\n/)
		const rows = lines.map((line) => line.split(';'))
		expect(rows[0]).toEqual([
			'title',
			'stage',
			'value',
			'probability',
			'assignee',
			'expectedCloseDate',
		])
		expect(
			rows
				.slice(1)
				.map((row) => row[0])
				.sort(),
		).toEqual([...titles].sort())
		expect(
			rows
				.slice(1)
				.filter((row) => row[1] === 'Voorstel' && row[2] === '2500'),
		).toHaveLength(6)
		expect(
			rows.slice(1).filter((row) => row[1] === 'Nieuw' && row[2] === '1000'),
		).toHaveLength(8)
	})

	/*
	 * @e2e pipeline::the-active-filters
	 */
	test('choosing My leads adds it to the active filters beside the pipeline and Filter counts two', async ({
		page,
	}) => {
		const id = await seedPipeline('Verkoop filters')
		const mine = await seedLeads(2, 'mine', id, 'Nieuw', {
			assignee: ADMIN.username,
		})
		const theirs = await seedLeads(3, 'theirs', id, 'Nieuw', {
			assignee: OWNER.uid,
		})
		await openBoard(page, id)

		await expect
			.poll(() => activeChips(page))
			.toEqual([`Pipeline: ${RUN} Verkoop filters`])
		await page.getByRole('button', { name: /^My leads/ }).click()
		await expect
			.poll(() => activeChips(page))
			.toEqual([`Pipeline: ${RUN} Verkoop filters`, 'My leads'])
		// Filter shows the two: its name is "Filter" with the count drawn beside it.
		await expect(
			page.getByRole('button', { name: /^Filter\s*2$/ }),
		).toBeVisible()
		for (const title of mine) {
			await expect(card(page, title)).toBeVisible()
		}
		for (const title of theirs) {
			await expect(card(page, title)).toHaveCount(0)
		}
	})

	/*
	 * @e2e pipeline::clear-all
	 */
	test('Clear all drops the chip and the search and shows every open lead of the opening pipeline', async ({
		page,
	}) => {
		const id = await seedPipeline('clear')
		await seedLeads(2, 'clear mine', id, 'Nieuw', { assignee: ADMIN.username })
		await seedLeads(1, 'clear theirs', id, 'Benaderd', { assignee: OWNER.uid })

		// The pipeline the board opens with, and what it shows there unfiltered.
		await openBoardAsItOpens(page)
		const opening = await pipelineSelect(page).inputValue()
		expect(opening).not.toBe(id)
		const openingTitle = (
			await pipelineSelect(page).locator('option:checked').innerText()
		).trim()
		const countLine = page
			.locator('.cn-page-header')
			.getByText(/open leads · board per stage/)
		const unfiltered = (await countLine.innerText()).trim()
		expect(unfiltered).toMatch(/^(\d+) of \1 open leads/)
		const openingCards = await page.locator('.pipeline-card').count()

		await pipelineSelect(page).selectOption(id)
		await page.getByRole('button', { name: /^My leads/ }).click()
		await page
			.getByRole('searchbox', { name: 'Search the pipeline' })
			.fill('clear mine 1')
		await expect
			.poll(() => activeChips(page))
			.toEqual([`Pipeline: ${RUN} clear`, 'My leads', 'Search: clear mine 1'])
		await expect(page.locator('.pipeline-card')).toHaveCount(1)
		await expect(countLine).toHaveText('1 of 3 open leads · board per stage')

		await page.getByTestId('cn-actions-bar-clear-all').click()
		await expect(pipelineSelect(page)).toHaveValue(opening)
		await expect.poll(() => activeChips(page)).toHaveLength(1)
		expect((await activeChips(page))[0]).toContain(`Pipeline: `)
		expect(openingTitle).toContain(
			(await activeChips(page))[0].replace('Pipeline: ', ''),
		)
		await expect(
			page.getByRole('searchbox', { name: 'Search the pipeline' }),
		).toHaveValue('')
		await expect(
			page.getByRole('button', { name: /^My leads/ }),
		).toHaveAttribute('aria-pressed', 'false')
		await expect(countLine).toHaveText(unfiltered)
		await expect(page.locator('.pipeline-card')).toHaveCount(openingCards)
	})

	/*
	 * @e2e pipeline::a-stage-column-in-the-board-look
	 */
	test('a stage heading carries a 12px bold count pill and each card a 26px owner chip in the light primary', async ({
		page,
	}) => {
		const id = await seedPipeline('stage column')
		await seedLeads(4, 'four', id, 'Gekwalificeerd', { assignee: OWNER.uid })
		await openBoard(page, id)

		const pill = column(page, 'Gekwalificeerd').getByTestId('column-count')
		await expect(pill).toHaveText('4')
		await expect(pill).toHaveCSS('font-size', '12px')
		await expect(pill).toHaveCSS('font-weight', '700')
		const chips = column(page, 'Gekwalificeerd').getByTestId(
			'pipeline-card-owner',
		)
		await expect(chips).toHaveCount(4)
		const light = await page.evaluate(() => {
			const probe = document.createElement('span')
			probe.style.background = 'var(--color-primary-element-light)'
			document.body.appendChild(probe)
			const value = getComputedStyle(probe).backgroundColor
			probe.remove()
			return value
		})
		for (let i = 0; i < 4; i++) {
			const box = await chips.nth(i).boundingBox()
			expect(box?.width).toBeCloseTo(26, 0)
			expect(box?.height).toBeCloseTo(26, 0)
			await expect(chips.nth(i)).toHaveText('FY')
			await expect(chips.nth(i)).toHaveCSS('background-color', light)
		}
	})

	/*
	 * @e2e pipeline::the-pipeline-header-in-the-board-look
	 */
	test('the header keeps the board rhythm: title 28px under the content top, 40px buttons on its row, count 6px under it', async ({
		page,
	}) => {
		const id = await seedPipeline('header')
		await seedLead('header lead', id, 'Nieuw')
		await openBoard(page, id)

		const header = page.locator('.pipeline-board .cn-page-header').first()
		const title = header.getByRole('heading', { name: 'Pipeline' })
		const download = page.getByTestId('pipeline-download')
		const newLead = page.getByTestId('pipeline-new-lead')
		const count = header.getByText(/open leads · board per stage/)
		await expect(count).toBeVisible()

		const content = await page.locator('.pipeline-board').boundingBox()
		const t = await title.boundingBox()
		const d = await download.boundingBox()
		const n = await newLead.boundingBox()
		const c = await count.boundingBox()
		expect(content && t && d && n && c).toBeTruthy()
		if (!content || !t || !d || !n || !c) {
			return
		}
		// The board's own box is the content: its top edge, then 24px of padding.
		const contentTop = content.y
		expect(Math.round(t.y - contentTop)).toBe(28)
		expect(Math.round(d.height)).toBe(40)
		expect(Math.round(n.height)).toBe(40)
		// One row: the buttons and the title share a vertical band.
		const rowTop = Math.min(t.y, d.y, n.y)
		const rowBottom = Math.max(t.y + t.height, d.y + d.height, n.y + n.height)
		expect(d.y).toBeLessThan(t.y + t.height)
		expect(Math.round(n.x - (d.x + d.width))).toBeGreaterThanOrEqual(10)
		expect(Math.round(c.y - rowBottom)).toBe(6)
		expect(rowTop).toBeGreaterThanOrEqual(contentTop)
	})

	/*
	 * @e2e pipeline::moving-a-lead-from-contacted-to-qualified
	 */
	test('a card dragged to the Qualified column is saved in that stage and stays there after a reload', async ({
		page,
	}) => {
		const id = await seedPipeline('drag', [
			{ name: 'Contacted', order: 0, probability: 20 },
			{ name: 'Qualified', order: 1, probability: 40 },
			{ name: 'Won', order: 2, probability: 100, isClosed: true, isWon: true },
		])
		const lead = await seedLead('drag me', id, 'Contacted')
		await openBoard(page, id)
		const moving = card(page, `${RUN} drag me`)
		await expect(
			column(page, 'Contacted').locator('.pipeline-card'),
		).toHaveCount(1)

		await drag(page, moving, column(page, 'Qualified'))
		await expect(
			column(page, 'Qualified').locator('.pipeline-card'),
		).toHaveCount(1, { timeout: 20_000 })
		await expect
			.poll(
				async () => {
					const stored = await api.get(`${OR}/lead/${lead}`)
					return (await stored.json()).stage
				},
				{ timeout: 20_000 },
			)
			.toBe('Qualified')

		await page.reload()
		await expect(pipelineSelect(page)).toBeVisible({ timeout: 30_000 })
		if ((await pipelineSelect(page).inputValue()) !== id) {
			await pipelineSelect(page).selectOption(id)
		}
		await expect(card(page, `${RUN} drag me`)).toBeVisible({ timeout: 30_000 })
		await expect(
			column(page, 'Qualified').locator('.pipeline-card'),
		).toHaveCount(1)
		await expect(
			column(page, 'Contacted').locator('.pipeline-card'),
		).toHaveCount(0)
	})
})

test.describe('the pipeline board in the board look, in Dutch', () => {
	test.describe.configure({ timeout: 180_000 })

	/**
	 * Set the signed-in admin's language and locale (Nextcloud reads them
	 * from the account, not from the browser, once someone is signed in).
	 *
	 * @param value The language and locale, nl or en.
	 */
	async function speak(value: 'nl' | 'en'): Promise<void> {
		for (const key of ['language', 'locale']) {
			const response = await api.put(
				`/ocs/v2.php/cloud/users/${ADMIN.username}`,
				{ form: { key, value } },
			)
			expect(
				response.ok(),
				`setting ${key} to ${value}: ${response.status()}`,
			).toBeTruthy()
		}
	}

	test.beforeAll(async () => {
		await speak('nl')
	})

	test.afterAll(async () => {
		await speak('en')
	})

	/*
	 * @e2e pipeline::a-lead-in-benaderd
	 */
	test('a lead card reads its value, its stage chance and its owner initials', async ({
		page,
	}) => {
		const id = await seedPipeline('Verkoop kaart')
		const lead = `${RUN} Zorggroep Merwede`
		await seedLead('Zorggroep Merwede', id, 'Benaderd', {
			value: 64000,
			assignee: OWNER.uid,
		})
		await openBoard(page, id)

		const merwede = card(page, lead)
		await expect(merwede.locator('.pipeline-card__value')).toHaveText(
			/€\s?64\.000/,
		)
		const chance = merwede.getByTestId('pipeline-card-chance')
		await expect(chance).toHaveText('30% kans')
		// The chance is drawn in the stage's colour (#0ea5e9, darkened by the
		// card's colour mix for contrast), not in the plain text colour.
		expect(
			await chance.evaluate((el) =>
				getComputedStyle(el)
					.getPropertyValue('--pipeline-stage-color')
					.trim(),
			),
		).toBe('#0ea5e9')
		const plain = await merwede
			.locator('.pipeline-card__age')
			.evaluate((el) => getComputedStyle(el).color)
		expect(await chance.evaluate((el) => getComputedStyle(el).color)).not.toBe(
			plain,
		)
		await expect(merwede.locator('.pipeline-card__age')).toHaveText(
			/^\s*\d+ dag(en)? in fase\s*$/,
		)
		await expect(merwede.getByTestId('pipeline-card-owner')).toHaveText('FY')
		await expect(merwede.getByTestId('pipeline-card-owner')).toHaveAttribute(
			'title',
			OWNER.name,
		)
	})

	/*
	 * @e2e pipeline::the-toolbar-in-the-board-look
	 */
	test('the view chips stand without a band and the settings link reads Pijplijninstellingen without a ground', async ({
		page,
	}) => {
		const id = await seedPipeline('toolbar')
		await seedLead('toolbar lead', id, 'Nieuw')
		await openBoard(page, id)

		const chips = page.locator('.pipeline-board__chips').first()
		await expect(chips).toBeVisible()
		await expect(chips).toHaveCSS('background-color', 'rgba(0, 0, 0, 0)')
		await expect(chips.locator('.cn-quick-filter-bar__tabs')).toHaveCSS(
			'background-color',
			'rgba(0, 0, 0, 0)',
		)
		const link = page.getByTestId('pipeline-settings-link')
		await expect(link).toHaveText('Pijplijninstellingen')
		await expect(link).toHaveCSS('background-color', 'rgba(0, 0, 0, 0)')
		await expect(link).toHaveCSS('text-decoration-line', 'underline')
		await expect(link).toHaveCSS('margin', '0px')
	})
})
