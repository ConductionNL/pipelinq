/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The SLA policies in words (board PqAdmin, SLA-beleid) and the changes
 * between two versions of a policy, as the server records them.
 *
 * @spec openspec/specs/sla-engine-and-escalation/spec.md#requirement-an-admin-keeps-the-sla-policies-on-the-admin-page
 */

import { describe, expect, it, vi } from 'vitest'

vi.hoisted(() => {
	globalThis.t = (app, text, vars = {}) =>
		String(text).replace(/\{(\w+)\}/g, (m, k) =>
			k in vars ? String(vars[k]) : m,
		)
	globalThis.n = (app, one, many, count) =>
		(count === 1 ? one : many).replace('%n', String(count))
})

const {
	changeLabel,
	changeSummary,
	durationLabel,
	escalationLabel,
	historyEntries,
	notifyLabel,
	parseDuration,
	policyChanges,
	reactionTarget,
	resolutionTarget,
	toDuration,
	withDurations,
} = await import('../../src/services/slaPolicies.js')

const URGENT = {
	id: 'p-urgent',
	name: 'Urgent',
	targets: [
		{ kind: 'acknowledgement', duration: 'PT30M', calendar: 'business-hours' },
		{ kind: 'firstResponse', duration: 'PT1H', calendar: 'business-hours' },
		{ kind: 'resolution', duration: 'PT8H', calendar: 'business-hours' },
	],
	escalationChain: [
		{ triggerAt: 0.5, notify: 'team-lead', channel: 'email' },
		{ triggerAt: 0.8, notify: 'manager', channel: 'email' },
	],
}

describe('durations', () => {
	it('parses and writes one-unit ISO durations', () => {
		expect(parseDuration('PT4H')).toEqual({ amount: 4, unit: 'hours' })
		expect(parseDuration('P1D')).toEqual({ amount: 1, unit: 'days' })
		expect(parseDuration('P4W')).toEqual({ amount: 4, unit: 'weeks' })
		expect(parseDuration('PT45M')).toEqual({ amount: 45, unit: 'minutes' })
		expect(parseDuration('P1DT4H')).toBeNull()
		expect(parseDuration(undefined)).toBeNull()
		expect(toDuration(32, 'hours')).toBe('PT32H')
		expect(toDuration(2, 'days')).toBe('P2D')
		expect(toDuration(4, 'weeks')).toBe('P4W')
		expect(toDuration(15, 'minutes')).toBe('PT15M')
		expect(toDuration(3, 'unknown')).toBe('PT3H')
	})

	it('reads working time under a business calendar, clock time otherwise', () => {
		expect(durationLabel('PT1H', 'business-hours')).toBe('1 working hour')
		expect(durationLabel('PT40H', 'extended-business-hours')).toBe(
			'40 working hours',
		)
		expect(durationLabel('P1D', 'business-hours')).toBe('1 working day')
		expect(durationLabel('PT4H', '24x7')).toBe('4 hours')
		expect(durationLabel('P2D', '24x7')).toBe('2 days')
		expect(durationLabel('P4W', 'business-hours')).toBe('4 weeks')
		expect(durationLabel('PT30M', 'business-hours')).toBe('30 minutes')
		expect(durationLabel('P1DT4H', '24x7')).toBe('P1DT4H')
		expect(durationLabel('', '24x7')).toBe('')
	})
})

describe('a policy in words', () => {
	it('takes first response as reaction, else acknowledgement', () => {
		expect(reactionTarget(URGENT).duration).toBe('PT1H')
		expect(reactionTarget({ targets: [URGENT.targets[0]] }).duration).toBe(
			'PT30M',
		)
		expect(reactionTarget({})).toBeNull()
		expect(resolutionTarget(URGENT).duration).toBe('PT8H')
	})

	it('names the escalation steps with who and when', () => {
		expect(escalationLabel(URGENT.escalationChain)).toBe(
			'team lead at 50%, manager at 80%',
		)
		expect(escalationLabel([])).toBe('None')
		expect(escalationLabel(undefined)).toBe('None')
		expect(notifyLabel('assignee')).toBe('handler')
		expect(notifyLabel('director')).toBe('director')
		expect(notifyLabel('customer')).toBe('customer')
		expect(notifyLabel('webhook')).toBe('webhook')
		expect(notifyLabel('other')).toBe('other')
	})
})

describe('changing a policy', () => {
	it('sets the reaction and resolution durations, adding a missing target', () => {
		const changed = withDurations(URGENT, {
			reaction: 'PT2H',
			resolution: 'PT16H',
		})
		expect(reactionTarget(changed).duration).toBe('PT2H')
		expect(resolutionTarget(changed).duration).toBe('PT16H')
		expect(URGENT.targets[1].duration).toBe('PT1H')

		const added = withDurations(
			{
				name: 'Nieuw',
				targets: [{ kind: 'resolution', duration: 'P1D', calendar: '24x7' }],
			},
			{ reaction: 'PT4H', resolution: '' },
		)
		expect(added.targets).toEqual([
			{ kind: 'resolution', duration: 'P1D', calendar: '24x7' },
			{ kind: 'firstResponse', duration: 'PT4H', calendar: '24x7' },
		])
		expect(withDurations(undefined, { resolution: 'PT8H' }).targets).toEqual([
			{ kind: 'resolution', duration: 'PT8H', calendar: 'business-hours' },
		])
	})

	it('lists the changes as the server records them', () => {
		const after = withDurations(URGENT, {
			reaction: 'PT1H',
			resolution: 'PT32H',
		})
		expect(policyChanges(URGENT, after)).toEqual([
			{ field: 'resolution', from: 'PT8H', to: 'PT32H' },
		])

		const renamed = {
			...URGENT,
			name: 'Spoed',
			escalationChain: [
				URGENT.escalationChain[0],
				{ triggerAt: 1, notify: 'director' },
			],
		}
		expect(policyChanges(URGENT, renamed)).toEqual([
			{ field: 'name', from: 'Urgent', to: 'Spoed' },
			{ field: 'escalation', from: 'manager@0.8', to: '' },
			{ field: 'escalation', from: '', to: 'director@1' },
		])
		expect(
			policyChanges({ targets: [{ kind: 'callback', duration: 'PT2H' }] }, {}),
		).toEqual([{ field: 'callback', from: 'PT2H', to: '' }])
		expect(policyChanges(URGENT, URGENT)).toEqual([])
	})

	it('says each change in words', () => {
		expect(
			changeLabel(
				{ field: 'resolution', from: 'PT40H', to: 'PT32H' },
				'business-hours',
			),
		).toBe('resolution from 40 to 32 working hours')
		expect(
			changeLabel(
				{ field: 'firstResponse', from: '', to: 'PT4H' },
				'business-hours',
			),
		).toBe('reaction set to 4 working hours')
		expect(
			changeLabel({ field: 'callback', from: 'PT2H', to: '' }, '24x7'),
		).toBe('callback removed')
		expect(
			changeLabel(
				{ field: 'acknowledgement', from: 'PT1H', to: 'PT2H' },
				'24x7',
			),
		).toBe('acknowledgement from 1 to 2 hours')
		expect(
			changeLabel({ field: 'other', from: 'PT1H', to: 'PT2H' }, '24x7'),
		).toBe('other from 1 to 2 hours')
		// Different units keep both: the reader must see the unit change.
		expect(
			changeLabel(
				{ field: 'resolution', from: 'PT40H', to: 'P3D' },
				'business-hours',
			),
		).toBe('resolution from 40 working hours to 3 working days')
		expect(changeLabel({ field: 'name', from: 'Urgent', to: 'Spoed' }, '')).toBe(
			'renamed from Urgent',
		)
		// A first save has no previous name: the history says the policy was created, not "renamed from {from}".
		expect(changeLabel({ field: 'name', from: '', to: 'Standaard' }, '')).toBe(
			'created',
		)
		expect(
			changeLabel({ field: 'escalation', from: '', to: 'team-lead@0.8' }, ''),
		).toBe('escalation to team lead at 80% added')
		expect(
			changeLabel({ field: 'escalation', from: 'manager@0.8', to: '' }, ''),
		).toBe('escalation to manager at 80% removed')
		expect(
			changeSummary(
				'Standaard',
				[{ field: 'resolution', from: 'PT40H', to: 'PT32H' }],
				'business-hours',
			),
		).toBe('Standaard: resolution from 40 to 32 working hours')
		expect(changeSummary('Standaard', [], '')).toBe(
			'Standaard: saved without changes',
		)
		expect(changeSummary('Standaard', undefined, '')).toBe(
			'Standaard: saved without changes',
		)
	})
})

describe('the history of the policies', () => {
	it('merges every policy history, newest first', () => {
		const policies = [
			{
				...URGENT,
				history: [
					{
						at: '2026-09-12T10:00:00Z',
						actor: 'anouk',
						actorName: 'Anouk Bakker',
						justification: 'Afspraak met de directie',
						changes: [
							{ field: 'escalation', from: '', to: 'manager@0.8' },
						],
					},
				],
			},
			{
				name: 'Standaard',
				targets: [
					{
						kind: 'resolution',
						duration: 'PT40H',
						calendar: 'business-hours',
					},
				],
				history: [
					{
						at: '2026-06-03T10:00:00Z',
						actor: 'anouk',
						justification: 'Nieuwe servicenormen',
						changes: [
							{ field: 'firstResponse', from: 'PT8H', to: 'PT4H' },
						],
					},
					null,
				],
			},
			{ name: 'Leeg' },
		]
		expect(historyEntries(policies)).toEqual([
			{
				key: 'p-urgent-0',
				at: '2026-09-12T10:00:00Z',
				actorName: 'Anouk Bakker',
				justification: 'Afspraak met de directie',
				summary: 'Urgent: escalation to manager at 80% added',
			},
			{
				key: 'Standaard-0',
				at: '2026-06-03T10:00:00Z',
				actorName: 'anouk',
				justification: 'Nieuwe servicenormen',
				summary: 'Standaard: reaction from 8 to 4 working hours',
			},
		])
		expect(historyEntries(undefined)).toEqual([])
	})
})
