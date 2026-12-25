/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Task templates as OpenRegister record templates of pipelinq's crmTask
 * (task-templates-admin): which rows are task templates, the form and its
 * problems, the body OpenRegister keeps, and what a template fills in.
 *
 * @spec openspec/specs/callback-management/spec.md#requirement-an-admin-keeps-the-task-templates-on-the-admin-page-req-tta-001
 */

import { describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/router', () => ({
	generateUrl: (path, vars = {}) =>
		path.replace(/\{(\w+)\}/g, (whole, key) => vars[key] ?? whole),
}))

const {
	fillsOf,
	formOf,
	taskTemplatesOf,
	templateId,
	templateProblem,
	templateToSave,
	templatesUrl,
	termDays,
	termValue,
	usesKey,
	usesOf,
	usesRequest,
	valuesOf,
} = await import('../../src/services/taskTemplateAdmin.js')

const VERGUNNING = {
	uuid: 'a1',
	name: 'Terugbellen over vergunningsstatus',
	register: 'pipelinq',
	schema: 'crmTask',
	values: {
		type: 'callbackRequest',
		priority: 'normal',
		assigneeGroupId: 'vergunningen',
		subject: 'Status vergunning',
	},
}

describe('taskTemplateAdmin', () => {
	it('addresses the record templates of OpenRegister', () => {
		expect(templatesUrl()).toBe('/apps/openregister/api/record-templates')
		expect(templatesUrl('a1')).toBe('/apps/openregister/api/record-templates/a1')
	})

	it('reads a template id from uuid or id', () => {
		expect(templateId({ uuid: 'u' })).toBe('u')
		expect(templateId({ id: 7 })).toBe('7')
		expect(templateId(null)).toBe('')
	})

	it('keeps only pipelinq crmTask templates, by name', () => {
		const rows = taskTemplatesOf({
			results: [
				{ ...VERGUNNING, name: 'Zeta' },
				{
					uuid: 'b',
					name: 'Melding',
					register: 'pipelinq',
					schema: 'ticket',
					values: {},
				},
				{
					uuid: 'c',
					name: 'Alpha',
					register: 'pipelinq',
					schema: 'crmTask',
					values: {},
				},
				{ name: 'Zonder id', register: 'pipelinq', schema: 'crmTask' },
				null,
			],
		})
		expect(rows.map((row) => row.name)).toEqual(['Alpha', 'Zeta'])
		expect(taskTemplatesOf([VERGUNNING])).toHaveLength(1)
		expect(taskTemplatesOf('nonsense')).toEqual([])
	})

	it('puts a template in the form and back as a public crmTask template', () => {
		const form = formOf(VERGUNNING)
		expect(form).toEqual({
			name: 'Terugbellen over vergunningsstatus',
			type: 'callbackRequest',
			priority: 'normal',
			assigneeGroupId: 'vergunningen',
			deadline: '',
			subject: 'Status vergunning',
			description: '',
		})
		expect(templateToSave({ ...form, name: '  Terugbellen  ' })).toEqual({
			name: 'Terugbellen',
			register: 'pipelinq',
			schema: 'crmTask',
			isPublic: true,
			values: {
				type: 'callbackRequest',
				priority: 'normal',
				assigneeGroupId: 'vergunningen',
				subject: 'Status vergunning',
			},
		})
	})

	it('reads an empty form for a new template or a broken one', () => {
		expect(formOf(null)).toEqual({
			name: '',
			type: '',
			priority: '',
			assigneeGroupId: '',
			deadline: '',
			subject: '',
			description: '',
		})
		expect(formOf({ name: 'X', values: 'broken' }).subject).toBe('')
		expect(formOf({ name: 'X', values: { priority: 3 } }).priority).toBe('')
	})

	it('names the first problem of a form', () => {
		const ok = formOf(VERGUNNING)
		expect(templateProblem(ok)).toBe('')
		expect(templateProblem({ ...ok, name: '  ' })).toBe(
			'Give the template a name of at most 255 characters.',
		)
		expect(templateProblem({ ...ok, name: 'x'.repeat(256) })).toBe(
			'Give the template a name of at most 255 characters.',
		)
		expect(templateProblem({ ...ok, subject: 'x'.repeat(256) })).toBe(
			'The subject has at most 255 characters.',
		)
		expect(templateProblem({ ...ok, type: 'meeting' })).toBe(
			'Choose a task type from the list.',
		)
		expect(templateProblem({ ...ok, priority: 'urgent' })).toBe(
			'Choose a priority from the list.',
		)
		expect(templateProblem({ ...formOf(null), name: 'Leeg' })).toBe(
			'A template fills in at least one field.',
		)
	})

	it('keeps a term as working days from the day the template is picked', () => {
		const stored = {
			...VERGUNNING,
			values: { ...VERGUNNING.values, deadline: '@today+2wd' },
		}
		expect(formOf(stored).deadline).toBe('2')
		expect(
			templateToSave({ ...formOf(stored), deadline: ' 3 ' }).values.deadline,
		).toBe('@today+3wd')
		expect(fillsOf(stored)).toContainEqual({
			field: 'deadline',
			value: '@today+2wd',
		})
		expect(termDays('2026-12-14T10:00:00+01:00')).toBe('')
		expect(termValue('05')).toBe('@today+5wd')
		expect(templateProblem({ ...formOf(VERGUNNING), deadline: '2' })).toBe('')
		expect(templateProblem({ ...formOf(VERGUNNING), deadline: '365' })).toBe('')
		for (const bad of ['0', '366', '1.5', '-2', 'twee']) {
			expect(templateProblem({ ...formOf(VERGUNNING), deadline: bad })).toBe(
				'The term is a whole number of working days from 1 to 365.',
			)
		}
		expect(
			templateProblem({
				...formOf(null),
				name: 'Alleen termijn',
				deadline: '2',
			}),
		).toBe('')
	})

	it('counts the tasks started from a template in the last 30 days', () => {
		expect(usesRequest('a1', new Date(2026, 11, 10, 15, 0))).toEqual({
			url: '/apps/openregister/api/objects/pipelinq/crmTask',
			params: {
				recordTemplate: 'a1',
				'@self[created][gte]': '2026-11-10',
				_limit: 1,
			},
		})
		// nextcloud-vue writes the template's numeric id, so the count keys on it.
		expect(usesKey({ id: 10, uuid: 'u' })).toBe('10')
		expect(usesKey({ uuid: 'u' })).toBe('u')
		expect(usesKey(null)).toBe('')
		expect(usesOf({ total: 4, results: [{}] })).toBe(4)
		expect(usesOf({ total: 0, results: [] })).toBe(0)
		expect(usesOf({ results: [] })).toBeNull()
		expect(usesOf(null)).toBeNull()
	})

	it('keeps only the fields a form fills', () => {
		expect(
			valuesOf({ name: 'X', subject: ' Bel terug ', description: '' }),
		).toEqual({ subject: 'Bel terug' })
	})

	it('names what a template fills in, in board order, without the description', () => {
		expect(
			fillsOf({
				values: { ...VERGUNNING.values, description: 'Lang verhaal' },
			}),
		).toEqual([
			{ field: 'type', value: 'callbackRequest' },
			{ field: 'priority', value: 'normal' },
			{ field: 'assigneeGroupId', value: 'vergunningen' },
			{ field: 'subject', value: 'Status vergunning' },
		])
		expect(
			fillsOf({ values: { deadline: '@today+2wd', subject: 'Bel' } }).map(
				({ field }) => field,
			),
		).toEqual(['deadline', 'subject'])
		expect(fillsOf({ values: { description: 'Alleen dit' } })).toEqual([])
	})
})
