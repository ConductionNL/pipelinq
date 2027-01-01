/*!
 * SPDX-FileCopyrightText: 2026 Pipelinq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Gate-19 behavioural e2e coverage for
 * openspec/specs/declarative-view-system/spec.md.
 *
 * WHY THIS CAPABILITY IS ALMOST ENTIRELY BROWSER-OBSERVABLE
 * --------------------------------------------------------
 * A declarative-view spec is a claim about what a MANIFEST DECLARATION
 * RENDERS TO. There is no service layer to unit-test here: the whole
 * capability is "this JSON produced that page". So every scenario below is
 * asserted against the rendered page — the library's declarative hosts
 * (`[data-testid="cn-index-page"]`, `[data-testid="cn-body-section"]`,
 * `[data-testid="cn-related-collections"]`, `[data-testid="cn-page-filter-*"]`),
 * the manifest-declared column labels, the manifest-declared row/header
 * actions, and the network calls the declaration is supposed to issue.
 *
 * TWO SCENARIOS ARE ABOUT THE MANIFEST DOCUMENT ITSELF ("WHEN the manifest is
 * inspected", "WHEN a reviewer reads the page `_note`"). Those are automated
 * here by READING the shipped manifest from disk inside the Playwright test
 * and asserting on it, paired with a browser assertion of the same page's
 * rendered consequence — rather than excluded as unobservable. A `_note` is
 * not paint, but it IS a shipped artefact and a test can hold it to its claim.
 *
 * DATA. `tests/e2e/ci-seed.sh` force-imports the register (which carries
 * `components.objects[]` seed data) and then runs the demo seeder, so on CI
 * these collections are POPULATED — `posZReport` 4, `booking` 2, `service` 4,
 * `resource` 4, `project` 3 (lib/Settings/register.d/*.json), plus 5 clients /
 * 4 contacts / 6 leads from lib/Settings/demo_seed_data.json. The table
 * assertions below rely on exactly that and on nothing this suite has to
 * create; the one test that needs a KNOWN relation seeds its own lead and
 * deletes it again.
 *
 * NAVIGATION. Every page here is reached by an SPA hash deep-link + reload,
 * the pattern already established in tests/e2e/rapportage.spec.ts and
 * spec-coverage/pos-transaction-core.spec.ts: a path-form `goto` boots the
 * shell back at the Dashboard, a hash `goto` + `reload()` mounts the target
 * view. It is also the same navigation a manifest `handler: "navigate"`
 * performs, so it does not smuggle in an assumption about the sidebar IA.
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import * as fs from 'fs'
import * as path from 'path'
import {
	assertNoHardError,
	clickHeaderAction,
	detailTabLabels,
	dismissSupportDialog,
	dismissWalkthrough,
	openApp,
	openDetailTab,
} from '../helpers/pipelinq.ts'
import { FixtureSession } from '../workflows/helpers/fixtures.ts'

/** App root — tests/e2e/spec-coverage/ is three levels down from it. */
const APP_ROOT = path.resolve(__dirname, '..', '..', '..')

/** Read one of the shipped manifest documents from the checkout. */
function readManifest(relPath: string): any {
	return JSON.parse(fs.readFileSync(path.join(APP_ROOT, relPath), 'utf8'))
}

/** Find a page entry by id in a manifest document. */
function manifestPage(doc: any, id: string): any {
	const found = (doc.pages || []).find((p: any) => p.id === id)
	expect(found, `manifest page "${id}" must exist`).toBeTruthy()
	return found
}

/**
 * Deep-link a hash route and wait for the app body to settle.
 *
 * `openApp()` first so the first-visit walkthrough is closed (and its
 * completion flag written) before the target page mounts — otherwise
 * `.cn-walkthrough__dim--full` sits over the content and every click below
 * retries until the TEST timeout instead of failing on the overlay. See the
 * long note on dismissWalkthrough() in helpers/pipelinq.ts.
 */
async function gotoPage(page: Page, hash: string): Promise<void> {
	// THREE NAVIGATIONS PER CALL WAS THE COST, NOT A SLOW PAGE (run 31478695902).
	// This used to be openApp() -> goto(hash) -> reload() unconditionally: a full
	// document load, a same-document hash change, then a SECOND full load. The
	// kept-custom test calls it twice, so one test paid for six navigations and
	// blew the 60 s budget inside `page.reload`. The fix is to stop doing the
	// redundant work rather than to raise the timeout — the pages themselves
	// render fine, as every other test using them shows.
	//
	// The reload is only needed when the app is ALREADY mounted, because then the
	// hash change is same-document and does not remount the view. On the first
	// navigation of a test the goto IS a full document load and already mounts
	// the target route.
	const target = `/apps/pipelinq${hash}`
	const alreadyMounted = page.url().includes('/apps/pipelinq')
	await page.goto(target)
	if (alreadyMounted) {
		await page.reload()
	}
	await expect(page.locator('#content-vue')).toBeVisible({ timeout: 20000 })
	await dismissWalkthrough(page)
	await dismissSupportDialog(page)
}

/**
 * Invoke one manifest `actions[]` entry on the first row of a declarative
 * index, addressed by its declared label's slug.
 *
 * CnDataTable puts the row-action cell in `td.cn-table-col--actions` and
 * CnIndexPage fills it with a CnRowActions (NcActions). CnRowActions stamps
 * every entry with `data-testid="cn-action-item-<slug>"` (lower-cased,
 * non-alphanumerics collapsed to `-`) — ours, and stable across an
 * @nextcloud/vue major.
 *
 * WHAT THAT TESTID IS ATTACHED TO DEPENDS ON HOW MANY ACTIONS THE PAGE
 * DECLARES, and the first version of this helper assumed only the second
 * shape. @nextcloud/vue 9's NcActions.render() ends with
 *
 *     if (actions.length === 1 && validInlineActions.length === 1 && !forceMenu)
 *         return renderInlineAction(actions[0])
 *
 * and `isValidSingleAction` is true for any NcActionButton, while CnRowActions
 * only sets `force-menu` above three actions. So a page with exactly ONE
 * manifest action (Bookings "Open", Services "View", ZReports "Openen") gets
 * NO three-dot trigger and NO menu: the sole action renders INLINE as an
 * NcButton in the cell, and `renderInlineAction` forwards the vnode's props —
 * the testid included — onto that button. Clicking the cell's only button then
 * IS the action, and the old helper's follow-up wait for a menu entry ran
 * against the page the action had already navigated to, which is exactly the
 * "element(s) not found" measured in run 31473685688.
 *
 * Two or more actions still collapse into the popover menu (`inline` defaults
 * to 0), which NcPopover teleports to the document body — hence the page-wide
 * locator on that branch rather than a row-scoped one.
 *
 * The two shapes are told apart by the presence of the popover TRIGGER
 * (`.action-item__menutoggle`, the class NcActions gives it), not by whether
 * the wanted entry is already in the DOM: probing by entry would mean clicking
 * the cell's only button first, and on the inline shape that click IS the
 * action, so a missing testid would navigate away before it could be reported.
 *
 * @param page      The page showing a declarative index.
 * @param labelSlug Slug of the manifest action label to invoke.
 */
async function clickFirstRowAction(page: Page, labelSlug: string): Promise<void> {
	const testid = `[data-testid="cn-action-item-${labelSlug}"]`
	const row = page.locator('#content-vue table tbody tr').first()
	await expect(row).toBeVisible({ timeout: 20000 })

	const cell = row.locator('td.cn-table-col--actions')
	await expect(
		cell.locator('button').first(),
		'the row must expose its declared actions',
	).toBeVisible({ timeout: 20000 })

	const menuToggle = cell.locator('.action-item__menutoggle')
	if ((await menuToggle.count()) > 0) {
		// Overflow shape: open the menu, then click the entry NcPopover
		// teleported into document.body.
		await menuToggle.first().click()
		const entry = page.locator(testid).first()
		await expect(entry).toBeVisible({ timeout: 10000 })
		await entry.click()
		return
	}

	// Single-action shape: the action itself is the cell's only control.
	//
	// MEASURED CORRECTION (run 31478695902). The paragraph above is right that
	// NcActions collapses a lone action to an inline button, but wrong that
	// `renderInlineAction` forwards `data-testid` onto it: all three
	// single-action pages (ZReports "Openen", Bookings "Open", Services "View")
	// failed with `element(s) not found` on
	// `td.cn-table-col--actions [data-testid="cn-action-item-<slug>"]`. The
	// testid is real — CnRowActions stamps it on the NcActionButton vnode — but
	// on this branch it does not survive onto the rendered control.
	//
	// So the inline branch is identified STRUCTURALLY instead: no popover
	// trigger and exactly one button in the actions cell IS the single-action
	// shape, and that button is the action. Asserting the count is what keeps
	// this from being a blind "click whatever is there" — if a page ever grew a
	// second action without gaining a menu toggle, this fails rather than
	// silently invoking the wrong one. The proof that the RIGHT action ran is
	// the caller's assertion on the route it navigates to.
	const buttons = cell.locator('button')
	await expect(
		buttons,
		`row action "${labelSlug}": expected the single-action inline shape `
			+ '(no menu toggle, exactly one control in the actions cell)',
	).toHaveCount(1, { timeout: 10000 })

	// Prefer the testid when it IS present, so the stronger handle is used
	// wherever the library forwards it.
	const tagged = cell.locator(testid)
	const target = (await tagged.count()) > 0 ? tagged.first() : buttons.first()
	await target.click()
}

/**
 * The declarative index host + a settled, schema-driven data table.
 *
 * The `table` assertion is load-bearing beyond "something painted": CnIndexPage
 * renders CnDataTable only in the `v-else-if` AFTER `effectiveObjects.length
 * === 0` has already claimed the empty state (NcEmptyContent). A visible table
 * therefore PROVES the collection is populated, which is why the column and
 * badge assertions below can be written against real rows without this suite
 * seeding any.
 */
async function expectDeclarativeIndex(page: Page, heading: string): Promise<void> {
	const content = page.locator('#content-vue')
	// The page's <h1> carries the manifest title. CnIndexPage keeps it in the
	// accessibility tree but clips it out of view unless the page sets
	// `showTitle` (the board draws a page head), so read its text rather than
	// require it on screen.
	await expect(content.getByTestId('cn-page-title').first()).toHaveText(heading, {
		timeout: 20000,
	})
	await expect(page.locator('[data-testid="cn-index-page"]').first()).toBeVisible({
		timeout: 20000,
	})
	await expect(content.locator('table').first()).toBeVisible({ timeout: 20000 })
	await assertNoHardError(page)
}

/**
 * The text a manifest/schema-authored `label` is painted as, for the UI
 * language the page is actually running in.
 *
 * A declared label is NOT rendered verbatim. CnDataTable paints
 * `{{ translateLabel(col.label) }}` and CnObjectDataWidget derives its field
 * labels via `fieldsFromSchema(..., { translate: cnTranslate })` — and
 * `cnTranslate` is wired by pipelinq to `t('pipelinq', key)` in src/App.vue
 * (`translateForApp`). Several declared labels are Dutch source strings that
 * pipelinq's own catalogues translate, so the visible text can differ from the
 * declaration: `l10n/source/en.json` maps `"Datum"` → `"Date"`. That is why run
 * 31473685688 found no `Datum` header on the ZReports index while the table
 * itself was rendering — the header said "Date". Resolving through the SHIPPED
 * catalogue keeps the assertion exact (it is still one specific string, derived
 * from the declaration) instead of loosening it to "some header".
 *
 * @param label The declared label (manifest column label, schema title, …).
 * @param lang  The document language the page reports (e.g. `en`, `nl`).
 * @return The string the rendered element is expected to contain.
 */
function renderedLabel(label: string, lang: string): string {
	const candidates = [lang, lang.split(/[-_]/)[0], 'en']
	for (const code of candidates) {
		const file = path.join(APP_ROOT, 'l10n', 'source', `${code}.json`)
		if (!fs.existsSync(file)) continue
		const translations =
			JSON.parse(fs.readFileSync(file, 'utf8')).translations || {}
		return typeof translations[label] === 'string' && translations[label]
			? translations[label]
			: label
	}
	return label
}

/**
 * One authenticated GET issued FROM INSIDE the logged-in page.
 *
 * Nextcloud's SecurityMiddleware demands the strict cookie AND a matching
 * `requesttoken` on every controller method that does not declare
 * `#[NoCSRFRequired]`; failing either raises a SecurityException that maps to
 * HTTP 412. Playwright's `page.request` carries the cookies and nothing else,
 * so it can only ever reach a `#[NoCSRFRequired]` route. Going through the page
 * sends the token the app itself sends. Same helper shape as
 * spec-coverage/marketing.spec.ts.
 *
 * @param page The logged-in page.
 * @param path Absolute app path to GET.
 */
async function apiGet(
	page: Page,
	path: string,
): Promise<{ status: number; json: any; text: string }> {
	return await page.evaluate(async (p) => {
		const res = await fetch(p, {
			headers: {
				requesttoken: (window as any).OC?.requestToken || '',
			},
		})
		const text = await res.text()
		let json: any = null
		try {
			json = text ? JSON.parse(text) : null
		} catch {
			/* non-JSON body */
		}
		return { status: res.status, json, text }
	}, path)
}

/** The UI language the rendered page reports, defaulting to English. */
async function pageLanguage(page: Page): Promise<string> {
	return await page.evaluate(() => document.documentElement.lang || 'en')
}

/** Assert a manifest-declared column label is painted as a table header. */
async function expectColumn(page: Page, label: string): Promise<void> {
	const lang = await pageLanguage(page)
	const expected = renderedLabel(label, lang)
	await expect(
		page
			.locator('#content-vue table thead th')
			.filter({ hasText: expected })
			.first(),
		`manifest column "${label}" must be painted as "${expected}" (UI language ${lang})`,
	).toBeVisible({ timeout: 10000 })
}

// ---------------------------------------------------------------------------
// Requirement: Convertible list pages MUST render from a declarative
//              type:index manifest page
// ---------------------------------------------------------------------------

// @e2e openspec/specs/declarative-view-system/spec.md#zreports-renders-as-a-declarative-index
test('ZReports renders from a type:"index" manifest page, badge column and all', async ({
	page,
}) => {
	await gotoPage(page, '/pos/z-reports')

	// The manifest `title` is the page heading; the library's declarative index
	// host is what paints it — no host-app list component is involved.
	//
	// Asserted as it RENDERS, not as the manifest spells it. Since
	// @conduction/nextcloud-vue 2.12 (#734) the library routes manifest page
	// chrome through the host translate function, so `title` is a translation
	// key. l10n/source/en.json maps "Boekhoudkundige Afhandeling" -> "Bookkeeping
	// settlement" and this suite runs in English, so that is the heading on
	// screen. The Dutch source only rendered while the title went untranslated.
	await expectDeclarativeIndex(page, 'Z reports')

	// The manifest `config.columns[]`, addressed by the labels the manifest
	// declares (`reportDate` → "Datum", `createdAt` → "Aangemaakt"); the
	// unlabelled entries fall back to their property key. expectColumn resolves
	// each declared label through pipelinq's own l10n catalogue first, because
	// CnDataTable render-translates column labels — see renderedColumnLabel().
	for (const col of ['Date', 'Status', 'Created']) {
		await expectColumn(page, col)
	}

	// `widget: "badge"` on the status column renders CnStatusBadge, not text.
	await expect(
		page.locator('#content-vue table tbody .cn-status-badge').first(),
	).toBeVisible({ timeout: 10000 })

	// "AND no ZReportList.vue host component MUST be required to render the
	// page" — asserted against the checkout, because the strongest possible
	// evidence that the page does not depend on a host component is that the
	// host component is not in the tree at all.
	expect(
		fs.existsSync(path.join(APP_ROOT, 'src', 'views', 'pos', 'ZReportList.vue')),
		'ZReportList.vue must not have come back',
	).toBe(false)

	// The one declared row action (`handler: "navigate"`, route ZReportDetail).
	await clickFirstRowAction(page, 'open')
	await expect(page).toHaveURL(/\/pos\/z-reports\/[^/]+$/, { timeout: 15000 })
})

// @e2e openspec/specs/declarative-view-system/spec.md#bookings-renders-as-a-view-only-declarative-index
test('Bookings renders as a VIEW-ONLY declarative index — no create control', async ({
	page,
}) => {
	await gotoPage(page, '/bookings')

	await expectDeclarativeIndex(page, 'Appointments')
	// `startAt` is declared with `format: "date-time"` under the label
	// "When"; `status` carries the colour map.
	await expectColumn(page, 'When')
	await expectColumn(page, 'Status')
	await expect(
		page.locator('#content-vue table tbody .cn-status-badge').first(),
	).toBeVisible({ timeout: 10000 })

	// "AND no Add / create control MUST be shown (bookings are created via the
	// public portal flow)". The page sets `showAdd: false` and declares NO
	// `headerActions[]`, so BOTH create surfaces must be absent: the visible
	// primary CTA that `showAdd` emits, and the overflow entry a headerAction
	// would add. Asserting only the first would pass on a page that had grown a
	// create entry point in the overflow.
	await expect(page.locator('[data-testid="cn-cta-primary"]')).toHaveCount(0)
	const manifest = readManifest('src/manifest.d/80-appointment-booking-admin.json')
	const bookings = manifestPage(manifest, 'Bookings')
	expect(bookings.config.showAdd, 'Bookings must not offer an Add control').toBe(
		false,
	)
	expect(
		bookings.config.headerActions ?? [],
		'Bookings must declare no header actions',
	).toEqual([])

	// The single declared row action navigates to the bespoke BookingDetail.
	await clickFirstRowAction(page, 'open')
	await expect(page).toHaveURL(/\/bookings\/[^/]+$/, { timeout: 15000 })
})

// ---------------------------------------------------------------------------
// Requirement: Services, Resources and Projects MUST render from declarative
//              type:index pages with create-to-detail actions
// ---------------------------------------------------------------------------

// @e2e openspec/specs/declarative-view-system/spec.md#services-renders-as-a-declarative-index-with-currency-and-duration
test('Services renders declaratively with currency + duration columns and a create-to-detail action', async ({
	page,
}) => {
	await gotoPage(page, '/services')

	await expectDeclarativeIndex(page, 'Services and resources')
	// The two format-bearing columns the requirement singles out.
	await expectColumn(page, 'Duration')
	await expectColumn(page, 'Price')

	expect(
		fs.existsSync(
			path.join(APP_ROOT, 'src', 'views', 'bookings', 'ServiceList.vue'),
		),
		'ServiceList.vue must not have come back',
	).toBe(false)

	// "New service" is a manifest `headerActions[]` entry with a literal
	// `params: { id: "new" }`, so it lives in the CnActionsBar overflow rather
	// than as a visible CTA (`showAdd: false`) — see clickHeaderAction().
	await clickHeaderAction(page, 'New service')
	await expect(page).toHaveURL(/\/services\/new$/, { timeout: 15000 })
	await expect(
		page
			.locator('#content-vue')
			.locator('input, .input-field__input, textarea')
			.first(),
	).toBeVisible({ timeout: 15000 })
})

/*
 * "AND clicking a row MUST navigate to the ServiceDetail route for that
 * object". Driven through the row's declared open ACTION rather than a bare
 * click on the row body: the manifest expresses row navigation as an
 * `actions[]` entry with `handler: "navigate"`, and a row-body click is
 * intercepted by the table's own selection/sidebar behaviour on several of
 * these indexes (see the note in spec-coverage/appointment-booking.spec.ts).
 * The action is the declaration under test; the row body is not.
 */
// @e2e openspec/specs/declarative-view-system/spec.md#services-renders-as-a-declarative-index-with-currency-and-duration
test("Services: a row's open action navigates to that service's detail route", async ({
	page,
}) => {
	await gotoPage(page, '/services')
	await expect(page.locator('#content-vue table tbody tr').first()).toBeVisible({
		timeout: 20000,
	})

	await clickFirstRowAction(page, 'view')
	await expect(page).toHaveURL(/\/services\/[^/]+$/, { timeout: 15000 })
	// Not the create form — a real object id.
	await expect(page).not.toHaveURL(/\/services\/new$/)
})

// @e2e openspec/specs/declarative-view-system/spec.md#resources-new-action-opens-the-create-form
test('Resources renders declaratively and its "New resource" action opens the create form', async ({
	page,
}) => {
	await gotoPage(page, '/resources')

	await expectDeclarativeIndex(page, 'Resources')
	await expectColumn(page, 'Type')
	await expectColumn(page, 'Bookable')

	expect(
		fs.existsSync(
			path.join(APP_ROOT, 'src', 'views', 'bookings', 'ResourceList.vue'),
		),
		'ResourceList.vue must not have come back',
	).toBe(false)

	await clickHeaderAction(page, 'New resource')
	await expect(page).toHaveURL(/\/resources\/new$/, { timeout: 15000 })
	await expect(
		page
			.locator('#content-vue')
			.locator('input, .input-field__input, textarea')
			.first(),
	).toBeVisible({ timeout: 15000 })
})

/*
 * RETIRED SURFACE, KEPT ASSERTION. The scenario this covered ("Projects renders
 * as a declarative index") described a page pipelinq no longer has. #1757
 * handed the whole project work breakdown structure to planninq and deleted
 * pipelinq's four project schemas and its three project pages, because a schema
 * slug is GLOBAL on a shared OpenRegister and two definitions of `project`
 * could answer for each other without anything reporting it.
 *
 * The test is inverted rather than deleted. Its original guard — that the
 * hand-written ProjectList.vue must not come back — is still worth keeping, and
 * an index page returning by accident is now the regression, so the same test
 * watches the same ground from the other side. Where the projects went is
 * asserted below, on the client page.
 */
// @e2e openspec/specs/declarative-view-system/spec.md#projects-renders-as-a-declarative-index
test('pipelinq no longer ships a Projects index, and the old view has not come back', async ({
	page,
}) => {
	expect(
		fs.existsSync(
			path.join(APP_ROOT, 'src', 'views', 'projects', 'ProjectList.vue'),
		),
		'ProjectList.vue must not have come back',
	).toBe(false)

	// The route is gone with the page, so the router's catch-all takes over and
	// redirects to the dashboard. Asserting the redirect rather than a blank
	// page is what distinguishes "retired" from "broken": a page that failed to
	// mount would also show no projects index.
	await gotoPage(page, '/projects')
	await expect(
		page,
		'the retired route must fall through to the catch-all, not stay on /projects',
	).not.toHaveURL(/\/projects\/?$/, { timeout: 20000 })
	await expect(
		page.locator('#content-vue').getByRole('heading', { name: 'Projecten' }),
		'a Projects index must not come back to pipelinq without moving the schema back too',
	).toHaveCount(0)
})

// ---------------------------------------------------------------------------
// Requirement: The Client 360 / Contact details MUST render from declarative
//              type:detail pages with in-body sections
// ---------------------------------------------------------------------------

/*
 * These need a real object id. Both collections are seeded by ci-seed.sh
 * (5 demo clients, 4 demo contacts), so the id is READ rather than created —
 * except for the one relation assertion, which seeds its own lead so that the
 * related row it clicks is one this test knows the destination of.
 *
 * SERIAL because the three tests share one FixtureSession, and the session's
 * page must stay open for the whole block: FixtureSession issues its requests
 * through `page.evaluate(fetch …)` so it needs a live authenticated page to
 * carry `OC.requestToken`.
 */
test.describe('Declarative detail pages (client 360 + contact)', () => {
	test.describe.configure({ mode: 'serial' })

	let fxPage: Page
	let fx: FixtureSession
	let clientId = ''
	let contactId = ''
	let contactClientName = ''

	test.beforeAll(async ({ browser }) => {
		fxPage = await browser.newPage()
		await openApp(fxPage)
		fx = new FixtureSession(fxPage)

		// PICK A DEMO-SEEDED CLIENT, NOT WHICHEVER ROW COMES BACK FIRST.
		//
		// `_limit: 1` took an arbitrary client, and the register is shared: other
		// specs in this same run create their own clients through the
		// contact-first dialog with only a name and a type (see
		// spec-coverage/appointment-booking.spec.ts). Landing on one of those made
		// the Identity data-widget assertions below fail on `Address` in run
		// 31481319464 — the widget omits valueless fields, so the test's outcome
		// depended on which worker had written last. Under `fullyParallel: true`
		// that is a coin toss, and a coin toss that lands green is worse than one
		// that lands red.
		//
		// Selecting a client that actually carries the widget's include set makes
		// this deterministic and immune to other specs' fixtures, without
		// weakening what is asserted: the point of the scenario is that the
		// declared fields RENDER, which needs a subject that has them.
		const clients = await fx.list('client', { _limit: 100 })
		expect(
			clients.length,
			'ci-seed.sh must have seeded at least one client',
		).toBeGreaterThan(0)
		const populated = clients.find(
			(c: any) => c.address && c.email && c.phone && c.website,
		)
		expect(
			populated,
			'the demo seed must provide a client carrying the FULL Identity widget include '
				+ 'set (name/email/phone/address/website) — lib/Settings/demo_seed_data.json '
				+ 'seeds five clients, of which exactly ONE ("[Demo] Bakkerij De Gouden Korst") '
				+ 'carries a website, so this pins that subject deterministically. The widget '
				+ 'omits valueless fields, so a subject missing one would make the assertions '
				+ 'below pass or fail on the seed rather than on the renderer.',
		).toBeTruthy()
		clientId = String(populated.id || populated['@self']?.id)

		// A contact person of the client above, so the contact page has a
		// client to show by name.
		const contacts = await fx.list('contact', { client: clientId, _limit: 1 })
		expect(
			contacts.length,
			'ci-seed.sh must have seeded a contact person for the client under test',
		).toBeGreaterThan(0)
		contactId = String(contacts[0].id || contacts[0]['@self']?.id)
		contactClientName = String(populated.name)
	})

	test.afterAll(async () => {
		if (fx) await fx.cleanup()
		if (fxPage) await fxPage.close()
	})

	/*
	 * SPEC/IMPLEMENTATION DRIFT — reported, not fixed. The scenario says the
	 * KPI chips come from `summaryAggregates`. ADR-062 rev3 retired that
	 * primitive on this page: the same five figures are now in-grid widgets
	 * (the Sales stats-block: "Open leads", "Open leads value", "Won leads",
	 * "Won leads value"; and the "New requests" stat tile), and the page
	 * carries no `summaryAggregates` key at all. Likewise every related list
	 * moved out of `relatedCollections` into `object-list` widgets behind the
	 * Records tab strip. The assertions below therefore follow the
	 * shipped manifest: the FIGURES and the LISTS the scenario names are all
	 * still on the page, through the primitives that replaced the retired ones.
	 */
	// @e2e openspec/specs/declarative-view-system/spec.md#client-360-renders-chips-related-lists-and-in-body-sections
	test('Client 360 renders its KPI figures, related lists and in-body sections', async ({
		page,
	}) => {
		await gotoPage(page, `/clients/${clientId}`)
		const content = page.locator('#content-vue')

		/*
		 * The page follows boards PqCustomer / PqOrganisation (live-pipelinq-2,
		 * 30 Nov 2026; the assertions below used to name the retired Identity
		 * data widget, the Sales stats-block and a Records strip). The subject
		 * picked above is "[Demo] Bakkerij De Gouden Korst", an organisation, so
		 * PqOrganisation applies: the Organisation facts card on the Overview tab,
		 * label above value, rendered declaratively from the manifest with no
		 * ClientDetail.vue. The card leaves out fields the client does not carry,
		 * so only the two the seed fills are asserted.
		 */
		const factLabels = content.locator('.cn-facts-widget__label')
		await expect(factLabels.first()).toBeVisible({ timeout: 25000 })
		const lang = await pageLanguage(page)
		for (const field of ['Trade name', 'Address']) {
			await expect(
				factLabels.filter({ hasText: renderedLabel(field, lang) }).first(),
				`the Organisation card must render the "${field}" field`,
			).toBeVisible({ timeout: 15000 })
		}

		// The cross-schema KPI figures the scenario calls "chips": the band of
		// stat tiles PqCustomer draws under the contact strip, all @objectId-scoped.
		for (const kpi of [
			'Open matters',
			'New requests',
			'Term passed',
			'Term at risk',
			'Open leads',
			'Last activity',
		]) {
			await expect(
				content
					.locator('.cn-kpi-card__title')
					.filter({ hasText: renderedLabel(kpi, lang) })
					.first(),
				`the band must show the "${kpi}" tile`,
			).toBeVisible({ timeout: 15000 })
		}

		// The related lists (FK `client`) sit behind the tab strip PqOrganisation
		// draws, one panel at a time. A tab with a count carries it in its name
		// ("Tickets 1"), so the name is matched from its start. Sales (leads,
		// contracts, projects) is a resident-only tab and is absent here. Tabs
		// that do not fit the strip fold under its "More" menu, so the labels
		// are read from the strip and that menu together.
		const offered = await detailTabLabels(content)
		for (const label of [
			'Overview',
			'Cases',
			'Tickets',
			'Contact persons',
			'Contact moments',
			'Documents',
			'Client room',
			'History',
		]) {
			expect(offered, `the tab strip must offer a "${label}" tab`).toContain(
				renderedLabel(label, lang),
			)
		}
		expect(offered).not.toContain('Sales')

		// The sub-features that stay IN THE PAGE BODY as `bodyWidgets`.
		// CnBodySections stamps each with its manifest id. (Relationships and
		// contact channels moved to the side column, activity to the Overview
		// tab, as the boards draw them.)
		for (const id of [
			'client-identifiers',
			'bookings',
			'messaging-conversation',
		]) {
			await expect(page.locator(`[data-section-id="${id}"]`)).toHaveCount(1)
		}
		// An unresolvable section degrades to an inline error card instead of
		// breaking the page — which would otherwise let "the section is there"
		// pass while nothing rendered inside it.
		await expect(
			page.locator('[data-testid^="cn-body-section-error-"]'),
		).toHaveCount(0)

		expect(
			fs.existsSync(path.join(APP_ROOT, 'src', 'views', 'ClientDetail.vue')),
			'ClientDetail.vue must not have come back',
		).toBe(false)
		await assertNoHardError(page)
	})

	// @e2e openspec/specs/declarative-view-system/spec.md#client-360-renders-chips-related-lists-and-in-body-sections
	test("Client 360: clicking a related row navigates to that object's detail route", async ({
		page,
	}) => {
		// PqOrganisation draws an organisation's related lists as tabs; its leads
		// sit in the resident-only Sales tab, so the row clicked here is one of
		// the organisation's contact persons (`rowRoute: "ContactDetail"` on
		// client-quick-contacts). Read from the seed, which gives this client two
		// contact persons: a contact needs a Nextcloud Contacts uid to be
		// created, which is not what this scenario is about.
		const persons = await fx.list('contact', { client: clientId, _limit: 5 })
		expect(
			persons.length,
			'ci-seed.sh must have seeded a contact person for the client under test',
		).toBeGreaterThan(0)
		const person = persons[0]
		const personId = String(person.id || person['@self']?.id)

		await gotoPage(page, `/clients/${clientId}`)
		// Contact persons is a tab of the strip (or of its "More" menu); its
		// panel mounts when opened.
		await openDetailTab(page.locator('#content-vue'), /^\s*Contact persons\b/)
		const row = page
			.locator('#content-vue')
			.getByRole('tabpanel')
			.getByText(String(person.name), { exact: true })
			.first()
		await expect(row).toBeVisible({ timeout: 25000 })
		await row.click()

		await expect(page).toHaveURL(new RegExp(`/contacts/${personId}$`), {
			timeout: 15000,
		})
	})

	// @e2e openspec/specs/declarative-view-system/spec.md#contact-renders-its-fields-and-its-panels
	test('Contact renders its fields and its panels', async ({ page }) => {
		await gotoPage(page, `/contacts/${contactId}`)
		const content = page.locator('#content-vue')

		// The page follows board PqContactPerson (live-pipelinq-2, 30 Nov 2026):
		// the Overview tab holds the contact details (the default data widget,
		// label above value) with the client as one of its fields, and every
		// other list and panel is a tab of the strip. The board draws no
		// separate "Link to Organisation" action: the client is changed through
		// Edit like every other field.
		const contactLabels = content.locator('.cn-object-data-widget__label')
		await expect(contactLabels.first()).toBeVisible({ timeout: 25000 })
		for (const label of [
			/^Name$/,
			/^Client$/,
			/^Email( Address)?$/,
			/^Phone( Number)?$/,
		]) {
			await expect(
				contactLabels.filter({ hasText: label }),
				`the contact details must render the ${label} field`,
			).not.toHaveCount(0)
		}

		// The client is shown by its name. The page reads the contact with
		// `_extend[]=client`, so the field holds the client object inline; the
		// data widget printed that object as JSON until nextcloud-vue#2579.
		const values = content.locator('.cn-object-data-widget__value')
		await expect(
			values.filter({ hasText: contactClientName }).first(),
			"the Client field must read the client's name",
		).toBeVisible({ timeout: 15000 })
		await expect(values.filter({ hasText: '"@self"' })).toHaveCount(0)

		// BSN/BRP, Relationships, Channels and Messages are tabs of the strip,
		// each reading the current contact; Relationships and Channels are also
		// headed sections of the Overview card.
		const offered = await detailTabLabels(content)
		for (const label of [
			'Overview',
			'Relationships',
			'BSN and BRP',
			'Channels',
			'Messages',
			'History',
		]) {
			expect(offered, `the tab strip must offer a "${label}" tab`).toContain(
				label,
			)
		}
		await expect(
			page.locator('[data-testid^="cn-body-section-error-"]'),
		).toHaveCount(0)
		await expect(
			content.getByRole('button', { name: 'Edit', exact: true }).first(),
		).toBeVisible()

		expect(
			fs.existsSync(path.join(APP_ROOT, 'src', 'views', 'ContactDetail.vue')),
			'ContactDetail.vue must not have come back',
		).toBe(false)
		await assertNoHardError(page)
	})
})

// ---------------------------------------------------------------------------
// Requirement: Detail sub-features kept-with-reason MUST be recorded in the
//              manifest
// ---------------------------------------------------------------------------

/*
 * "WHEN a reviewer reads the page `_note`" — this scenario is about the
 * SHIPPED MANIFEST DOCUMENT, so the test reads that document and holds each
 * note to the specific items the requirement enumerates. It is deliberately
 * not a length check: a `_note` that had been reduced to "kept custom" would
 * satisfy a length check and fail every one of these.
 */
// @e2e openspec/specs/declarative-view-system/spec.md#kept-with-reason-items-are-documented
test('the ClientDetail / ContactDetail manifest notes record every kept-with-reason item', async () => {
	const manifest = readManifest('src/manifest.json')

	const client = manifestPage(manifest, 'ClientDetail')
	expect(client.type).toBe('detail')
	const clientNote = String(client._note || '')
	expect(clientNote).toContain('KEPT-AS-NOTE')
	// The three items the requirement names, each with its stated reason.
	expect(clientNote).toContain('Edit in Contacts')
	expect(clientNote).toContain('delete-with-linked-entity')
	expect(clientNote).toMatch(/no declarative primitive/i)
	expect(clientNote).toMatch(/equality-only/i)
	expect(clientNote).toMatch(/auto-refresh/i)

	const contact = manifestPage(manifest, 'ContactDetail')
	expect(contact.type).toBe('detail')
	const contactNote = String(contact._note || '')
	expect(contactNote).toContain('KEPT-AS-NOTE')
	expect(contactNote).toContain('Edit in Contacts')
	expect(contactNote).toMatch(/no declarative primitive/i)
	expect(contactNote).toContain('BrpContactPanel')
})

// ---------------------------------------------------------------------------
// Requirement: Reporting dashboards MUST render from declarative type:dashboard
//              pages with endpoint stat widgets and a period filter
// ---------------------------------------------------------------------------

// @e2e openspec/specs/declarative-view-system/spec.md#contact-reporting-kpis-populate-from-the-endpoint-and-re-query-on-period-change
test('Contact reporting: four endpoint-bound KPIs + a channel section, both re-queried on period change', async ({
	page,
}) => {
	await gotoPage(page, '/rapportage/contactmomenten')
	const content = page.locator('#content-vue')

	await expect(
		content.getByRole('heading', { name: 'Contact reporting' }).first(),
	).toBeVisible({ timeout: 20000 })

	// The four headline KPIs, by the labels the manifest declares. Each is a
	// `type: "stat"` widget whose `source.kind` is `endpoint`.
	for (const kpi of [
		'Total Contacts',
		'FCR %',
		'Avg Handling Time',
		'SLA Compliance',
	]) {
		await expect(content.getByText(kpi).first()).toBeVisible({ timeout: 15000 })
	}
	// POPULATED, not merely present: CnStatWidget paints `.cn-stat-widget__error`
	// (an em dash) when its endpoint call fails, so a broken KPI grid would
	// otherwise satisfy the label assertions above.
	await expect(content.locator('.cn-stat-widget__value').first()).toBeVisible({
		timeout: 20000,
	})
	await expect(content.locator('.cn-stat-widget__error')).toHaveCount(0)

	// The per-channel distribution chart + its CSV export live in the body as a
	// kind:"section" bodyWidget (ChannelDistributionSection).
	await expect(page.locator('[data-section-id="rap-channels"]')).toHaveCount(1)
	await expect(
		page.locator('[data-testid^="cn-body-section-error-"]'),
	).toHaveCount(0)
	await expect(
		content.getByRole('button', { name: 'Export CSV' }).first(),
	).toBeVisible({ timeout: 15000 })

	// Changing the period pageFilter must re-query BOTH the KPI endpoint and the
	// section with the new `period` token. Both waiters are armed before the
	// interaction so neither can be missed.
	const kpiRequery = page.waitForRequest(
		(req) =>
			req.url().includes('/api/rapportage/kpis')
			&& req.url().includes('period=week'),
		{ timeout: 20000 },
	)
	const channelRequery = page.waitForRequest(
		(req) =>
			req.url().includes('/api/rapportage/channels')
			&& req.url().includes('period=week'),
		{ timeout: 20000 },
	)
	await page.locator('[data-testid="cn-page-filter-period"]').first().click()
	await page
		.locator('li[role="option"], .vs__dropdown-option')
		.filter({ hasText: 'This week' })
		.first()
		.click()
	await kpiRequery
	await channelRequery

	expect(
		fs.existsSync(
			path.join(
				APP_ROOT,
				'src',
				'views',
				'rapportage',
				'RapportageDashboard.vue',
			),
		),
		'RapportageDashboard.vue must not have come back',
	).toBe(false)
	await assertNoHardError(page)
})

// @e2e openspec/specs/declarative-view-system/spec.md#channel-analytics-renders-a-comparison-table-driven-by-period-and-granularity
test('Channel analytics: a body-hosted comparison table driven by BOTH pageFilters', async ({
	page,
}) => {
	await gotoPage(page, '/rapportage/channels')
	const content = page.locator('#content-vue')

	await expect(
		content.getByRole('heading', { name: /Channel Analytics/i }).first(),
	).toBeVisible({ timeout: 20000 })

	// Both pageFilters are declared, and CnDashboardPage stamps each with its key.
	await expect(page.locator('[data-testid="cn-page-filter-period"]')).toHaveCount(
		1,
	)
	await expect(
		page.locator('[data-testid="cn-page-filter-granularity"]'),
	).toHaveCount(1)

	// The comparison table itself is the body section — the page declares no
	// grid widgets at all, so if the section failed to resolve the page would be
	// empty rather than wrong.
	await expect(page.locator('[data-section-id="channel-comparison"]')).toHaveCount(
		1,
	)
	await expect(
		page.locator('[data-testid^="cn-body-section-error-"]'),
	).toHaveCount(0)
	// The section's heading as board PqChannelAnalysis words it (#4784).
	await expect(
		content.getByText('Per channel, versus the period before').first(),
	).toBeVisible({
		timeout: 15000,
	})

	// The section reads BOTH filters via `@workspace.*`: flipping granularity
	// alone must re-issue the channels query carrying the new granularity.
	const requery = page.waitForRequest(
		(req) =>
			req.url().includes('/api/rapportage/channels')
			&& req.url().includes('granularity=weekly'),
		{ timeout: 20000 },
	)
	await page.locator('[data-testid="cn-page-filter-granularity"]').first().click()
	await page
		.locator('li[role="option"], .vs__dropdown-option')
		.filter({ hasText: 'Weekly' })
		.first()
		.click()
	await requery

	expect(
		fs.existsSync(
			path.join(
				APP_ROOT,
				'src',
				'views',
				'rapportage',
				'ChannelAnalytics.vue',
			),
		),
		'ChannelAnalytics.vue must not have come back',
	).toBe(false)
	await assertNoHardError(page)
})

// @e2e openspec/specs/declarative-view-system/spec.md#agent-performance-renders-a-leaderboard-driven-by-period
test('Agent performance: a body-hosted leaderboard + team summary driven by period', async ({
	page,
}) => {
	await gotoPage(page, '/rapportage/agents')
	const content = page.locator('#content-vue')

	await expect(
		content.getByRole('heading', { name: /Agent Performance/i }).first(),
	).toBeVisible({ timeout: 20000 })
	await expect(page.locator('[data-testid="cn-page-filter-period"]')).toHaveCount(
		1,
	)

	// The leaderboard + team-summary footer are one kind:"section" bodyWidget.
	await expect(page.locator('[data-section-id="agent-performance"]')).toHaveCount(
		1,
	)
	await expect(
		page.locator('[data-testid^="cn-body-section-error-"]'),
	).toHaveCount(0)
	// AgentPerformanceSection renders EITHER the sortable table + "Team Summary"
	// footer or its own "No agent data available" state — the default period is
	// `today` and the seeded contactmomenten carry fixed historical dates, so
	// which branch paints is a property of the data, not of the declaration
	// under test. Both are the section rendering correctly.
	await expect(
		content
			.locator('.agent-performance__table')
			.or(content.locator('.agent-performance__empty'))
			.first(),
	).toBeVisible({ timeout: 20000 })

	// "driven by period" — the assertion that does not depend on the data: the
	// section re-queries its endpoint with the newly selected token.
	const requery = page.waitForRequest(
		(req) =>
			req.url().includes('/api/rapportage/agents')
			&& req.url().includes('period=month'),
		{ timeout: 20000 },
	)
	await page.locator('[data-testid="cn-page-filter-period"]').first().click()
	await page
		.locator('li[role="option"], .vs__dropdown-option')
		.filter({ hasText: 'This month' })
		.first()
		.click()
	await requery

	expect(
		fs.existsSync(
			path.join(
				APP_ROOT,
				'src',
				'views',
				'rapportage',
				'AgentPerformance.vue',
			),
		),
		'AgentPerformance.vue must not have come back',
	).toBe(false)
	await assertNoHardError(page)
})

// @e2e openspec/specs/declarative-view-system/spec.md#lead-analytics-renders-the-four-lead-widgets-from-one-fetch
test('Lead analytics: four widgets from ONE engine render, re-rendered on range change', async ({
	page,
}) => {
	// Every render of the lead-pipeline template the page asks the report
	// engine for, so "ONE fetch" is MEASURED rather than assumed.
	const isLeadPipelineRender = (req) =>
		req.url().includes('/api/reports/generate')
		&& (req.postDataJSON() || {}).templateId === 'lead-pipeline'
	const statsCalls: string[] = []
	page.on('request', (req) => {
		if (isLeadPipelineRender(req))
			statsCalls.push(req.url())
	})

	await gotoPage(page, '/rapportage')
	const content = page.locator('#content-vue')

	await expect(page.locator('[data-section-id="lead-analytics"]')).toHaveCount(1)
	await expect(
		page.locator('[data-testid^="cn-body-section-error-"]'),
	).toHaveCount(0)

	// The four widgets the single fetch feeds.
	for (const title of [
		'Pipeline funnel',
		'Source performance',
		'Lead aging',
		'Win/loss',
	]) {
		await expect(
			content.getByRole('heading', { name: title }).first(),
		).toBeVisible({ timeout: 20000 })
	}

	// WHY THE COUNTER IS RESET HERE AND NOT ASSERTED ON THE MOUNT. gotoPage()
	// mounts the view twice by construction (hash navigation, then a reload so
	// the router boots on the target route), so a mount-time count measures the
	// NAVIGATION HELPER, not the section. What the requirement is about — the
	// four widgets share ONE fetch instead of fetching per widget — is measured
	// per LOAD, and the range change below is a load this test triggers exactly
	// once.
	statsCalls.length = 0

	// The win/loss date-range selector re-renders the whole section over a
	// from/to period (that from/to pair is exactly what a static period select
	// cannot emit, which is why this page has no page-level period filter).
	const refetch = page.waitForRequest(
		(req) =>
			isLeadPipelineRender(req)
			&& (req.postDataJSON() || {}).from !== '1970-01-01',
		{ timeout: 20000 },
	)
	await content.locator('.win-loss-widget__filters').first().click()
	await page
		.locator('li[role="option"], .vs__dropdown-option')
		.filter({ hasText: 'Last 30 days' })
		.first()
		.click()
	await refetch
	// Still ONE call — the other three widgets are fed from the same payload and
	// do not fetch for themselves.
	await expect(
		content.getByRole('heading', { name: 'Pipeline funnel' }).first(),
	).toBeVisible()
	expect(
		statsCalls.length,
		`range change issued ${statsCalls.length} fetches: ${statsCalls.join(' | ')}`,
	).toBe(1)

	expect(
		fs.existsSync(
			path.join(APP_ROOT, 'src', 'views', 'rapportage', 'RapportageView.vue'),
		),
		'RapportageView.vue must not have come back',
	).toBe(false)
	await assertNoHardError(page)
})

// ---------------------------------------------------------------------------
// Requirement: A relative period token MUST be resolved to a date window
//              server-side
// ---------------------------------------------------------------------------

/*
 * This one is a SERVER contract, and it is asserted against the running server
 * rather than excluded: every call below is issued FROM INSIDE the logged-in
 * page, so it is a real request against the real controller.
 *
 * IT USED TO SAY "`page.request` rides the same authenticated context the
 * browser tests use". That was false, and it is what run 31473685688 measured:
 * Playwright's APIRequestContext shares the browser context's COOKIES and
 * nothing else, while Nextcloud's SecurityMiddleware requires a matching
 * `requesttoken` (and the strict cookie) for every controller method without
 * `#[NoCSRFRequired]`. ReportingController::getKpis() has none, so a
 * cookie-only GET is rejected as CrossSiteRequestForgeryException → HTTP 412
 * Precondition Failed before the controller runs, and the bare call answered
 * 412 where the test expected 400. `apiGet()` below carries `OC.requestToken`,
 * which is the request the app itself makes.
 *
 * The assertions are written to be timezone-independent on purpose. Comparing
 * `period=month` against a from/to pair computed in the TEST would compare the
 * runner's clock with PHP's `date_default_timezone`, which is a flake waiting
 * for a midnight-adjacent run. What is asserted instead is the CONTRACT: a bare
 * call has no window (400), each of the three tokens produces one (200),
 * anything else does not, and an explicit from/to pair overrides the token —
 * proven by an explicit pair the server must reject, which it can only do if it
 * looked at the pair instead of the token.
 */
// @e2e openspec/specs/declarative-view-system/spec.md#period-token-resolves-to-a-fromto-window
test('ReportingController resolves a relative period token server-side, and explicit from/to wins', async ({
	page,
}) => {
	// The calls need a session AND a live page to read `OC.requestToken` from;
	// openApp establishes both.
	await openApp(page)
	const KPIS = '/index.php/apps/pipelinq/api/rapportage/kpis'

	// No window at all → the controller says so, which is what proves the window
	// is not being invented client-side anywhere.
	const bare = await apiGet(page, KPIS)
	expect(bare.status, 'a call with neither period nor from/to has no window').toBe(
		400,
	)
	expect(bare.text).toContain('Missing required parameters')

	// Each supported token resolves to a usable window on its own — one static
	// select, no client-side date math.
	for (const token of ['today', 'week', 'month']) {
		const res = await apiGet(page, `${KPIS}?period=${token}`)
		expect(res.status, `period=${token} must resolve to a window`).toBe(200)
	}

	// An unrecognised token resolves to no window rather than silently to a
	// default one.
	const bogus = await apiGet(page, `${KPIS}?period=quarter-to-date`)
	expect(bogus.status, 'an unknown period token must not silently default').toBe(
		400,
	)
	expect(bogus.text).toContain('Missing required parameters')

	// PRECEDENCE. With an explicit (here: unparseable) from/to alongside a valid
	// token, the server must fail on the DATES — it cannot report an invalid
	// date format unless the explicit pair took precedence over `period=month`,
	// which on its own would have returned 200 above.
	const explicitWins = await apiGet(
		page,
		`${KPIS}?period=month&from=not-a-date&to=also-not`,
	)
	expect(
		explicitWins.status,
		'an explicit from/to must take precedence over period',
	).toBe(400)
	expect(explicitWins.text).toContain('Invalid date format')

	// And a valid explicit pair is honoured.
	const explicitOk = await apiGet(
		page,
		`${KPIS}?period=today&from=2020-01-01&to=2020-12-31`,
	)
	expect(explicitOk.status).toBe(200)
})

// ---------------------------------------------------------------------------
// Requirement: pages needing an unavailable declarative primitive MUST stay
//              custom with a recorded reason (list surfaces + reporting)
// ---------------------------------------------------------------------------

/**
 * The pages this capability deliberately did NOT convert, and the manifest
 * document each one's `_note` lives in.
 *
 * The r1 requirement's kept-custom list (Resources / Services / Projects /
 * BillingCategories / Analytics) was narrowed by later work and this list
 * reflects what actually ships: r2 converted Services, Resources and Projects
 * to declarative indexes (asserted above), and the BillingCategories PAGE was
 * retired outright by nav-ia-cleanup. What remains kept-custom is the reporting
 * set the second requirement names.
 */
const KEPT_CUSTOM_PAGES: Array<{ doc: string; id: string }> = [
	{ doc: 'src/manifest.json', id: 'Pipeline' },
	{ doc: 'src/manifest.d/50-forecast.json', id: 'Forecast' },
	{ doc: 'src/manifest.d/50-forecast.json', id: 'ForecastTrend' },
	{ doc: 'src/manifest.d/75-marketing-blasts.json', id: 'BlastPerformance' },
]

// @e2e openspec/specs/declarative-view-system/spec.md#kept-custom-reporting-pages-carry-a-recorded-reason
test('every kept-custom reporting page is still type:"custom" and names why', async () => {
	for (const { doc, id } of KEPT_CUSTOM_PAGES) {
		const entry = manifestPage(readManifest(doc), id)
		expect(entry.type, `${id} must still be a custom page`).toBe('custom')
		const note = String(entry._note || '')
		expect(note.length, `${id} must carry a _note`).toBeGreaterThan(40)
		// The reason must name what is MISSING, not merely assert the decision —
		// "kept custom" on its own is not a recorded reason.
		expect(note, `${id}'s _note must name the missing primitive`).toMatch(
			/missing primitive|no declarative primitive|cannot|not expressible|pageFilters only|there is no/i,
		)
	}
})

// @e2e openspec/specs/declarative-view-system/spec.md#a-page-with-a-non-expressible-renderer-is-not-half-converted
test('a kept-custom page keeps its host component AND its behaviour — it is not half-converted', async ({
	page,
}) => {
	// This test is TWO kept-custom surfaces, each a full document load followed
	// by a bespoke view that fetches its own data. Measured against a running
	// instance it takes about a minute, and it was left on the 30s default, so
	// it failed inside `page.goto` before reaching a single assertion. That
	// reads as "the page is broken" when it means "this test ran out of time",
	// and it fails or passes with host load, which is the definition of flaky.
	//
	// Reducing the work already happened once: gotoPage() above documents
	// cutting three navigations per call down to one after this same test blew
	// a 60s budget. What is left is genuinely two page loads, so the budget is
	// what has to move. Same reasoning, and the same number, as
	// rapportage.spec.ts.
	test.setTimeout(180_000)

	// Forecast is the clearest case: it stays custom because its mandatory
	// `periodId` is derived client-side, and it keeps a bespoke export entry
	// point that no declarative index action expresses.
	await gotoPage(page, '/forecast')
	const content = page.locator('#content-vue')

	await expect(
		content.getByRole('heading', { name: 'Forecast' }).first(),
	).toBeVisible({ timeout: 20000 })
	// Its existing entry point is preserved, not dropped in a partial conversion.
	await expect(content.getByRole('button', { name: 'Export CSV' })).toBeVisible({
		timeout: 15000,
	})
	// And it is genuinely NOT rendering through the declarative index host — a
	// half-conversion would have swapped the shell while losing the behaviour.
	await expect(page.locator('[data-testid="cn-index-page"]')).toHaveCount(0)
	await assertNoHardError(page)

	// Loyalty reporting, the other surface with a dynamic-selector blocker.
	await gotoPage(page, '/loyalty/reporting')
	await expect(
		page
			.locator('#content-vue')
			.getByRole('heading', { name: 'Loyalty programme reporting' })
			.first(),
	).toBeVisible({ timeout: 20000 })
	await expect(page.locator('[data-testid="cn-index-page"]')).toHaveCount(0)
	await assertNoHardError(page)
})
