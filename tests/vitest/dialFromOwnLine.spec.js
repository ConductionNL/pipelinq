/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The lead page's client card and the contact page header carry a "Dial from
 * my line" action beside the phone number they show. Both are manifest
 * actions: they post only the number to `/api/cti/dial-line/calls` (the server
 * reads the agent's extension from their own line) and show only while
 * `/api/cti/dial-line` says the agent's line is on. The tests read the manifest
 * the pages render, and the route the actions call.
 *
 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-36.1
 */

import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'

const root = resolve(__dirname, '../..')
const manifest = JSON.parse(readFileSync(resolve(root, 'src/manifest.json'), 'utf8'))
const routes = readFileSync(resolve(root, 'appinfo/routes.php'), 'utf8')
const nl = JSON.parse(
	readFileSync(resolve(root, 'l10n/source/nl.json'), 'utf8'),
).translations

const DIAL_URL = '/apps/pipelinq/api/cti/dial-line/calls'
const LINE_ON = {
	endpoint: '/apps/pipelinq/api/cti/dial-line',
	field: 'enabled',
	op: 'eq',
	value: true,
}

/**
 * A page by id.
 *
 * @param {string} id The page id.
 * @return {object|undefined} The page.
 */
function page(id) {
	return manifest.pages.find((p) => p.id === id)
}

/**
 * The shared shape of a dial action.
 *
 * @param {object} action The action.
 * @param {string} token The token that names the number to dial.
 */
function expectDialAction(action, token) {
	expect(action).toBeTruthy()
	expect(action.type).toBe('api-call')
	expect(action.method).toBe('POST')
	expect(action.url).toBe(DIAL_URL)
	// Only the number: the extension is the server's to read from the agent's line.
	expect(action.payload).toEqual({ targetNumber: token })
	expect(nl[action.label]).toBeTruthy()
	expect(nl[action.successMessage]).toBeTruthy()
	expect(nl[action.errorMessage]).toBeTruthy()
}

describe('Dial from my line', () => {
	it('sits on the lead page client card, beside its phone, while the line is on', () => {
		const card = page('LeadDetail').config.widgets.find(
			(w) => w.id === 'side-client',
		)
		expect(
			card.content.fields.some(
				(f) => f.path === 'phone' && f.format === 'phone',
			),
		).toBe(true)

		const action = card.content.actions.find((a) => a.id === 'dial-client')
		expectDialAction(action, '@source.phone')
		expect(action.visibleWhen).toEqual(LINE_ON)
	})

	it('sits in the contact header beside Call, for a contact with a phone, while the line is on', () => {
		const actions = page('ContactDetail').config.headerActions
		const call = actions.findIndex((a) => a.id === 'call')
		const dial = actions.findIndex((a) => a.id === 'dial')
		expect(dial).toBe(call + 1)

		expectDialAction(actions[dial], '@object.phone')
		expect(actions[dial].visibleWhen.all).toEqual([
			{ field: 'phone', op: 'notEmpty' },
			LINE_ON,
		])
	})

	it('calls a route the app declares', () => {
		expect(routes).toMatch(
			/'ownLineDial#call',\s*'url' => '\/api\/cti\/dial-line\/calls',\s*'verb' => 'POST'/,
		)
	})
})
