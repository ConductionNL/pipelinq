/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The note templates list: shipped while nothing is configured, a configured
 * list read as is, and the add / change / remove operations.
 *
 * @spec openspec/specs/entity-notes/spec.md#requirement-note-templates-enterprise
 */

import { readFileSync } from 'node:fs'
import { describe, expect, it } from 'vitest'
import {
	addNoteTemplate,
	DEFAULT_NOTE_TEMPLATES,
	newTemplateId,
	parseNoteTemplates,
	removeNoteTemplate,
	serialiseNoteTemplates,
	templateProblem,
	updateNoteTemplate,
} from '../../src/services/noteTemplates.js'

describe('parseNoteTemplates', () => {
	it('gives the shipped templates while nothing is configured', () => {
		expect(parseNoteTemplates('').map((x) => x.name)).toEqual([
			'Eerste contact',
			'Terugbelgesprek',
			'Klachtafhandeling',
			'Kwalificatiegesprek',
			'Voorstel verstuurd',
		])
		expect(parseNoteTemplates(undefined)).toHaveLength(5)
		expect(parseNoteTemplates('').map((x) => [x.name, x.for, x.kind])).toEqual([
			['Eerste contact', 'all', 'call'],
			['Terugbelgesprek', 'all', 'call'],
			['Klachtafhandeling', 'client', 'note'],
			['Kwalificatiegesprek', 'lead', 'call'],
			['Voorstel verstuurd', 'lead', 'email'],
		])
	})

	it('reads a configured list, an empty one included', () => {
		expect(parseNoteTemplates('[]')).toEqual([])
		const list = [
			{ id: 'a', name: 'A', for: 'lead', kind: 'call', body: 'Tekst' },
		]
		expect(parseNoteTemplates(JSON.stringify(list))).toEqual(list)
	})

	it('falls back to the shipped list on an unreadable value', () => {
		expect(parseNoteTemplates('{nope')).toHaveLength(5)
		expect(
			parseNoteTemplates(
				'[{"id":"a","name":"A","for":"case","kind":"call","body":"x"}]',
			),
		).toHaveLength(5)
	})

	it('ships the same list as the server', () => {
		const php = readFileSync(
			new URL('../../lib/Service/Note/NoteTemplates.php', import.meta.url),
			'utf8',
		)
		for (const template of DEFAULT_NOTE_TEMPLATES) {
			expect(php).toContain(`'id'   => '${template.id}'`)
			expect(php).toContain(`'name' => '${template.name}'`)
			expect(php).toContain(`'for'  => '${template.for}'`)
			expect(php).toContain(`"${template.body.replace(/\n/g, '\\n')}"`)
		}
	})
})

describe('the list operations', () => {
	const list = parseNoteTemplates('')

	it('adds a template with a unique id from its name', () => {
		const next = addNoteTemplate(list, {
			name: ' Eerste contact ',
			for: 'client',
			kind: 'meeting',
			body: 'x',
		})
		expect(next).toHaveLength(6)
		expect(next[5]).toEqual({
			id: 'eerste-contact-2',
			name: 'Eerste contact',
			for: 'client',
			kind: 'meeting',
			body: 'x',
		})
		expect(newTemplateId([], 'Één €')).toBe('een')
		expect(newTemplateId([], '!!!')).toBe('sjabloon')
	})

	it('changes a template and keeps its id', () => {
		const next = updateNoteTemplate(list, 'terugbelgesprek', {
			name: 'Terugbellen',
			for: 'lead',
			kind: 'call',
			body: 'y',
		})
		expect(next[1]).toEqual({
			id: 'terugbelgesprek',
			name: 'Terugbellen',
			for: 'lead',
			kind: 'call',
			body: 'y',
		})
		expect(next[0]).toEqual(list[0])
	})

	it('removes a template', () => {
		expect(
			removeNoteTemplate(list, 'klachtafhandeling').map((x) => x.id),
		).not.toContain('klachtafhandeling')
	})

	it('names what is wrong with a form', () => {
		expect(templateProblem(list, { name: ' ', body: 'x' })).toBe('name')
		expect(templateProblem(list, { name: 'Nieuw', body: ' ' })).toBe('body')
		expect(templateProblem(list, { name: 'terugbelgesprek', body: 'x' })).toBe(
			'exists',
		)
		expect(
			templateProblem(
				list,
				{ name: 'Terugbelgesprek', body: 'x' },
				'terugbelgesprek',
			),
		).toBe('')
	})

	it('serialises only the stored fields', () => {
		expect(
			JSON.parse(serialiseNoteTemplates([{ ...list[0], extra: 1 }])),
		).toEqual([list[0]])
	})
})
