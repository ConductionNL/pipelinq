// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The ticket call screen's side column is declared on the simple profile's
 * ticket page: the caller card finds the person by the address-book UID and
 * masks the phone, the case and history cards read the ticket's client, and
 * each card stays hidden while the ticket does not name what it reads.
 */

import { formatMasked } from '@conduction/nextcloud-vue/src/utils/builtInFormatters.js'
import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'

const simple = JSON.parse(
	readFileSync(resolve(__dirname, '../../src/menu-layout.simple.json'), 'utf8'),
)
const page = simple.pages.find((p) => p.id === 'TicketDetail')
function card(id) {
	return page.config.sideColumn.find((w) => typeof w === 'object' && w.id === id)
}

/**
 * Whether a visibleWhen rule shows for a ticket, for the ops the call cards use.
 *
 * @param {object} rule The visibleWhen rule.
 * @param {object} ticket The ticket's fields.
 * @return {boolean} True when the card shows.
 */
function shows(rule, ticket) {
	if (rule.all) {
		return rule.all.every((r) => shows(r, ticket))
	}
	const value = ticket[rule.field]
	if (rule.op === 'eq') {
		return value === rule.value
	}
	if (rule.op === 'notEmpty') {
		return value !== undefined && value !== null && value !== ''
	}
	throw new Error('unexpected op ' + rule.op)
}

const callCards = ['call-person', 'call-cases', 'call-history']

describe('ticket call screen side column', () => {
	/**
	 * @spec openspec/specs/ticket-call-screen/spec.md#scenario-a-call-from-a-known-entrepreneur
	 */
	it('shows the caller by address-book UID with the phone masked, the open cases and three earlier contact moments', () => {
		const ticket = {
			ticketType: 'interaction',
			contactsUid: 'uid-tim',
			client: 'c-1',
		}
		const person = card('call-person')
		const phone = person.content.fields.find((f) => f.path === 'phone')
		const history = card('call-history')

		expect(callCards.every((id) => shows(card(id).visibleWhen, ticket))).toBe(
			true,
		)
		expect(person.content.source.filter).toEqual({
			contactsUid: '@object.contactsUid',
			type: 'person',
		})
		expect(phone).toMatchObject({ format: 'masked', reveal: true })
		expect(card('call-cases').content.endpointSource.url).toBe(
			'/apps/pipelinq/api/clients/@object.client/cases',
		)
		expect(card('call-cases').content.endpointSource.params.status).toBe('open')
		expect(history.content.limit).toBe(3)
		expect(history.content.filter.ticketType).toBe('interaction')
	})

	/**
	 * @spec openspec/specs/ticket-call-screen/spec.md#scenario-a-call-from-a-known-entrepreneur
	 */
	it('masks the phone to its last four digits and shows the company the ticket names', () => {
		const ticket = { ticketType: 'interaction', contactsUid: 'uid-tim', client: 'c-1' }
		const phone = card('call-person').content.fields.find((f) => f.path === 'phone')
		expect(phone.formatterOptions?.visible ?? 4).toBe(4)
		expect(formatMasked('0612345678', null, null, phone.formatterOptions)).toBe('*****5678')

		const company = card('side-cm-client')
		expect(shows(company.visibleWhen, ticket)).toBe(true)
		expect(company.content.source).toMatchObject({ register: 'pipelinq', schema: 'client', id: '@object.client' })
		const lead = company.content.fields.find((f) => f.as === 'lead')
		expect(lead.title).toEqual([{ path: 'name' }])
		expect(lead.subtitle[0]).toMatchObject({ path: 'type', map: { organization: 'Organisation' } })
	})

	/**
	 * @spec openspec/specs/ticket-call-screen/spec.md#scenario-a-ticket-without-a-client
	 */
	it('shows no caller card for a ticket without a client and without a UID', () => {
		const ticket = { ticketType: 'interaction' }

		expect(callCards.map((id) => shows(card(id).visibleWhen, ticket))).toEqual([
			false,
			false,
			false,
		])
	})
})
