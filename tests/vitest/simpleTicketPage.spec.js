// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The ticket page in the simple structure.
 *
 * The page gets its simple shape from an overlay in
 * `src/menu-layout.simple.json`. An overlay that names something that does
 * not exist changes nothing and says nothing, so every name in it is checked
 * here against the thing it names: the schema's lifecycle, the schema's
 * properties, the registry, the icons and the translations. The stage, the
 * menu groups and the pills are resolved with the library's own functions.
 *
 * @spec openspec/specs/ticket-detail-page/spec.md
 */

import { buildManifest } from '@conduction/nextcloud-vue/src/utils/buildManifest.js'
import {
	groupMenuEntries,
	normalisePinnedAction,
	resolveNextStep,
	resolvePill,
	stageEntry,
	stageOf,
} from '@conduction/nextcloud-vue/src/utils/detailActionModel.js'
import { evaluateVisibleWhenLocal } from '@conduction/nextcloud-vue/src/utils/visibleWhen.js'
import { execFileSync } from 'child_process'
import fs from 'fs'
import os from 'os'
import path from 'path'
import { describe, expect, it, vi } from 'vitest'
import { h } from 'vue'
import { applyMenuModules } from '../../src/utils/menuModules.js'
import { buildProfiledManifest } from '../../src/utils/structureProfile.js'
import { ticketConversation } from '../../src/utils/ticketConversation.js'

// The library barrel does not load outside a bundler. The stand-in draws what
// it is handed, so the section's own work (which ticket, which messages,
// read only) is what the mount below sees.
vi.mock('@conduction/nextcloud-vue', () => ({
	CnConversationThread: {
		name: 'CnConversationThread',
		props: { messages: Array, allowReply: Boolean },
		render() {
			return h('div', [
				...this.messages.map((message) =>
					h('p', `${message.side}:${message.text}`),
				),
				this.allowReply ? h('textarea') : null,
			])
		},
	},
}))
vi.mock('@nextcloud/l10n', () => ({ translate: (app, text) => text }))

const ROOT = path.resolve(__dirname, '../..')
const read = (...parts) => fs.readFileSync(path.join(ROOT, ...parts), 'utf8')
const readJson = (...parts) => JSON.parse(read(...parts))

const fragments = fs
	.readdirSync(path.join(ROOT, 'src', 'manifest.d'))
	.filter((name) => name.endsWith('.json'))
	.sort()
	.map((name) => readJson('src', 'manifest.d', name))
const fullFile = readJson('src', 'menu-layout.json')
const simpleFile = readJson('src', 'menu-layout.simple.json')
const registrySource = read('src', 'registry.js')
const iconsSource = read('src', 'icons.js')
const en = readJson('l10n', 'source', 'en.json').translations
const nl = readJson('l10n', 'source', 'nl.json').translations

const manifest = () => readJson('src', 'manifest.json')
function build(file) {
	return buildProfiledManifest(buildManifest, manifest(), fragments, file)
}
const pageOf = (built) => built.pages.find((page) => page.id === 'TicketDetail')
const simple = pageOf(build(applyMenuModules(simpleFile, []))).config
const full = pageOf(build(fullFile))

/** The ticket schema: every fragment that adds to it, merged. */
const registerDir = path.join(ROOT, 'lib', 'Settings', 'register.d')
const ticketFragments = fs
	.readdirSync(registerDir)
	.filter((name) => name.endsWith('.json'))
	.map((name) => readJson('lib', 'Settings', 'register.d', name))
	.map((file) => file.components?.schemas?.ticket)
	.filter(Boolean)
const ticketProperties = Object.assign(
	{},
	...ticketFragments.map((fragment) => fragment.properties || {}),
)
const lifecycle = ticketFragments.find(
	(fragment) => fragment.configuration?.['x-openregister-lifecycle'],
).configuration['x-openregister-lifecycle']
const STATUSES = ticketProperties.status.enum
const TYPES = ticketProperties.ticketType.enum

const actionsById = Object.fromEntries(
	simple.headerActions.map((action) => [action.id, action]),
)
function visible(action, ticket) {
	return (
		!action.visibleWhen || evaluateVisibleWhenLocal(action.visibleWhen, ticket)
	)
}
/** The action a ticket's primary button runs, or null when it has none. */
function primaryFor(ticket) {
	const pinned = normalisePinnedAction(
		stageEntry(simple.primaryActionByStage, stageOf(ticket, simple.stageField)),
		'cn-stage-primary',
	)
	const action = pinned && actionsById[pinned.id]
	return action && visible(action, ticket) ? action : null
}

describe('the full structure', () => {
	it("keeps today's ticket page, to the letter", () => {
		expect(full).toEqual(
			manifest().pages.find((page) => page.id === 'TicketDetail'),
		)
		// The header actions on the full page are Link to a client
		// (website-submissions-link-to-client, shown while the ticket has no
		// client), Make a letter (work-letter-from-filinq-template, shown only
		// with filinq), and Pass on
		// (ticket-handover-history), which passes it to a colleague with a
		// note for the History tab. Review this call
		// (contact-moments-call-review) shows for the call review group on a
		// ticket with a recording. Then Lock and Unlock (platform-record-lock),
		// one of which shows at a time. Take this chat and End chat
		// (requests-web-chat-and-bot) show on a website chat ticket only.
		expect(full.config.headerActions.map((action) => action.id)).toEqual([
			'link-to-client',
			'make-letter',
			'web-chat-take',
			'web-chat-end',
			'pass-on',
			'review-call',
			'lock-record',
			'unlock-record',
		])
		// Assign to me (detail-pages-read-at-a-glance) sets the assignee and
		// changes no status. It is the ticket schema's declared action, which
		// OpenRegister lists, checks and runs (object-actions-declared-and-run).
		expect(full.config.actionsFrom).toBe('openregister')
		expect(full.config.actionsInclude).toEqual(['assign-to-me'])
		expect(full.config.sideColumn).toBeUndefined()
	})
})

describe('the header, as DqCase draws it', () => {
	it('reads the list as a text breadcrumb, has no type eyebrow, sits in a card and shows the tabs as the folder tabs of the board', () => {
		const interaction = { field: 'ticketType', op: 'eq', value: 'interaction' }
		expect(simple.breadcrumb).toEqual([
			{
				label: 'Questions and reports',
				route: 'Tickets',
				visibleWhen: { ...interaction, op: 'neq' },
			},
			{
				label: 'Contact moments',
				route: 'Tickets',
				query: { ticketType: 'interaction' },
				currentField: 'reference',
				separator: '/',
				visibleWhen: interaction,
			},
		])
		expect(simple.showTypeEyebrow).toBe(false)
		expect(simple.headerCard).toBe(true)
		const tabs = simple.widgets.find((widget) => widget.id === 'ticket-panels')
		expect(tabs.content.variant).toBeUndefined()
		expect(simple.follow).toBe(false)
		expect(simple.favourite).toBe(false)
		expect(simple.headerMeta).toBe('{channel} · received {occurredAt|longdate}')
		// Board PqTicketLocked: a finished ticket says when it was finished, before the received lines.
		expect(simple.headerMetaWhen[0].text).toBe(
			'by phone · finished {resolvedAt|longdate}',
		)
		expect(
			simple.headerMetaWhen.find((entry) =>
				entry.text.startsWith('by phone · received'),
			).text,
		).toBe('by phone · received {occurredAt|longdate}')
		// The full page declares none of it, so it renders as before.
		for (const key of ['breadcrumb', 'showTypeEyebrow', 'headerCard']) {
			expect(full.config[key], key).toBeUndefined()
		}
	})
})

describe('the status actions', () => {
	// Status changes only: Assign to me runs the ticket schema's declared
	// assign-to-me through OpenRegister and leaves the status alone.
	const transitions = simple.headerActions.filter(
		(action) => action.type === 'api-call' && action.url.endsWith('/transition'),
	)

	it("include Assign to me, OpenRegister's declared action, which changes no status", () => {
		expect(actionsById['assign-to-me']).toMatchObject({
			type: 'object-action',
			action: 'assign-to-me',
		})
		// No errorMessage: a refusal shows OpenRegister's reason.
		expect(actionsById['assign-to-me'].url).toBeUndefined()
		expect(actionsById['assign-to-me'].errorMessage).toBeUndefined()
	})

	it('are transitions of the ticket lifecycle, posted to the transition endpoint', () => {
		expect(transitions.length).toBeGreaterThan(4)
		for (const action of transitions) {
			expect(action.url, action.id).toBe(
				'/apps/openregister/api/objects/@objectId/transition',
			)
			expect(action.method, action.id).toBe('POST')
			expect(
				Object.keys(lifecycle.transitions),
				`${action.id}: ${action.payload.action}`,
			).toContain(action.payload.action)
		}
		expect(lifecycle.field).toBe(simple.stageField)
	})

	it('show only on a status their transition can leave', () => {
		for (const action of transitions) {
			const from = lifecycle.transitions[action.payload.action].from
			const shownOn = STATUSES.filter((status) =>
				TYPES.some((ticketType) => visible(action, { status, ticketType })),
			)
			expect(shownOn.length, action.id).toBeGreaterThan(0)
			for (const status of shownOn) {
				expect(from, `${action.id} shows on ${status}`).toContain(status)
			}
		}
	})

	it('offer each ticket type its own way to finish', () => {
		const finishing = (ticket) =>
			transitions
				.filter((action) => action.group === 'Finish')
				.filter((action) => visible(action, ticket))
				.map((action) => action.id)
		const at = (ticketType) => finishing({ status: 'in_progress', ticketType })
		expect(at('request')).toEqual(['ticket-complete', 'ticket-reject'])
		expect(at('complaint')).toEqual(['ticket-resolve', 'ticket-reject'])
		expect(at('interaction')).toEqual(['ticket-close', 'ticket-reject'])
		// A finished ticket offers no status action at all.
		for (const status of lifecycle.final) {
			for (const ticketType of TYPES) {
				expect(
					transitions.filter((action) =>
						visible(action, { status, ticketType }),
					),
					`${status} ${ticketType}`,
				).toEqual([])
			}
		}
	})
})

describe('the primary button', () => {
	it('names the next step from the status', () => {
		for (const stage of Object.keys(simple.primaryActionByStage)) {
			expect(STATUSES, stage).toContain(stage)
			expect(
				actionsById[simple.primaryActionByStage[stage]],
				stage,
			).toBeTruthy()
		}
		const request = (status) => primaryFor({ status, ticketType: 'request' })
		expect(request('new').id).toBe('ticket-start')
		expect(request('in_progress').id).toBe('ticket-answer')
		expect(request('awaiting_customer').id).toBe('ticket-answer')
		for (const status of lifecycle.final) {
			expect(request(status), status).toBeNull()
		}
	})

	it('is absent on a contact moment in progress, which keeps Close in the menu', () => {
		const moment = { status: 'in_progress', ticketType: 'interaction' }
		expect(primaryFor(moment)).toBeNull()
		expect(visible(actionsById['ticket-close'], moment)).toBe(true)
		// A new contact moment can still be taken on.
		expect(primaryFor({ status: 'new', ticketType: 'interaction' }).id).toBe(
			'ticket-start',
		)
	})

	it('opens the answer dialog, which is CustomerReplySection and nothing else', () => {
		const answer = actionsById['ticket-answer']
		expect(answer).toMatchObject({
			type: 'open-modal',
			target: 'TicketAnswerDialog',
		})
		expect(registrySource).toMatch(
			/TicketAnswerDialog: \{\s+kind: 'modal',\s+component: TicketAnswerDialog,/,
		)
		const dialog = read('src', 'dialogs', 'TicketAnswerDialog.vue')
		expect(dialog).toMatch(/<CustomerReplySection\s+v-if="ticketId"/)
		expect(dialog).toContain(':objectId="ticketId"')
		expect(dialog).toContain('inDialog')
		expect(dialog).toContain("emit('cn:page:refresh', {})")
	})
})

describe('the what-now card', () => {
	const card = (ticket) =>
		resolveNextStep(simple.nextStep, ticket, simple.stageField)

	it('names a checklist for every stage that has a primary button, on fields the ticket has', () => {
		expect(Object.keys(simple.nextStep.stages).sort()).toEqual(
			Object.keys(simple.primaryActionByStage).sort(),
		)
		for (const [stage, entry] of Object.entries(simple.nextStep.stages)) {
			expect(STATUSES, stage).toContain(stage)
			expect(lifecycle.final, stage).not.toContain(stage)
			expect(entry.title, stage).toBeTruthy()
			expect(entry.after, stage).toBeTruthy()
			expect(entry.checklist.length, stage).toBeGreaterThan(0)
			for (const item of entry.checklist) {
				// Done is read from a field, never written as a literal or a guess.
				expect(
					Object.keys(item).filter((key) =>
						['done', 'doneWhen', 'doneField'].includes(key),
					),
					item.label,
				).toEqual(['doneField'])
				expect(ticketProperties[item.doneField], item.doneField).toBeTruthy()
			}
		}
	})

	it('ticks what the ticket already holds and leaves the rest to the button', () => {
		const fresh = card({ status: 'new', ticketType: 'request', client: 'c1' })
		expect(fresh.title).toBe('What now? Step 1: new')
		expect(fresh.items.map((item) => [item.label, item.done])).toEqual([
			['A handler is assigned', false],
			['The customer is known', true],
		])
		expect(primaryFor({ status: 'new', ticketType: 'request' }).id).toBe(
			'ticket-start',
		)
		const waiting = (portalReplies) =>
			card({
				status: 'awaiting_customer',
				ticketType: 'request',
				portalReplies,
			})
		expect(waiting([]).items[0].done).toBe(false)
		expect(waiting([{ text: 'Yes, that is right.' }]).items[0].done).toBe(true)
	})

	it('is absent on a finished ticket', () => {
		for (const status of lifecycle.final) {
			expect(card({ status, ticketType: 'request' }), status).toBeNull()
		}
	})
})

describe('the quick actions and the menu', () => {
	it('pin at most three declared actions', () => {
		expect(simple.quickActions.length).toBeLessThanOrEqual(3)
		for (const id of simple.quickActions) {
			expect(actionsById[id], id).toBeTruthy()
		}
	})

	it('logs a contact moment on this ticket in its own dialog (board PqTicketLogContact)', () => {
		expect(actionsById['ticket-log-contact']).toMatchObject({
			type: 'open-modal',
			target: 'ContactLogDialog',
		})
	})

	it('group the rest, and hide nothing behind an admin flag', () => {
		const pinned = new Set([
			...simple.quickActions,
			...Object.values(simple.primaryActionByStage),
		])
		const entries = simple.headerActions.filter(
			(action) => !pinned.has(action.id),
		)
		const groups = groupMenuEntries(entries, actionsById, { isAdmin: false })
		expect(groups.map((group) => group.label)).toEqual(['Status', 'Finish'])
		expect(groups.flatMap((group) => group.entries)).toHaveLength(entries.length)
		expect(simple.headerActions.some((action) => action.adminOnly)).toBe(false)
	})
})

describe('the pills and the side column', () => {
	it('give every status and every type a label', () => {
		for (const status of STATUSES) {
			const pill = resolvePill(simple.statusPill, { status })
			expect(pill.label, status).not.toBe(status)
		}
		for (const ticketType of TYPES) {
			const pill = resolvePill(simple.typePill, { ticketType })
			expect(pill.label, ticketType).not.toBe(ticketType)
		}
		expect(Object.keys(simple.statusPill.labels).sort()).toEqual(
			[...STATUSES].sort(),
		)
	})

	it('show the customer, the deadline, the linked case and what is related, from fields the ticket has', () => {
		expect(
			simple.sideColumn.map((card) =>
				typeof card === 'string' ? card : card.id,
			),
		).toEqual([
			'call-person',
			'side-cm-client',
			'side-cm-handling',
			'side-cm-case',
			'call-cases',
			'call-history',
			'side-cm-colleagues',
			'side-cm-follow-up',
			'side-customer',
			'side-deadline',
			'side-case',
			'side-related',
			'ticket-web-chat',
			'ticket-resident-view',
		])
		for (const card of simple.sideColumn.filter(
			(item) => typeof item !== 'string' && item.type === 'data',
		)) {
			expect(card.type).toBe('data')
			expect(card.content.editable).toBe(false)
			for (const field of card.content.include) {
				expect(ticketProperties[field], `${card.id}: ${field}`).toBeTruthy()
			}
		}
	})
})

describe('the body', () => {
	const widgetIds = simple.widgets.map((widget) => widget.id)

	it('is one tabs widget over the full width, with at most five tabs showing', () => {
		// Above the strip only the locked line (platform-record-lock), which shows on a locked ticket.
		expect(simple.layout.map((cell) => cell.widgetId)).toEqual([
			'ticket-locked',
			'ticket-panels',
		])
		expect(simple.layout[1]).toMatchObject({
			widgetId: 'ticket-panels',
			gridX: 0,
			gridWidth: 12,
		})
		const panels = simple.widgets.find((widget) => widget.id === 'ticket-panels')
		expect(panels.type).toBe('tabs')
		expect(panels.content.maxVisibleTabs).toBe(5)
		for (const tab of panels.content.tabs) {
			// A tab holds one widget, or a stack of them (`widgetIds`).
			for (const id of tab.widgetIds || [tab.widgetId]) {
				expect(widgetIds, tab.label).toContain(id)
			}
		}
	})

	it('keeps every widget the page had, as a tab', () => {
		const panels = simple.widgets.find((widget) => widget.id === 'ticket-panels')
		const tabbed = panels.content.tabs.flatMap(
			(tab) => tab.widgetIds || [tab.widgetId],
		)
		// The strip itself is the page's own, given the board's four tabs.
		// A banner the simple layout places above the strip is not a tab.
		// A card the simple layout puts in the side column (the website chat)
		// is not a tab either.
		const placed = [
			...simple.layout.map((cell) => cell.widgetId),
			...simple.sideColumn.map((card) =>
				typeof card === 'string' ? card : card.id,
			),
		]
		// The full page's links side card (ticket-related) is not carried: the
		// simple side column has its own Related card (side-related), and the
		// Related tab shows ticket-related-all (board PqTicketRelated).
		const dropped = ['ticket-related']
		const children = full.config.widgets.filter(
			(widget) =>
				widget.id !== 'ticket-panels'
				&& !placed.includes(widget.id)
				&& !dropped.includes(widget.id),
		)
		for (const widget of children) {
			expect(tabbed, widget.id).toContain(widget.id)
			if (
				[
					'ticket-decision-routes',
					'ticket-data',
					'ticket-contactmoments',
				].includes(widget.id)
			) {
				// The widgets the simple page changes: see the tests below.
				continue
			}
			expect(simple.widgets.find((item) => item.id === widget.id)).toEqual(
				widget,
			)
		}
		expect(
			simple.widgets.filter((widget) => widget.id === 'ticket-panels'),
		).toHaveLength(1)
	})

	it('offers Convert to case once: in the Case section, not again on the Decisions tab', () => {
		const head = (config) =>
			config.widgets.find((widget) => widget.id === 'ticket-decision-routes')
		const section = (config) =>
			(config.widgets || []).filter(
				(item) => item.type === 'RequestConversionWidget',
			)
		// The simple page has the Case section, so the tab's head leaves it out.
		expect(section(simple)).toHaveLength(1)
		expect(head(simple).content.convert).toBe(false)
		expect(head(simple).type).toBe('TicketDecisionRoutesWidget')
		// The full page has no Case section, so the tab's head offers it.
		expect(section(full.config)).toHaveLength(0)
		expect(head(full.config).content.convert).toBeUndefined()
		// The widget reads the switch from its content; the action shows by default.
		expect(registrySource).toContain('hideConvert: content.convert === false')
	})

	it('carries one Contact moments list, the one with Log contact, and the grouped Related tab', () => {
		// The manifest declares ticket-contactmoments too (#4792); the simple
		// page's own must not share its id with it, or the first one found,
		// without the board's Log contact button, is the one drawn.
		const lists = simple.widgets.filter(
			(widget) => widget.id === 'ticket-contactmoments',
		)
		expect(lists).toHaveLength(1)
		expect(lists[0].content).toMatchObject({
			allowCreate: true,
			addLabel: 'Log contact',
			addPlacement: 'header',
		})
		expect(
			simple.widgets.find((widget) => widget.id === 'ticket-related'),
		).toBeUndefined()
		const panels = simple.widgets.find((widget) => widget.id === 'ticket-panels')
		const related = panels.content.tabs.find((tab) => tab.label === 'Related')
		expect(related.widgetId).toBe('ticket-related-all')
		expect(
			simple.widgets.find((widget) => widget.id === 'ticket-related-all'),
		).toEqual(
			full.config.widgets.find((widget) => widget.id === 'ticket-related-all'),
		)
	})

	it('lists the contact moments logged on this ticket, which is what Log contact writes', () => {
		const list = simple.widgets.find(
			(widget) => widget.id === 'ticket-contactmoments',
		)
		// ContactLogDialog saves ticketType interaction with parentTicket the ticket's id.
		expect(list.content.filter).toEqual({
			parentTicket: '@objectId',
			ticketType: 'interaction',
		})
		for (const column of list.content.columns) {
			expect(ticketProperties[column.key], column.key).toBeTruthy()
		}
	})

	it('stacks the details, the conversation, the dossier, the Woo request and the case in the Overview tab', () => {
		const panels = simple.widgets.find((widget) => widget.id === 'ticket-panels')
		expect(panels.content.tabs.map((tab) => tab.label)).toEqual([
			'Overview',
			'Overview',
			'Contact moments',
			'Tasks',
			'Related',
			'Decisions',
			'Call',
			'History',
		])
		expect(panels.content.tabs[1].widgetIds).toEqual([
			'ticket-data',
			'ticket-conversation',
			'ticket-dossier',
			'ticket-woo',
			'ticket-case',
		])
		const counted = panels.content.tabs.filter(
			(tab) => tab.countFrom === 'widget',
		)
		expect(counted.map((tab) => tab.label)).toEqual([
			'Contact moments',
			'Tasks',
			'Related',
		])
		const data = simple.widgets.find((widget) => widget.id === 'ticket-data')
		expect(data.content.columns).toBe(2)
		for (const key of data.content.include) {
			expect(ticketProperties[key], key).toBeTruthy()
		}
	})

	it('moves every section into a tab except the suggested colleagues, and drops only the answer box', () => {
		expect(simple.bodyWidgets.map((section) => section.id)).toEqual([
			'routing-suggestions',
		])
		const moved = {
			'dossier-snapshot': [
				'ticket-dossier',
				'DossierSnapshotWidget',
				'DossierSnapshotSection',
			],
			'woo-conversion': [
				'ticket-woo',
				'WooConversionWidget',
				'QuestionConversionSection',
			],
			'resident-view': [
				'ticket-resident-view',
				'ResidentViewWidget',
				'ResidentViewSection',
			],
		}
		for (const section of full.config.bodyWidgets) {
			if (
				section.id === 'customer-reply'
				|| section.id === 'routing-suggestions'
			) {
				continue
			}
			const [id, type, component] = moved[section.id]
			expect(section.component).toBe(component)
			const widget = simple.widgets.find((item) => item.id === id)
			expect(widget.type, section.id).toBe(type)
			expect(registrySource).toMatch(
				new RegExp(
					`\\n\\t${type}: \\{\\s+kind: 'widget',\\s+component: sectionWidget\\(\\s+'${type}',\\s+${component},`,
				),
			)
		}
		for (const [id, type] of [
			['ticket-conversation', 'TicketConversationWidget'],
			['ticket-case', 'RequestConversionWidget'],
		]) {
			expect(simple.widgets.find((item) => item.id === id).type).toBe(type)
		}
		expect(registrySource).toMatch(
			/sectionWidget\(\s+'TicketConversationWidget',\s+TicketConversationSection,\s+\(\) => \(\{\}\),\s+\{ card: true, context: true \},/,
		)
	})

	it('offers convert to case through the section that asks first whether it can', () => {
		const source = read(
			'src',
			'views',
			'requests',
			'RequestConversionSection.vue',
		)
		expect(registrySource).toContain(
			'({ objectId }) => ({ requestId: objectId })',
		)
		expect(source).toContain('requestId: {')
		expect(read('appinfo', 'routes.php')).toContain(
			"'/api/handoff/request/{id}/convert-to-case'",
		)
	})
})

/**
 * Board PqContactMoment: a contact moment (ticketType interaction) is read on
 * the same page with its own cards, and a request keeps its own.
 *
 * @spec openspec/specs/ticket-detail-page/spec.md#requirement-a-contact-moment-has-its-own-overview-on-the-ticket-page
 */
describe('the contact moment (board PqContactMoment)', () => {
	const MOMENT = {
		ticketType: 'interaction',
		status: 'in_progress',
		client: 'c-1',
		parentTicket: 't-0',
	}
	const REQUEST = { ticketType: 'request', status: 'in_progress' }
	const widgetById = Object.fromEntries(
		simple.widgets.map((widget) => [widget.id, widget]),
	)
	const tabs = simple.widgets.find((widget) => widget.id === 'ticket-panels')
		.content.tabs
	const cardOf = (entry) => (typeof entry === 'string' ? widgetById[entry] : entry)
	const shows = (item, ticket) =>
		!item.visibleWhen || evaluateVisibleWhenLocal(item.visibleWhen, ticket)
	const overviewOf = (ticket) =>
		tabs.filter((tab) => tab.label === 'Overview' && shows(tab, ticket))
	const registerFile = readJson('lib', 'Settings', 'pipelinq_register.json')
	const schemaProperties = (slug) =>
		Object.assign(
			{},
			registerFile.components.schemas[slug]?.properties || {},
			...fs
				.readdirSync(registerDir)
				.filter((name) => name.endsWith('.json'))
				.map(
					(name) =>
						readJson('lib', 'Settings', 'register.d', name).components
							?.schemas?.[slug]?.properties || {},
				),
		)

	it("shows the contact details, the notes and the request it was about in the Overview, and none of the request's cards", () => {
		expect(overviewOf(MOMENT)).toHaveLength(1)
		// Under the board's one panel: the quick adds into the case and the knowledge base on the call's subjects (call-screen-side-column).
		expect(overviewOf(MOMENT)[0].widgetIds).toEqual([
			'contact-overview',
			'ticket-quick-add',
			'ticket-kb',
		])
		expect(overviewOf(REQUEST)).toHaveLength(1)
		expect(
			overviewOf(REQUEST)[0].widgetIds.filter((id) =>
				shows(widgetById[id], REQUEST),
			),
		).toEqual([
			'ticket-data',
			'ticket-conversation',
			'ticket-dossier',
			'ticket-woo',
			'ticket-case',
		])
	})

	it("draws the Overview as the board's one panel: three headed sections with a rule between them", () => {
		const panel = widgetById['contact-overview']
		expect(panel.type).toBe('sections')
		// No title of its own: the open tab names the panel, so it draws no heading row.
		expect(panel.title).toBeUndefined()
		expect(panel.content.cards).not.toBe(true)
		expect(panel.content.dividers).not.toBe(false)
		expect(
			panel.content.sections.map((section) => [
				section.title,
				section.widgetId,
			]),
		).toEqual([
			['Contact details', 'contact-details'],
			['Conversation notes', 'contact-notes'],
			['About this request', 'contact-request'],
		])
		// The section heading names the notes; their label stays for screen readers only.
		expect(widgetById['contact-notes'].content.hideLabel).toBe(true)
		// A contact moment that belongs to no request leaves that section out.
		expect(
			shows(widgetById['contact-request'], { ...MOMENT, parentTicket: null }),
		).toBe(false)
	})

	it('draws the side cards of the board, and a request keeps its own', () => {
		const ids = (ticket) =>
			simple.sideColumn
				.map(cardOf)
				.filter((card) => shows(card, ticket))
				.map((card) => card.id)
		expect(ids(MOMENT)).toEqual([
			'side-cm-client',
			'side-cm-handling',
			'side-cm-case',
			'call-cases',
			'call-history',
			'side-cm-colleagues',
			'side-cm-follow-up',
		])
		// The caller's card shows once the contact moment names the caller's address-book UID (call-screen-side-column).
		expect(ids({ ...MOMENT, contactsUid: 'u-1' })[0]).toBe('call-person')
		expect(ids(REQUEST)).toEqual([
			'side-customer',
			'side-deadline',
			'side-case',
			'side-related',
			'ticket-resident-view',
		])
	})

	it('reads fields the ticket has', () => {
		const ticket = schemaProperties('ticket')
		const paths = []
		const collect = (value) => {
			if (Array.isArray(value)) {
				value.forEach(collect)
			} else if (value && typeof value === 'object') {
				if (typeof value.path === 'string' && !value.source) {
					paths.push(value.path)
				}
				Object.values(value).forEach(collect)
			}
		}
		for (const id of ['contact-details', 'side-cm-handling', 'side-cm-case']) {
			collect(
				(cardOf(id) || simple.sideColumn.find((card) => card.id === id))
					.content.fields,
			)
		}
		for (const path of paths) {
			expect(ticket[path], path).toBeTruthy()
		}
		expect(ticket[widgetById['contact-notes'].content.field]).toBeTruthy()
	})

	it("names the call's own subject, else the request's category", () => {
		const subject = widgetById['contact-details'].content.fields.find(
			(field) => field.key === 'subject',
		)
		expect(subject.path).toBeUndefined()
		expect(subject.firstOf).toEqual(['disposition_subject', 'category'])
		const ticket = schemaProperties('ticket')
		for (const name of subject.firstOf) {
			expect(ticket[name], name).toBeTruthy()
		}
	})

	it('offers outcomes the ticket schema knows, saved with their own button', () => {
		const outcome = widgetById['contact-notes'].content.outcome
		expect(widgetById['contact-notes'].type).toBe('record-notes')
		expect(outcome.saveLabel).toBe('Note the outcome')
		const allowed = schemaProperties('ticket')[outcome.field].enum
		for (const option of outcome.options) {
			expect(allowed, option.value).toContain(option.value)
		}
	})

	it('draws the request it was about as one linked card ending on its status pill, as the board', () => {
		const lead = widgetById['contact-request'].content.fields.find(
			(field) => field.as === 'lead',
		)
		expect(lead.card).toBe(true)
		expect(lead.route).toEqual({
			name: 'TicketDetail',
			params: { id: '@object.parentTicket' },
		})
		expect(lead.pill.path).toBe('status')
		expect(lead.pill.variantMap.in_progress).toBe('purple')
		const allowed = schemaProperties('ticket').status.enum
		for (const value of Object.keys(lead.pill.map)) {
			expect(allowed, value).toContain(value)
		}
		// The status is on the pill and the card is the link: no separate row or foot link.
		expect(
			widgetById['contact-request'].content.fields.some(
				(field) => field.label === 'Status',
			),
		).toBe(false)
		expect(widgetById['contact-request'].content.link).toBeUndefined()
	})

	it('puts the outcome under the save status, as the board', () => {
		expect(widgetById['contact-notes'].content.outcomeBelow).toBe(true)
	})

	it('says how long the request has waited and that nobody holds it, as the board', () => {
		const lead = widgetById['contact-request'].content.fields.find(
			(field) => field.as === 'lead',
		)
		const age = lead.subtitle.find((part) => part.format === 'days-since')
		expect(age.path).toBe('occurredAt')
		expect(nl[age.phrase]).toBe('wacht {n} dagen')
		expect(nl[age.phraseOne]).toBe('wacht 1 dag')
		const handler = lead.subtitle.find((part) => part.path === 'assignee')
		expect(nl[handler.empty]).toBe('niet toegewezen')
		expect(lead.subtitle.indexOf(age)).toBeLessThan(
			lead.subtitle.indexOf(handler),
		)
	})

	it('makes noting the outcome the primary button of the notes', () => {
		expect(widgetById['contact-notes'].content.outcome.saveVariant).toBe(
			'primary',
		)
	})

	it('states in bold that a contact moment has no customer to answer, above how to finish it', () => {
		const stages = simpleFile.pages.find((page) => page.id === 'TicketDetail')
			.config.nextStep.variants[0].stages
		for (const [stage, entry] of Object.entries(stages)) {
			expect(entry.afterTitle, stage).toBe(
				'A contact moment has no customer to answer.',
			)
			expect(entry.after, stage).toBe(
				'Close it via More, Close the contact moment.',
			)
		}
	})

	it('shows the suggested colleagues on a contact moment once, in the side column', () => {
		const section = simple.bodyWidgets.find(
			(entry) => entry.id === 'routing-suggestions',
		)
		expect(evaluateVisibleWhenLocal(section.visibleWhen, MOMENT)).toBe(false)
		expect(evaluateVisibleWhenLocal(section.visibleWhen, REQUEST)).toBe(true)
	})

	it('plans a callback as a callback task on this contact moment', () => {
		const followUp = simple.sideColumn.find(
			(card) => card.id === 'side-cm-follow-up',
		)
		const task = schemaProperties('crmTask')
		expect(followUp.content.schema).toBe('crmTask')
		expect(followUp.content.filter).toEqual({
			contactMoment: '@objectId',
			type: 'callbackRequest',
			status: 'open',
		})
		expect(followUp.content.footerAction.props.contactMoment).toBe('@objectId')
		for (const field of [
			...Object.keys(followUp.content.filter),
			...followUp.content.footerAction.includeFields,
		]) {
			expect(task[field], field).toBeTruthy()
		}
	})

	it("names the caller's number, the client's preference and the earlier contacts on the client card", () => {
		const card = simple.sideColumn.find(
			(entry) => entry.id === 'side-cm-client',
		).content
		const client = schemaProperties('client')
		const ticket = schemaProperties('ticket')
		const calledFrom = card.fields.find((field) => field.label === 'Called from')
		expect(calledFrom.from).toBe('object')
		expect(ticket[calledFrom.path], calledFrom.path).toBeTruthy()
		const preference = card.fields.find((field) => field.key === 'preference')
		for (const part of preference.parts) {
			expect(client[part.path], part.path).toBeTruthy()
		}
		expect(card.link.label).toBe('Client page, {count} earlier contacts')
		expect(card.link.fallbackLabel).toBe('Client page')
		for (const key of Object.keys(card.link.countFrom.filter)) {
			expect(ticket[key.replace(/\[.*\]$/, '')], key).toBeTruthy()
		}
	})

	it('saves the contact moment with a case through the filing endpoint, until it has one', () => {
		const action = simple.sideColumn.find((entry) => entry.id === 'side-cm-case')
			.content.actions[0]
		const routes = read('appinfo', 'routes.php')
		expect(action.endpoint).toEqual({
			url: '/apps/pipelinq/api/contact-moments/@objectId/cases',
			method: 'POST',
		})
		expect(routes).toContain(
			"'url' => '/api/contact-moments/{momentId}/cases', 'verb' => 'POST'",
		)
		expect(Object.keys(action.formProperties)).toEqual(['caseId'])
		expect(action.fieldOverrides.caseId.resource).toMatchObject({
			register: 'dossiq',
			schema: 'case',
		})
		expect(
			evaluateVisibleWhenLocal(action.visibleWhen, { caseReference: '' }),
		).toBe(true)
		expect(
			evaluateVisibleWhenLocal(action.visibleWhen, { caseReference: 'c-1' }),
		).toBe(false)
	})

	it('writes when it happened with the time', () => {
		const when = widgetById['contact-details'].content.fields.find(
			(field) => field.key === 'when',
		)
		expect(when.format).toBe('longdatetime')
	})

	it('has its own what-now steps on fields the ticket has, and no primary button', () => {
		const variant = simple.nextStep.variants.find((entry) =>
			evaluateVisibleWhenLocal(entry.when, MOMENT),
		)
		const card = resolveNextStep(
			{ ...simple.nextStep, ...variant },
			MOMENT,
			simple.stageField,
		)
		expect(card.items.map((item) => [item.label, item.done])).toEqual([
			['The customer is known', true],
			['Linked to the request it was about', true],
			['The outcome is noted', false],
		])
		for (const item of variant.stages.in_progress.checklist) {
			expect(ticketProperties[item.doneField], item.doneField).toBeTruthy()
		}
		expect(
			simple.nextStep.variants.some((entry) =>
				evaluateVisibleWhenLocal(entry.when, REQUEST),
			),
		).toBe(false)
		expect(primaryFor(MOMENT)).toBeNull()
	})
})

describe('the words', () => {
	it('exist in English and Dutch for every label the overlay adds', () => {
		const overlay = simpleFile.pages.find((page) => page.id === 'TicketDetail')
		const words = new Set()
		const collect = (value, key) => {
			if (Array.isArray(value)) {
				value.forEach((item) => collect(item, key))
			} else if (value && typeof value === 'object') {
				for (const [name, inner] of Object.entries(value)) {
					collect(
						inner,
						name === 'labels' ? 'label' : key === 'label' ? key : name,
					)
				}
			} else if (
				typeof value === 'string'
				&& [
					'label',
					'title',
					'formTitle',
					'successMessage',
					'group',
					'moreLabel',
					'ariaLabel',
					'emptyText',
					'after',
					'afterTitle',
					'hint',
				].includes(key)
			) {
				words.add(value)
			}
		}
		const { _note, ...rest } = overlay
		collect(rest, '')
		expect(words.size).toBeGreaterThan(30)
		for (const word of words) {
			expect(en[word], `en "${word}"`).toBeTruthy()
			expect(nl[word], `nl "${word}"`).toBeTruthy()
		}
		expect(nl['Take on']).toBe('In behandeling nemen')
		expect(nl['Answer the customer']).toBe('De klant beantwoorden')
		expect(nl['Close the ticket']).toBe('Afsluiten')
	})

	it('use icons the app registers', () => {
		for (const item of [...simple.headerActions, ...simple.widgets]) {
			if (item.icon) {
				expect(iconsSource, item.id).toContain(`\n\t${item.icon},\n`)
			}
		}
	})
})

describe('the built page', () => {
	it('validates against the manifest schema the installed library ships', () => {
		const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'pipelinq-ticket-'))
		const file = path.join(dir, 'manifest.json')
		fs.writeFileSync(
			file,
			JSON.stringify(build(applyMenuModules(simpleFile, []))),
		)
		try {
			execFileSync(
				'node',
				[path.join(ROOT, 'tests', 'validate-manifest.js')],
				{
					env: { ...process.env, APP_MANIFEST: file },
					stdio: 'pipe',
				},
			)
		} catch (error) {
			throw new Error(`${error.stdout}\n${error.stderr}`, { cause: error })
		} finally {
			fs.rmSync(dir, { recursive: true, force: true })
		}
	}, 60_000)
})

describe('the conversation', () => {
	it('puts replies and answers in one thread, oldest first', () => {
		expect(
			ticketConversation({
				portalReplies: [
					{
						message: 'Second question',
						createdAt: '2026-10-03T10:00:00Z',
					},
					{ message: 'First question', createdAt: '2026-10-01T10:00:00Z' },
				],
				portalAnswers: [
					{ message: 'First answer', createdAt: '2026-10-02T10:00:00Z' },
				],
				customerMessage: 'First answer',
			}).map((message) => [message.side, message.text]),
		).toEqual([
			['them', 'First question'],
			['us', 'First answer'],
			['them', 'Second question'],
		])
	})

	it('adds an answer saved before answers were kept with their moment', () => {
		expect(
			ticketConversation({
				portalReplies: [
					{ message: 'Hello', createdAt: '2026-10-01T10:00:00Z' },
				],
				customerMessage: ' We are on it. ',
			}),
		).toEqual([
			{
				id: 'them-0',
				text: 'Hello',
				time: '2026-10-01T10:00:00Z',
				side: 'them',
			},
			{ id: 'us-current', text: 'We are on it.', time: '', side: 'us' },
		])
	})

	it('is empty for a ticket without messages, and skips entries that are not messages', () => {
		expect(ticketConversation(null)).toEqual([])
		expect(ticketConversation({})).toEqual([])
		expect(
			ticketConversation({
				portalReplies: [null, 'text', { message: '  ' }, { createdAt: 'x' }],
				portalAnswers: 'no list',
			}),
		).toEqual([])
	})

	it('is read from fields the ticket has', () => {
		for (const field of ['portalReplies', 'portalAnswers', 'customerMessage']) {
			expect(ticketProperties[field], field).toBeTruthy()
		}
	})
})

describe('the conversation section', () => {
	it('draws the thread from the ticket the page holds, and nothing for a contact moment', async () => {
		const { mount } = await import('@vue/test-utils')
		const { ref } = await import('vue')
		const { default: Section } =
			await import('../../src/components/TicketConversationSection.vue')
		const context = ref({
			object: {
				ticketType: 'request',
				portalReplies: [
					{ message: 'Where is my permit?', createdAt: '2026-10-01' },
				],
				portalAnswers: [
					{ message: 'It is on its way.', createdAt: '2026-10-02' },
				],
			},
		})
		const wrapper = mount(Section, {
			global: { provide: { cnSectionContext: context } },
		})
		expect(wrapper.find('[data-testid="ticket-conversation"]').exists()).toBe(
			true,
		)
		expect(wrapper.text()).toContain('them:Where is my permit?')
		expect(wrapper.text()).toContain('us:It is on its way.')
		expect(wrapper.find('textarea').exists()).toBe(false)

		// The page reloaded after an answer: the thread follows.
		context.value = {
			object: { ...context.value.object, customerMessage: 'Sent today.' },
		}
		await wrapper.vm.$nextTick()
		expect(wrapper.text()).toContain('us:Sent today.')

		context.value = { object: { ticketType: 'interaction' } }
		await wrapper.vm.$nextTick()
		expect(wrapper.find('[data-testid="ticket-conversation"]').exists()).toBe(
			false,
		)
	})
})
