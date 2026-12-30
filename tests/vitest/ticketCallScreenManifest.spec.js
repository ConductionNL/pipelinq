/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The ticket call screen is declared in the manifest: the quick-add widget
 * posts a note and a task to the linked case, each gated on the agent's right
 * to update that case, and the knowledge base widget suggests on the
 * conversation's subjects. Read from the shipped manifest.
 */

import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'

const manifest = JSON.parse(
	readFileSync(resolve(__dirname, '../../src/manifest.json'), 'utf8'),
)

/**
 * The first object anywhere in the manifest with this id.
 *
 * @param {*} node The manifest or a part of it.
 * @param {string} id The widget or action id.
 * @return {object|null} The object, or null.
 */
function byId(node, id) {
	if (Array.isArray(node)) {
		for (const item of node) {
			const found = byId(item, id)
			if (found) {
				return found
			}
		}
		return null
	}
	if (node && typeof node === 'object') {
		if (node.id === id) {
			return node
		}
		for (const value of Object.values(node)) {
			const found = byId(value, id)
			if (found) {
				return found
			}
		}
	}
	return null
}

const quickAdd = byId(manifest, 'ticket-quick-add')
const action = (id) => quickAdd.content.actions.find((a) => a.id === id)

describe('ticket call screen quick add', () => {
	/**
	 * @spec openspec/specs/ticket-call-screen/spec.md#scenario-note-on-the-case
	 */
	it('posts a note to the notes endpoint of the linked case, only when the ticket names a case', () => {
		const note = action('note-on-case')

		expect(note.type).toBe('open-form')
		expect(note.label).toBe('Note on the case')
		expect(note.requires.action).toBe('update')
		expect(note.endpoint).toEqual({
			url: '/apps/openregister/api/objects/@config.caseRegister/@config.caseSchema/@object.caseReference/notes',
			method: 'POST',
		})
		expect(note.formProperties.message.required).toBe(true)
		expect(note.visibleWhen).toEqual({ field: 'caseReference', op: 'notEmpty' })
	})

	/**
	 * @spec openspec/specs/ticket-call-screen/spec.md#scenario-no-right-on-the-case
	 */
	it('checks the right to update the case and says why a note is not allowed', () => {
		for (const [id, reason] of [
			['note-on-case', 'You may not add notes to this case.'],
			['task-on-case', 'You may not add tasks to this case.'],
		]) {
			const entry = action(id)
			expect(entry.requires, id).toEqual({
				register: '@config.caseRegister',
				schema: '@config.caseSchema',
				action: 'update',
			})
			expect(entry.requiresReason, id).toBe(reason)
		}
	})

	it('offers a new request for the same client, gated on the right to create requests', () => {
		const request = action('new-request')

		expect(request.props).toMatchObject({
			ticketType: 'request',
			client: '@object.client',
			parentTicket: '@objectId',
		})
		expect(request.requires).toBe(true)
		expect(request.requiresReason).toBe('You may not create requests.')
	})
})

describe('ticket call screen knowledge base', () => {
	/**
	 * @spec openspec/specs/ticket-call-screen/spec.md#scenario-subjects-of-the-call
	 */
	it('suggests on the title, the disposition subject and the open request, under its caption', () => {
		const kb = byId(manifest, 'ticket-kb')
		const from = kb.content.suggestFrom

		expect(from[0]).toBe('@object.title')
		expect(from[1]).toBe('@object.disposition_subject')
		expect(from[2]).toMatchObject({
			register: 'pipelinq',
			schema: 'ticket',
			filter: {
				client: '@object.client',
				ticketType: 'request',
				status: { in: ['new', 'in_progress'] },
			},
			path: 'title',
		})
		expect(kb.content.suggestCaption).toBe(
			'Found on the subjects of this conversation',
		)
	})
})
