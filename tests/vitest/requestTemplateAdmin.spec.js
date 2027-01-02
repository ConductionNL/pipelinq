/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Request templates (request-templates-admin): ticket templates and their
 * checks, filling New request without touching what the agent changed, the
 * title placeholder and the list of words the note uses.
 *
 * @spec openspec/specs/request-management/spec.md#requirement-new-request-starts-from-a-request-template-req-rta-002
 */

import { beforeEach, describe, expect, it, vi } from 'vitest'

const http = vi.hoisted(() => ({ get: vi.fn() }))

vi.mock('@nextcloud/axios', () => ({ default: http }))
vi.mock('@nextcloud/router', () => ({
	generateUrl: (path, vars = {}) =>
		path.replace(/\{(\w+)\}/g, (whole, key) => vars[key] ?? whole),
}))

const {
	applyTemplate,
	fetchRequestTemplates,
	requestTemplatesOf,
	templateProblem,
	templateToSave,
	titlePlaceholder,
	wordList,
} = await import('../../src/services/requestTemplateAdmin.js')

const MELDING = {
	uuid: 'm1',
	name: 'Melding',
	register: 'pipelinq',
	schema: 'ticket',
	values: {
		title: 'Melding: {locatie}',
		priority: 'high',
		channel: 'Website',
		pipeline: 'p-service',
	},
}

beforeEach(() => http.get.mockReset())

describe('requestTemplateAdmin', () => {
	it('keeps the ticket templates of pipelinq', () => {
		expect(
			requestTemplatesOf({
				results: [
					MELDING,
					{
						uuid: 't',
						name: 'Taak',
						register: 'pipelinq',
						schema: 'crmTask',
					},
				],
			}),
		).toEqual([MELDING])
	})

	it('saves a public ticket template and checks title and priority', () => {
		expect(
			templateToSave({
				name: 'Melding',
				title: 'Melding: {locatie}',
				priority: 'normal',
			}),
		).toEqual({
			name: 'Melding',
			register: 'pipelinq',
			schema: 'ticket',
			isPublic: true,
			values: { title: 'Melding: {locatie}', priority: 'normal' },
		})
		expect(templateProblem({ name: 'X', title: 'x'.repeat(256) })).toBe(
			'The title has at most 255 characters.',
		)
		expect(templateProblem({ name: 'X', priority: 'asap' })).toBe(
			'Choose a priority from the list.',
		)
		expect(templateProblem({ name: 'X', priority: 'urgent' })).toBe('')
	})

	it('fills what is empty or still as it opened, and keeps what the agent changed', () => {
		const start = {
			title: '',
			priority: 'normal',
			channel: null,
			pipeline: 'p-default',
			category: '',
		}
		const form = { ...start, channel: 'Telefoon' }
		const { form: next, filled } = applyTemplate(form, start, MELDING)
		expect(next).toEqual({
			title: 'Melding: {locatie}',
			priority: 'high',
			channel: 'Telefoon',
			pipeline: 'p-service',
			category: '',
		})
		expect(filled).toEqual(['title', 'priority', 'pipeline'])
	})

	it('without a start, fills only empty fields', () => {
		const { form: next, filled } = applyTemplate(
			{ title: 'Eigen titel', priority: 'normal' },
			null,
			MELDING,
		)
		expect(next.title).toBe('Eigen titel')
		expect(next.priority).toBe('normal')
		expect(filled).toEqual(['channel', 'pipeline'])
	})

	it('names the placeholder in a title pattern', () => {
		expect(titlePlaceholder('Melding: {locatie}')).toBe('locatie')
		expect(titlePlaceholder('Evenement: { naam }')).toBe('naam')
		expect(titlePlaceholder('Klacht')).toBe('')
		expect(titlePlaceholder(null)).toBe('')
	})

	it('joins words as the language joins them', () => {
		expect(wordList(['Categorie', 'Prioriteit', 'Kanaal'], 'nl')).toBe(
			'categorie, prioriteit en kanaal',
		)
		expect(wordList(['Category', 'Priority'], 'en')).toBe(
			'category and priority',
		)
		expect(wordList(['Category'], '')).toBe('category')
	})

	it('reads the templates New request offers, none when the read fails', async () => {
		http.get.mockResolvedValueOnce({ data: { results: [MELDING] } })
		expect(await fetchRequestTemplates()).toEqual([MELDING])
		expect(http.get).toHaveBeenCalledWith(
			'/apps/openregister/api/record-templates',
			{ params: { register: 'pipelinq', schema: 'ticket' } },
		)
		http.get.mockRejectedValueOnce(new Error('403'))
		expect(await fetchRequestTemplates()).toEqual([])
	})
})
