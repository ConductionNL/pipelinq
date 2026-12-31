// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Board PqSegmentBuilder: the segment editor groups its rules. The Segments
 * form (manifest config since segment-form-dialog-as-manifest-config) makes
 * `rules` nc-vue's conditionGroup field with pipelinq's fields and operators;
 * SegmentEstimate keeps the debounced preview (segmentEstimate.spec.js), and a
 * stored `rules` that is not a group reads as one AND group (design D3).
 *
 * The marketing-ui scenarios are asserted here at the component boundary:
 * the editor itself (radios, captions, Add group on the root only, NOT as a
 * locked row) is nc-vue's and has its own tests there.
 *
 * @spec openspec/specs/marketing-ui/spec.md#requirement-a-segment-groups-its-rules
 */

import { existsSync, readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it, vi } from 'vitest'

globalThis.t = (app, text) => text
vi.mock('@nextcloud/l10n', () => ({ translate: (app, text) => text }))

const { segmentConditionFields, segmentConditionOperators } =
	await import('../../src/services/segmentForm.js')
const { cloneTree, tally } = await import('../../src/services/segmentRules.js')
const { segmentOperatorsFor } =
	await import('../../src/services/segmentOperators.js')

const FIELDS = [
	{ value: 'place', label: 'Place', type: 'string' },
	{ value: 'industry', label: 'Industry', type: 'string' },
	{
		value: 'pipelinqLastContactAt',
		label: 'Last contact',
		type: 'string',
		format: 'date',
	},
]

const PLACE = { field: 'place', operator: 'equals', value: 'Zuiddrecht' }
const BOARD_TREE = {
	type: 'AND',
	children: [
		PLACE,
		{
			type: 'OR',
			children: [
				{ field: 'industry', operator: 'equals', value: 'horeca' },
				{ field: 'industry', operator: 'equals', value: 'detailhandel' },
			],
		},
		{ field: 'pipelinqLastContactAt', operator: 'after', value: '2025-11-01' },
	],
}

describe('cloneTree reads stored rules as one group (D3)', () => {
	it('keeps a group, upper-casing its type', () => {
		expect(cloneTree({ type: 'or', children: [PLACE] })).toEqual({
			type: 'OR',
			children: [PLACE],
		})
		expect(cloneTree(BOARD_TREE)).toEqual(BOARD_TREE)
		expect(cloneTree(BOARD_TREE)).not.toBe(BOARD_TREE)
	})

	it('reads a bare condition as an AND group of it', () => {
		expect(cloneTree(PLACE)).toEqual({ type: 'AND', children: [PLACE] })
	})

	it('reads a list of nodes as an AND group of them', () => {
		const list = [PLACE, { type: 'OR', children: [PLACE] }]
		expect(cloneTree(list)).toEqual({ type: 'AND', children: list })
	})

	it('reads children without a type as an AND group', () => {
		expect(cloneTree({ children: [PLACE] })).toEqual({
			type: 'AND',
			children: [PLACE],
		})
	})

	it('reads empty or missing rules as an empty AND group', () => {
		for (const empty of [null, undefined, '', {}, []]) {
			expect(cloneTree(empty)).toEqual({ type: 'AND', children: [] })
		}
	})

	it('counts an empty inner group as unfinished', () => {
		expect(
			tally({ type: 'AND', children: [PLACE, { type: 'OR', children: [] }] })
				.unfinished,
		).toBe(1)
		expect(tally(BOARD_TREE)).toEqual({ leaves: 4, unfinished: 0 })
	})
})

describe('the operators pipelinq passes', () => {
	it('keeps SegmentService names, with before and after on a date field', () => {
		expect(segmentOperatorsFor(FIELDS[0]).map((o) => o.value)).toEqual([
			'equals',
			'notEquals',
			'contains',
		])
		expect(segmentOperatorsFor(FIELDS[2]).map((o) => o.value)).toEqual([
			'equals',
			'notEquals',
			'contains',
			'before',
			'after',
		])
		expect(
			segmentOperatorsFor({ type: 'integer' }).map((o) => o.value),
		).toContain('greaterThanOrEqual')
		expect(segmentOperatorsFor(undefined).map((o) => o.value)).toEqual([
			'equals',
			'notEquals',
			'contains',
		])
	})
})

describe('the Segments form declares the group editor', () => {
	const page = JSON.parse(
		readFileSync(
			resolve(__dirname, '../../src/manifest.d/75-marketing-blasts.json'),
			'utf8',
		),
	).pages.find((p) => p.id === 'Segments')
	const rules = page.config.fieldOverrides.rules

	it("makes the rules nc-vue's condition group with pipelinq's fields and operators and one level of groups", () => {
		expect(rules.widget).toBe('conditionGroup')
		expect(rules.required).toBe(true)
		expect(rules.conditionGroup).toEqual({
			fields: 'segmentConditionFields',
			operators: 'segmentConditionOperators',
			maxDepth: 1,
		})
		expect(rules.hintWidget).toBe('SegmentEstimate')
	})

	it("offers the fields of the chosen audience and SegmentService's operator names", () => {
		expect(
			segmentConditionFields({ entityType: 'customer' }).map((f) => f.value),
		).toContain('industry')
		expect(
			segmentConditionFields({ entityType: 'contact' }).map((f) => f.value),
		).toContain('email')
		expect(segmentConditionFields({}).map((f) => f.value)).toEqual(
			segmentConditionFields({ entityType: 'contact' }).map((f) => f.value),
		)
		expect(segmentConditionOperators(FIELDS[2]).map((o) => o.value)).toContain(
			'after',
		)
	})

	it('sets the audience on create only, and a new audience empties the rules', () => {
		expect(page.config.fieldOverrides.entityType.readOnlyOnEdit).toBe(true)
		expect(page.config.fieldOverrides.entityType.clearsOnChange).toEqual([
			'rules',
		])
	})

	it('saves through POST and PATCH /api/segments, the path that validates the rules', () => {
		expect(page.config.saveEndpoint).toEqual({
			create: '/apps/pipelinq/api/segments',
			update: '/apps/pipelinq/api/segments/{id}',
			fields: ['name', 'description', 'entityType', 'rules'],
			errorField: 'rules',
		})
		expect(page.slots).toBeUndefined()
	})
})

describe('the old editor is gone', () => {
	it('removes SegmentRuleNode', () => {
		expect(
			existsSync(
				resolve(__dirname, '../../src/components/SegmentRuleNode.vue'),
			),
		).toBe(false)
	})

	it('removes SegmentFormDialog and SegmentBuilder: the form is manifest config', () => {
		expect(
			existsSync(
				resolve(__dirname, '../../src/dialogs/SegmentFormDialog.vue'),
			),
		).toBe(false)
		expect(
			existsSync(
				resolve(__dirname, '../../src/components/SegmentBuilder.vue'),
			),
		).toBe(false)
	})
})
