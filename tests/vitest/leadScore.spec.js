/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Lead score in the list and on the board (pipeline-lead-score-call-first).
 *
 * The drift test reads the REAL `x-openregister-calculations.qualificationScore`
 * expression the register ships (lib/Settings/pipelinq_register.json with the
 * lib/Settings/register.d fragments merged in file order), evaluates it for fixture
 * leads with a small evaluator of the operators it uses, and asserts the
 * browser explanation lists the same total. When somebody changes a weight in
 * the register and not in src/services/leadScore.js, this fails.
 *
 * @spec openspec/specs/lead-management/spec.md#requirement-a-person-can-see-why-a-lead-has-its-score-req-lscore-003
 * @spec openspec/specs/lead-management/spec.md#requirement-a-person-can-see-why-a-lead-has-its-score-req-lscore-003
 */

import { readdirSync, readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'
import {
	CALL_FIRST_SORT,
	compareCallFirst,
	criteriaSetFrom,
	criteriaSetProblems,
	criteriaSetToSave,
	defaultCriteriaSet,
	explainScore,
	isCallFirstSort,
	SCORE_CRITERIA,
	scoreBand,
} from '../../src/services/leadScore.js'

const settingsDir = resolve(__dirname, '../../lib/Settings')
const readJson = (file) => JSON.parse(readFileSync(file, 'utf8'))
function calculationIn(config) {
	return config?.components?.schemas?.lead?.configuration?.[
		'x-openregister-calculations'
	]?.qualificationScore
}
let calculation = calculationIn(
	readJson(resolve(settingsDir, 'pipelinq_register.json')),
)
for (const file of readdirSync(resolve(settingsDir, 'register.d'))
	.filter((f) => f.endsWith('.json'))
	.sort()) {
	const declared = calculationIn(
		readJson(resolve(settingsDir, 'register.d', file)),
	)
	if (declared?.expression) {
		calculation = { ...calculation, ...declared }
	}
}

/** A fixed now, so "within 30 days" does not depend on the day the test runs. */
const NOW = Date.parse('2026-12-08T12:00:00Z')

/**
 * Evaluate the JSON-logic subset the calculation uses. Unknown operators
 * throw, so a new operator in the register fails this test loudly.
 *
 * @param {*} node Expression node.
 * @param {object} lead The lead.
 * @return {*}
 */
function evaluate(node, lead) {
	if (node === null || typeof node !== 'object') return node
	const [op] = Object.keys(node)
	const args = node[op]
	const val = (i) => evaluate(args[i], lead)
	const ordered = (fn) =>
		val(0) !== null && val(1) !== null && fn(Number(val(0)), Number(val(1)))
	switch (op) {
		case 'prop':
			return lead[args] ?? null
		case '+':
			return args.reduce((sum, a) => sum + Number(evaluate(a, lead)), 0)
		case 'if':
			return val(0) ? val(1) : val(2)
		case 'gt':
			return ordered((a, b) => a > b)
		case 'gte':
			return ordered((a, b) => a >= b)
		case 'lte':
			return ordered((a, b) => a <= b)
		case 'ne':
			return val(0) !== val(1)
		case 'eq':
			return val(0) === val(1)
		case 'or':
			return args.some((a) => evaluate(a, lead))
		case 'and':
			return args.every((a) => evaluate(a, lead))
		case 'length': {
			const v = val(0)
			return v === null ? 0 : String(v).length
		}
		case 'dateDiff': {
			const date = (e) =>
				e === 'now'
					? NOW
					: (() => {
							const v = evaluate(e, lead)
							return v === null ? null : Date.parse(v)
						})()
			const from = date(args.from)
			const to = date(args.to)
			if (from === null || to === null || args.unit !== 'days') return null
			return Math.trunc((to - from) / 86400000)
		}
		default:
			throw new Error('operator not covered by the drift test: ' + op)
	}
}

const FIXTURES = [
	{ title: 'empty' },
	{ value: 5000, client: 'c-1', expectedCloseDate: '2026-12-20' },
	{
		value: 30000,
		client: 'c-1',
		contact: 'p-1',
		source: 'referral',
		expectedCloseDate: '2026-12-31',
		priority: 'urgent',
		description: 'Wants a demo',
	},
	{
		value: 12000,
		source: 'partner',
		priority: 'high',
		description: 'x',
		expectedCloseDate: '2027-03-01',
	},
	{
		value: 0,
		contact: 'p-2',
		source: 'website',
		priority: 'normal',
		expectedCloseDate: '2026-11-01',
	},
]

describe('the explanation matches the register calculation', () => {
	it('has one term per default criterion that is on', () => {
		expect(calculation.expression['+']).toHaveLength(SCORE_CRITERIA.length)
		expect(SCORE_CRITERIA).toHaveLength(6)
	})

	it.each(FIXTURES.map((f, i) => [i, f]))(
		'fixture %i totals the same',
		(_i, lead) => {
			expect(explainScore(lead, defaultCriteriaSet(), NOW).total).toBe(
				evaluate(calculation.expression, lead),
			)
		},
	)

	it('explains a lead with a value, a client and a close date this month as 35', () => {
		const { matched, total } = explainScore(
			FIXTURES[1],
			defaultCriteriaSet(),
			NOW,
		)
		expect(matched.map((c) => `${c.label} +${c.points}`)).toEqual([
			'Value present +10',
			'Client linked +15',
			'Expected close date within 30 days +10',
		])
		expect(total).toBe(35)
	})

	it('does not count a close date further out or in the past', () => {
		const labels = (lead) =>
			explainScore(lead, defaultCriteriaSet(), NOW).matched.map((c) => c.id)
		expect(labels(FIXTURES[3])).not.toContain('closeDateSoon')
		expect(labels(FIXTURES[4])).not.toContain('closeDateSoon')
	})
})

describe('the criteria an admin sets', () => {
	const custom = {
		criteria: [
			{ id: 'value', enabled: false, points: 10 },
			{ id: 'largeValue', enabled: true, points: 40 },
			{ id: 'client', enabled: true, points: 15 },
			{ id: 'source', enabled: true, points: 15 },
			{ id: 'closeDateSoon', enabled: true, points: 10 },
			{ id: 'priority', enabled: false, points: 10 },
			{ id: 'longDescription', enabled: true, points: 20 },
		],
		valueThreshold: 10000,
		qualifiedFrom: 50,
	}

	it('counts only the criteria that are on, with their points and the threshold', () => {
		const lead = {
			value: 12000,
			client: 'c',
			priority: 'urgent',
			description: 'x'.repeat(101),
		}
		const { matched, total } = explainScore(lead, custom, NOW)
		expect(matched.map((c) => [c.id, c.points])).toEqual([
			['largeValue', 40],
			['client', 15],
			['longDescription', 20],
		])
		expect(total).toBe(75)
	})

	it('does not count a description of exactly 100 characters', () => {
		expect(
			explainScore({ description: 'x'.repeat(100) }, custom, NOW).total,
		).toBe(0)
	})

	it('reads a stored set as JSON and fills what is missing from the defaults', () => {
		const set = criteriaSetFrom(
			JSON.stringify({
				criteria: [{ id: 'value', enabled: false, points: 3 }],
				valueThreshold: 5000,
				qualifiedFrom: 70,
			}),
		)
		expect(set.criteria[0]).toEqual({ id: 'value', enabled: false, points: 3 })
		expect(set.criteria[1]).toEqual({
			id: 'largeValue',
			enabled: true,
			points: 20,
		})
		expect(set.criteria).toHaveLength(7)
		expect(set.valueThreshold).toBe(5000)
		expect(set.qualifiedFrom).toBe(70)
	})

	it.each([null, '', 'not json', '{"criteria":"x"}'])(
		'reads %s as the defaults',
		(stored) => {
			expect(criteriaSetFrom(stored)).toEqual(defaultCriteriaSet())
		},
	)

	it('the defaults are the board: six of seven on, 25,000 euro, qualified from 60', () => {
		const set = defaultCriteriaSet()
		expect(set.criteria.filter((c) => c.enabled)).toHaveLength(6)
		expect(set.criteria.find((c) => c.id === 'longDescription').enabled).toBe(
			false,
		)
		expect(set.valueThreshold).toBe(25000)
		expect(set.qualifiedFrom).toBe(60)
	})
})

describe('the admin form checks', () => {
	const form = (over = {}) => ({
		criteria: defaultCriteriaSet().criteria.map((c) => ({
			...c,
			points: String(c.points),
		})),
		valueThreshold: '25000',
		qualifiedFrom: '60',
		...over,
	})

	it('accepts the defaults', () => {
		expect(criteriaSetProblems(form()).first).toBe('')
	})

	it('refuses points that are not a whole number from 0 to 100', () => {
		const f = form()
		f.criteria[0].points = '1.5'
		expect(criteriaSetProblems(f).first).toBe(
			'Points are a whole number from 0 to 100.',
		)
		f.criteria[0].points = '101'
		expect(criteriaSetProblems(f).first).toBe(
			'Points are a whole number from 0 to 100.',
		)
	})

	it('refuses more than 100 points together', () => {
		const f = form()
		f.criteria[0].points = '31'
		expect(criteriaSetProblems(f).first).toBe(
			'The criteria that are on add more than 100 points together.',
		)
	})

	it('refuses a negative threshold and a qualified-from above 100', () => {
		expect(
			criteriaSetProblems(form({ valueThreshold: '-1' })).valueThreshold,
		).not.toBe('')
		expect(
			criteriaSetProblems(form({ qualifiedFrom: '101' })).qualifiedFrom,
		).not.toBe('')
	})

	it('takes exactly 100 points together and points of exactly 100 or 0', () => {
		const f = form()
		f.criteria[0].points = '30'
		expect(criteriaSetProblems(f).first).toBe('')
		f.criteria[0].points = '100'
		f.criteria.slice(1).forEach((c) => {
			c.enabled = false
		})
		expect(criteriaSetProblems(f).first).toBe('')
		f.criteria[0].points = '0'
		expect(criteriaSetProblems(f).first).toBe('')
	})

	it('takes a threshold of exactly 0 and refuses an empty one', () => {
		expect(
			criteriaSetProblems(form({ valueThreshold: '0' })).valueThreshold,
		).toBe('')
		expect(
			criteriaSetProblems(form({ valueThreshold: '  ' })).valueThreshold,
		).toBe('The value threshold is an amount of 0 or more.')
	})

	it('sends numbers', () => {
		const body = criteriaSetToSave(form())
		expect(body.criteria[0]).toEqual({ id: 'value', enabled: true, points: 10 })
		expect(body.valueThreshold).toBe(25000)
		expect(body.qualifiedFrom).toBe(60)
	})
})

describe('score bands', () => {
	it.each([
		[85, 'high'],
		[70, 'high'],
		[69, 'medium'],
		[40, 'medium'],
		[39, 'low'],
		[10, 'low'],
		[0, 'low'],
		['55', 'medium'],
	])('%s is %s', (score, band) => {
		expect(scoreBand(score)).toBe(band)
	})

	it.each([null, undefined, '', 'abc'])('%s has no band', (score) => {
		expect(scoreBand(score)).toBeNull()
	})
})

describe('call first', () => {
	it('orders 85, 40, 10 with leads without a score last', () => {
		const leads = [
			{ id: 'b', qualificationScore: 40 },
			{ id: 'none', qualificationScore: null },
			{ id: 'c', qualificationScore: 10 },
			{ id: 'a', qualificationScore: 85 },
		]
		expect([...leads].sort(compareCallFirst).map((l) => l.id)).toEqual([
			'a',
			'b',
			'c',
			'none',
		])
	})

	it('breaks a tie with the lead updated longest ago', () => {
		const newer = {
			id: 'newer',
			qualificationScore: 50,
			'@self': { updated: '2026-09-20T10:00:00Z' },
		}
		const older = {
			id: 'older',
			qualificationScore: 50,
			'@self': { updated: '2026-09-01T10:00:00Z' },
		}
		expect([newer, older].sort(compareCallFirst).map((l) => l.id)).toEqual([
			'older',
			'newer',
		])
	})

	it('asks OpenRegister for score descending, then oldest update', () => {
		expect(CALL_FIRST_SORT).toEqual([
			{ key: 'qualificationScore', order: 'desc' },
			{ key: '@self.updated', order: 'asc' },
		])
	})

	it('recognises only its own sort, so the button un-presses on a column sort', () => {
		expect(isCallFirstSort(CALL_FIRST_SORT)).toBe(true)
		expect(isCallFirstSort([{ key: 'qualificationScore', order: 'desc' }])).toBe(
			false,
		)
		expect(
			isCallFirstSort([
				{ key: 'qualificationScore', order: 'asc' },
				{ key: '@self.updated', order: 'asc' },
			]),
		).toBe(false)
		expect(isCallFirstSort([])).toBe(false)
		expect(isCallFirstSort(undefined)).toBe(false)
	})
})
