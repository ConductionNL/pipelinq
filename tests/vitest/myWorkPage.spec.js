/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * My work is a manifest page over record lists (PqMyWork), not a custom
 * component: every list is scoped to the signed-in user and none of the
 * widgets overlap in the grid.
 *
 * @spec openspec/specs/mobile-experience/spec.md#requirement-my-work-works-as-a-phone-list-req-mob-002
 */

import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'

const manifest = JSON.parse(
	readFileSync(resolve(__dirname, '../../src/manifest.json'), 'utf8'),
)
const page = manifest.pages.find((p) => p.id === 'MyWork')
const widget = (id) => page.config.widgets.find((w) => w.id === id)

describe('the My work page', () => {
	it('is a dashboard page, not a custom component', () => {
		expect(page.type).toBe('dashboard')
		expect(page.component).toBeUndefined()
		expect(page.route).toBe('/my-work')
	})

	it('shows today first, then what waits on the user, then on the customer', () => {
		const order = page.config.layout
			.slice()
			.sort((a, b) => a.gridY - b.gridY)
			.map((l) => l.widgetId)
			.filter((id) =>
				[
					'my-answer-today',
					'my-waiting-on-me',
					'my-waiting-on-customer',
				].includes(id),
			)
		expect(order).toEqual([
			'my-answer-today',
			'my-waiting-on-me',
			'my-waiting-on-customer',
		])
		// One grouped read answers the three lists; each takes its bucket from it.
		expect(widget('my-answer-today').content.endpointSource).toMatchObject({
			responsePath: 'buckets.answer-today',
		})
		expect(widget('my-waiting-on-me').content.endpointSource).toMatchObject({
			responsePath: 'buckets.waiting-on-me',
		})
		expect(
			widget('my-waiting-on-customer').content.endpointSource,
		).toMatchObject({ responsePath: 'buckets.waiting-on-customer' })
	})

	it('scopes every list and count to the signed-in user', () => {
		for (const w of page.config.widgets) {
			const filter = w.content.filter || w.content.source?.filter
			if (!filter) continue // the bar, the banner and the saved views carry their own sources
			// A call review belongs to the agent whose call it is (contact-moments-call-review).
			const own = filter.assignee ?? filter.assigneeUserId ?? filter.agent
			expect(own, w.id).toBe('@me')
		}
	})

	it('has a bar with the lens chips, the completed switch and the sort select', () => {
		const bar = widget('my-lens').content
		expect(bar.layout).toBe('bar')
		expect(bar.controls.map((c) => c.writes)).toEqual([
			'@workspace.lens',
			'@workspace.showDone',
			'@workspace.priority',
			'@workspace.pipeline',
			'@workspace.sort',
		])
		expect(bar.controls.map((c) => c.style)).toEqual([
			'chips',
			'toggle',
			'select',
			undefined,
			'select',
		])
		const chips = bar.controls[0].options.map((o) => o.value)
		expect(chips).toEqual(['all', 'tickets', 'leads', 'tasks'])
	})

	// Board PqMyWork: the three lists hold tickets, leads and follow-ups
	// together; the lens, the sort and the completed switch go to the server.
	it('follows the chips, and lets the controls sort and show completed work', () => {
		for (const id of [
			'my-answer-today',
			'my-waiting-on-me',
			'my-waiting-on-customer',
		]) {
			const url = widget(id).content.endpointSource.url
			expect(url, id).toContain('/apps/pipelinq/api/worklist/items?')
			expect(url, id).toContain('lens=@workspace.lens')
			expect(url, id).toContain('sort=@workspace.sort')
			expect(url, id).toContain('done=@workspace.showDone')
		}
		expect(widget('my-leads').visibleWhen.value).toBe('leads')
		expect(widget('my-follow-ups').visibleWhen.value).toBe('tasks')
	})

	it('lists the follow-up tasks assigned to the user', () => {
		const tasks = widget('my-follow-ups').content
		expect(tasks.schema).toBe('crmTask')
		expect(tasks.filter.assigneeUserId).toBe('@me')
	})

	it('names the customer on each row', () => {
		const list = widget('my-answer-today').content
		expect(list.avatar).toBe('{clientName}')
		expect(list.rowRouteField).toBe('routeName')
	})

	it('names the kind and the priority, and draws the due date as text', () => {
		for (const id of [
			'my-answer-today',
			'my-waiting-on-me',
			'my-waiting-on-customer',
		]) {
			const c = widget(id).content
			expect(c.due.field, id).toBe('dueAt')
			expect(c.pill.field, id).toBe('kind')
			expect(c.pill.labels.task, id).toBe('Follow-up')
			expect(c.badges[0].field, id).toBe('priority')
		}
		for (const [id, field] of [
			['my-leads', 'expectedCloseDate'],
			['my-follow-ups', 'deadline'],
		]) {
			expect(widget(id).content.due.field, id).toBe(field)
		}
	})

	it('marks a lead stale on the same field the Leads list filters on', () => {
		const stale = widget('my-leads').content.badges.find(
			(b) => b.kind === 'stale',
		)
		// Lead objects carry `@self.updated`; there is no `_dateModified` on them.
		expect(stale.field).toBe('@self.updated')
		expect(stale.afterDays).toBe(14)
		expect(widget('my-leads').content.trailing).toBe('{value|currency:currency}')
	})

	it('offers sorting by priority', () => {
		const select = widget('my-lens').content.controls.find(
			(c) => c.writes === '@workspace.sort',
		)
		expect(select.options.map((o) => o.value)).toContain('priority')
		expect(
			widget('my-leads').content.pageControls.sort.map.priority.rank,
		).toEqual(['urgent', 'high', 'normal', 'low'])
	})

	it('keeps the meta line when a row has no customer', () => {
		expect(widget('my-answer-today').content.meta.parts).toEqual([
			'{clientName}',
			'{channel}',
		])
	})

	it('puts the bar above the grid and the week in one card', () => {
		// In the KPI row the bar is no grid item, so the grid's two-row minimum
		// does not leave a band under it.
		expect(page.config.kpiRow).toEqual(['my-lens'])
		expect(page.config.layout.some((l) => l.widgetId === 'my-lens')).toBe(false)
		const week = widget('my-week')
		expect(week.type).toBe('stats-block')
		expect(week.content.layout).toBe('grid')
		// REQ-MW-090: the four figures come from the server, scoped to the
		// user (or the team they chose), read from `week` of the grouped read
		// the lists send, not from per-tile list counts.
		for (const stat of week.content.stats) {
			expect(stat.endpointSource.url, stat.label).toContain(
				'/apps/pipelinq/api/worklist/items?bucket=grouped&',
			)
			expect(stat.endpointSource.url, stat.label).toContain(
				'scope=@workspace.scope',
			)
			expect(stat.endpointSource.responsePath, stat.label).toBe('week')
		}
		expect(week.content.stats.map((s) => s.valueField)).toEqual([
			'answered',
			'withinDeadline',
			'averageAnswerDays',
			'converted',
		])
	})

	it('says what each list shows when it is empty, and labels the channel', () => {
		expect(widget('my-answer-today').content.emptyText).toBe(
			'Nothing of yours is due today',
		)
		for (const id of [
			'my-answer-today',
			'my-waiting-on-me',
			'my-waiting-on-customer',
		]) {
			const labels = widget(id).content.valueLabels.channel
			// The data holds both spellings of the phone channel.
			expect(labels.phone, id).toBe('Phone')
			expect(labels.telefoon, id).toBe('Phone')
		}
	})

	// Board PqMobile: on a phone one list, grouped by when it is due.
	it('draws one list grouped by due on a phone, the rest on a wider window', () => {
		const phone = widget('my-items-phone')
		expect(phone.viewport).toBe('narrow')
		expect(phone.content.groupBy).toBe('dueGroup')
		expect(phone.content.groupOrder).toEqual([
			'late',
			'today',
			'week',
			'later',
			'none',
		])
		for (const id of [
			...['my-answer-today', 'my-waiting-on-me', 'my-waiting-on-customer'],
			'my-week',
			'my-start-here',
			'my-saved-views',
			'my-leads',
			'my-follow-ups',
		]) {
			expect(widget(id).viewport, id).toBe('wide')
		}
	})

	// Board PqMobile at 375px: only the title in the header, the filter bar on
	// the page ground with the lens chips as pills, each due group a card
	// under an uppercase heading, "Te laat" in the error ink.
	it('draws the phone view as PqMobile does', () => {
		expect(page.config.headerActionsViewport).toBe('wide')
		const lens = widget('my-lens')
		expect(lens.borderless).toBe('narrow')
		expect(
			lens.content.controls.find((c) => c.style === 'chips').chipsOnPhone,
		).toBe('pills')
		expect(lens.content.controls.map((c) => c.style)).toEqual([
			'chips',
			'toggle',
			'select',
			undefined,
			'select',
		])
		const phone = widget('my-items-phone')
		expect(phone.content.groupLook).toBe('cards')
		expect(phone.content.groupTones).toEqual({ late: 'error' })
		expect(
			page.config.layout.find((l) => l.widgetId === 'my-items-phone')
				.borderless,
		).toBe(true)
	})

	it('heads the page with the date and a summary of the work', () => {
		expect(page.config.greeting).toBe('date')
		// The sentence is read from the grouped read the lists send, so the
		// page needs no request of its own for it.
		const source = page.config.descriptionSource
		expect(source.path).toBe('text')
		expect(source.url).toBe(widget('my-answer-today').content.endpointSource.url)
	})

	it('downloads what the page shows', () => {
		expect(
			page.config.headerActions.find((a) => a.id === 'my-work-download'),
		).toMatchObject({
			label: 'Download',
			href: expect.stringContaining('/api/worklist/items?format=csv'),
		})
	})

	it('carries the start-here banner and the saved views', () => {
		expect(widget('my-start-here').type).toBe('banner')
		expect(widget('my-saved-views').type).toBe('saved-views')
	})

	// REQ-MW-150 (board PqMyWork): the page's own saved views store the bar.
	it("saves My work's bar as OpenRegister saved views of this page, counted through the worklist", () => {
		const content = widget('my-saved-views').content
		expect(content.scope).toBe('pipelinq/my-work')
		expect(content.route).toBeUndefined()
		expect(content.workspace.keys).toEqual([
			'lens',
			'showDone',
			'priority',
			'pipeline',
			'scope',
			'member',
		])
		// Every stored key reaches the count, the same parameters the lists read.
		for (const key of content.workspace.keys) {
			expect(content.workspace.count.url).toContain(`@workspace.${key}`)
		}
		expect(
			content.workspace.count.url.startsWith(
				'/apps/pipelinq/api/worklist/items?',
			),
		).toBe(true)
		expect(content.workspace.count.responsePath).toBe('items')
		// Each key is one the page's controls write.
		const written = JSON.stringify(page.config.widgets)
			.match(/"writes":"@workspace\.([a-zA-Z]+)"/g)
			.map((w) => w.split('.')[1].replace('"', ''))
		for (const key of content.workspace.keys) {
			expect(written).toContain(key)
		}
	})

	// Board PqMyWork: a 300px side column titled as side cards, and the
	// three ticket lists headed by what they hold instead of a link.
	it('draws the side column at the board width, with side-card titles', () => {
		expect(page.config.gridSideColumn).toEqual({ width: 300 })
		const track = (id) => page.config.layout.find((l) => l.widgetId === id).track
		expect(
			['my-answer-today', 'my-waiting-on-me', 'my-waiting-on-customer'].map(
				track,
			),
		).toEqual(['main', 'main', 'main'])
		expect(['my-week', 'my-start-here', 'my-saved-views'].map(track)).toEqual([
			'side',
			'side',
			'side',
		])
		expect(widget('my-week').titleTone).toBe('side')
		expect(widget('my-saved-views').titleTone).toBe('side')
	})

	it('heads each ticket list with what it holds', () => {
		expect(widget('my-answer-today').content.headerNote).toBe(
			'deadline is today or has passed',
		)
		expect(widget('my-waiting-on-me').content.headerNote).toBe(
			'the customer has replied',
		)
		expect(widget('my-waiting-on-customer').content.headerNote).toBe(
			'nothing to do until they reply',
		)
		expect(widget('my-answer-today').headerLink).toBeUndefined()
	})

	it('keeps the grid cells apart', () => {
		const layout = page.config.layout
		for (const a of layout) {
			for (const b of layout) {
				if (a === b) continue
				const overlap =
					a.gridX < b.gridX + b.gridWidth
					&& b.gridX < a.gridX + a.gridWidth
					&& a.gridY < b.gridY + b.gridHeight
					&& b.gridY < a.gridY + a.gridHeight
				expect(overlap, `${a.widgetId} / ${b.widgetId}`).toBe(false)
			}
		}
	})
})
