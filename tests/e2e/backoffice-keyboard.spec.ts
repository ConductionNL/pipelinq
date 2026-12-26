/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The back office keyboard-only walk (platform-accessibility-statement task
 * 1.3).
 *
 *   @e2e accessibility-conformance::a-kcc-employee-works-a-ticket-with-the-keyboard-only
 *
 * On each sample page of design D2, Tab is pressed until focus leaves the
 * app's content root or comes back to where it started. Every interactive
 * control in the content root that a user can reach must have had focus, and
 * each focused control must be visibly marked: an outline, a box-shadow or a
 * changed border while focused. The last test walks the scenario itself: Tab
 * to a ticket on the Tickets list, Enter to open it, open its edit dialog and
 * close it with Escape.
 *
 * Written from the change's scenarios; not yet run (it needs a seeded instance).
 *
 * @spec openspec/changes/platform-accessibility-statement/specs/accessibility-conformance/spec.md#requirement-the-back-office-is-checked-for-wcag-21-aa-on-every-nightly-run-req-pas-001
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { BackofficeSample, samplePages } from './helpers/backofficeSample.ts'
import {
	clickHeaderAction,
	gotoAppRoute,
	openIndexSearch,
} from './helpers/pipelinq.ts'

const CONTENT_ROOT = '#content-vue'
const RUN = Date.now().toString(36)

/**
 * Wait until the content root shows no loading state, so the check sees the
 * rendered page. Nextcloud keeps polling, so the network never goes idle.
 *
 * @param page The page.
 */
async function settle(page: Page): Promise<void> {
	await expect(
		page.locator(
			`${CONTENT_ROOT} .icon-loading, ${CONTENT_ROOT} [aria-busy="true"]`,
		),
	)
		.toHaveCount(0, { timeout: 20_000 })
		.catch(() => {})
}
/** A page with more stops than this is reported rather than walked forever. */
const MAX_TABS = 400

const INTERACTIVE = [
	'a[href]',
	'button:not([disabled])',
	'input:not([disabled]):not([type="hidden"])',
	'select:not([disabled])',
	'textarea:not([disabled])',
	'[tabindex]:not([tabindex="-1"])',
	'[contenteditable="true"]',
].join(',')

/** What the walk saw of one focus stop. */
interface FocusStop {
	key: string
	inRoot: boolean
	marked: boolean
}

/**
 * Describe the element that has focus now: a stable key, whether it sits in
 * the content root, and whether its focus is visibly marked.
 *
 * @param page The page.
 */
async function focusStop(page: Page): Promise<FocusStop | null> {
	return await page.evaluate((root) => {
		const el = document.activeElement as HTMLElement | null
		if (!el || el === document.body) {
			return null
		}
		const style = getComputedStyle(el)
		const outlined =
			style.outlineStyle !== 'none' && parseFloat(style.outlineWidth) > 0
		const shadowed = style.boxShadow !== 'none' && style.boxShadow !== ''
		const marked = outlined || shadowed || el.matches(':focus-visible')
		const path: string[] = []
		for (
			let node: Element | null = el;
			node && node !== document.body;
			node = node.parentElement
		) {
			const parent = node.parentElement
			const index = parent
				? Array.prototype.indexOf.call(parent.children, node)
				: 0
			path.unshift(`${node.tagName.toLowerCase()}:${index}`)
		}
		return {
			key: path.join('>'),
			inRoot: !!el.closest(root),
			marked,
		}
	}, CONTENT_ROOT)
}

/**
 * The keys of the controls in the content root a keyboard user should reach:
 * interactive, visible and not inside a closed or inert part of the page.
 *
 * @param page The page.
 */
async function reachableControls(page: Page): Promise<string[]> {
	return await page.evaluate(
		({ root, selector }) => {
			const container = document.querySelector(root)
			if (!container) {
				return []
			}
			const keys: string[] = []
			for (const el of Array.from(
				container.querySelectorAll<HTMLElement>(selector),
			)) {
				const rect = el.getBoundingClientRect()
				const style = getComputedStyle(el)
				if (
					rect.width === 0
					|| rect.height === 0
					|| style.visibility === 'hidden'
					|| el.closest('[inert],[aria-hidden="true"]')
				) {
					continue
				}
				// A composite widget with a roving tabindex (a radio group such as
				// the segmented control, a tab list, a toolbar) is one Tab stop:
				// its other options carry tabindex -1 and are reached with the
				// arrow keys (WAI-ARIA Authoring Practices), not with Tab.
				if (
					el.getAttribute('tabindex') === '-1'
					&& el.closest(
						'[role="radiogroup"],[role="tablist"],[role="toolbar"]',
					)
				) {
					continue
				}
				const path: string[] = []
				for (
					let node: Element | null = el;
					node && node !== document.body;
					node = node.parentElement
				) {
					const parent = node.parentElement
					const index = parent
						? Array.prototype.indexOf.call(parent.children, node)
						: 0
					path.unshift(`${node.tagName.toLowerCase()}:${index}`)
				}
				keys.push(path.join('>'))
			}
			return keys
		},
		{ root: CONTENT_ROOT, selector: INTERACTIVE },
	)
}

/**
 * The reachable controls once the page stops changing: settle() waits for
 * loading marks, but widgets that read their data later still add and move
 * controls. Read until two reads a second apart agree (at most ten seconds).
 *
 * @param page The page.
 */
async function stableControls(page: Page): Promise<string[]> {
	let previous = await reachableControls(page)
	for (let i = 0; i < 10; i++) {
		await page.waitForTimeout(1000)
		const current = await reachableControls(page)
		if (current.join('|') === previous.join('|')) {
			return current
		}
		previous = current
	}
	return previous
}

/**
 * Press Tab through the page and collect every stop inside the content root.
 *
 * @param page The page, with focus at the top of the document.
 */
async function walk(
	page: Page,
): Promise<{ stops: FocusStop[]; exhausted: boolean }> {
	const stops: FocusStop[] = []
	const seen = new Set<string>()
	for (let i = 0; i < MAX_TABS; i++) {
		await page.keyboard.press('Tab')
		const stop = await focusStop(page)
		if (!stop) {
			continue
		}
		if (seen.has(stop.key)) {
			return { stops, exhausted: false }
		}
		seen.add(stop.key)
		if (stop.inRoot) {
			stops.push(stop)
		}
	}
	return { stops, exhausted: true }
}

const sample = new BackofficeSample()
let pages: ReturnType<typeof samplePages> = []
let ticketTitle = ''

test.describe('back office keyboard walk', () => {
	test.describe.configure({ mode: 'serial' })
	test.setTimeout(120_000)

	test.beforeAll(async () => {
		pages = samplePages(await sample.seed(RUN))
		ticketTitle = `E2E-A11Y-${RUN} ticket`
	})

	test.afterAll(async () => {
		await sample.dispose()
	})

	for (const [index, name] of [
		'Dashboard',
		'KccWerkplek',
		'MyWork',
		'Queue',
		'Tickets',
		'TicketDetail',
		'Clients',
		'ClientDetail',
		'Contacts',
		'ContactDetail',
		'Leads',
		'LeadDetail',
		'Pipeline',
		'Tasks',
	].entries()) {
		test(`${name}: Tab reaches every control and the focused control is visibly marked`, async ({
			page,
		}) => {
			const target = pages[index]
			expect(target.name).toBe(name)

			await gotoAppRoute(page, target.route)
			await settle(page)
			const before = await stableControls(page)

			await page.locator('body').focus()
			const { stops, exhausted } = await walk(page)
			expect(
				exhausted,
				`${name}: more than ${MAX_TABS} Tab stops, or a focus trap`,
			).toBe(false)

			// Keys are DOM positions: a control counts only when it stood at the
			// same place before and after the walk, so a widget that rendered or
			// re-rendered meanwhile is not read as a control Tab skipped.
			const after = new Set(await reachableControls(page))
			const expected = before.filter((key) => after.has(key))
			const reached = new Set(stops.map((stop) => stop.key))
			const missed = expected.filter((key) => !reached.has(key))
			expect(missed, `${name}: controls Tab never reaches`).toEqual([])

			const unmarked = stops
				.filter((stop) => !stop.marked)
				.map((stop) => stop.key)
			expect(
				unmarked,
				`${name}: focused controls without a visible focus mark`,
			).toEqual([])
		})
	}

	test('a KCC employee opens a ticket and closes its edit dialog with the keyboard only', async ({
		page,
	}) => {
		await gotoAppRoute(page, '/tickets')
		// Find the ticket as an employee would, through the list's search: on an
		// instance with more open tickets than one page holds (48 with an example
		// set), the newest-first first page need not show it.
		await (await openIndexSearch(page)).fill(ticketTitle)
		const row = page.getByText(ticketTitle).first()
		await expect(row).toBeVisible({ timeout: 30_000 })

		// Tab until the ticket's own link or row has focus.
		await page.locator('body').focus()
		// Whether the focus is on the ticket and visibly marked is read in one
		// go: the list refreshes itself, and a second read can land after it.
		let found = false
		let marked = false
		for (let i = 0; i < MAX_TABS && !found; i++) {
			await page.keyboard.press('Tab')
			// The row opens through its row link, an overlay without text of its
			// own; so the ticket is the focused link of the row that holds the
			// title (never the page body, whose text holds it too).
			const focus = await page.evaluate((title) => {
				const el = document.activeElement as HTMLElement | null
				const row = el?.closest('tr')
				if (
					!el
					|| el.tagName !== 'A'
					|| !row
					|| !(row.textContent ?? '').includes(title)
				) {
					return null
				}
				const style = getComputedStyle(el)
				return (
					(style.outlineStyle !== 'none'
						&& parseFloat(style.outlineWidth) > 0)
					|| (style.boxShadow !== 'none' && style.boxShadow !== '')
					|| el.matches(':focus-visible')
				)
			}, ticketTitle)
			if (focus !== null) {
				found = true
				marked = focus
			}
		}
		expect(found, 'Tab reaches the ticket on the Tickets list').toBe(true)
		expect(marked, 'the focused ticket is visibly marked').toBe(true)

		await page.keyboard.press('Enter')
		await expect(page).toHaveURL(/\/tickets\/[^/]+$/, { timeout: 30_000 })

		// The page's own Edit sits beside the header or in the Actions menu.
		const edit = page.getByTestId('cn-detail-page-edit')
		if (await edit.isVisible()) {
			await edit.focus()
			await page.keyboard.press('Enter')
		} else {
			await clickHeaderAction(page, 'Edit')
		}
		const dialog = page.getByRole('dialog')
		await expect(dialog).toBeVisible({ timeout: 15_000 })
		await page.keyboard.press('Escape')
		await expect(dialog).toHaveCount(0, { timeout: 10_000 })
	})
})
