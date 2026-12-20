// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * The note templates: the shipped list, the list an admin configured (app
 * config `note_templates`, a JSON list; empty = shipped), and the list
 * operations the Notitiesjablonen admin section performs.
 *
 * Mirrors lib/Service/Note/NoteTemplates.php, which serves the same list to
 * the notes cards (GET /api/note-templates?for=<kind>).
 *
 * Imports nothing, so it runs in the node test environment.
 *
 * @spec openspec/specs/entity-notes/spec.md#requirement-note-templates-enterprise
 */

/** The app-config key that holds the configured list. */
export const CONFIG_KEY = 'note_templates'

/** The record kinds a template is meant for; `all` is every record. */
export const SCOPES = Object.freeze(['all', 'client', 'lead'])

/** The kinds of note a template writes. */
export const KINDS = Object.freeze(['note', 'call', 'email', 'meeting'])

/**
 * The shipped templates, as board PqAdmin draws them.
 *
 * @type {ReadonlyArray<{id: string, name: string, for: string, kind: string, body: string}>}
 */
export const DEFAULT_NOTE_TEMPLATES = Object.freeze([
	{
		id: 'eerste-contact',
		name: 'Eerste contact',
		for: 'all',
		kind: 'call',
		body: 'Eerste contact met [naam].\nAanleiding: [aanleiding]\nAfspraken: [afspraken]',
	},
	{
		id: 'terugbelgesprek',
		name: 'Terugbelgesprek',
		for: 'all',
		kind: 'call',
		body: 'Teruggebeld over [onderwerp].\nUitkomst: [uitkomst]\nVervolg: [vervolg]',
	},
	{
		id: 'klachtafhandeling',
		name: 'Klachtafhandeling',
		for: 'client',
		kind: 'note',
		body: 'Klacht: [omschrijving van de klacht]\nOorzaak: [oorzaak]\nOplossing: [oplossing]\nKlant geïnformeerd op: [datum]',
	},
	{
		id: 'kwalificatiegesprek',
		name: 'Kwalificatiegesprek',
		for: 'lead',
		kind: 'call',
		body: 'Behoefte: [behoefte]\nBudget: [budget]\nBeslisser: [beslisser]\nTijdpad: [tijdpad]',
	},
	{
		id: 'voorstel-verstuurd',
		name: 'Voorstel verstuurd',
		for: 'lead',
		kind: 'email',
		body: 'Voorstel verstuurd op [datum] aan [naam].\nBedrag: [bedrag]\nOpvolgen op: [datum]',
	},
])

/**
 * @param {unknown} item A list item.
 * @return {boolean} Whether it is a complete template.
 */
function isTemplate(item) {
	if (!item || typeof item !== 'object' || Array.isArray(item)) {
		return false
	}
	const filled = ['id', 'name', 'body'].every(
		(field) => typeof item[field] === 'string' && item[field].trim() !== '',
	)
	return filled && SCOPES.includes(item.for) && KINDS.includes(item.kind)
}

/**
 * The templates in force: the configured list, or the shipped one while
 * nothing (readable) is configured. An empty JSON list is configured: the
 * admin removed every template.
 *
 * @param {string|null|undefined} raw The stored app-config value.
 * @return {Array<{id: string, name: string, for: string, kind: string, body: string}>} The templates (copies).
 */
export function parseNoteTemplates(raw) {
	const fallback = () =>
		DEFAULT_NOTE_TEMPLATES.map((template) => ({ ...template }))
	if (typeof raw !== 'string' || raw.trim() === '') {
		return fallback()
	}
	let list
	try {
		list = JSON.parse(raw)
	} catch {
		return fallback()
	}
	if (!Array.isArray(list) || !list.every(isTemplate)) {
		return fallback()
	}
	return list.map((item) => ({
		id: item.id.trim(),
		name: item.name.trim(),
		for: item.for,
		kind: item.kind,
		body: item.body,
	}))
}

/**
 * @param {Array<object>} templates The list to store.
 * @return {string} The app-config value.
 */
export function serialiseNoteTemplates(templates) {
	return JSON.stringify(
		templates.map((template) => ({
			id: template.id,
			name: template.name,
			for: template.for,
			kind: template.kind,
			body: template.body,
		})),
	)
}

/**
 * An id for a new template: its name as a slug, made unique in the list.
 *
 * @param {Array<object>} templates The list.
 * @param {string} name The template's name.
 * @return {string} The id.
 */
export function newTemplateId(templates, name) {
	const base =
		String(name)
			.toLowerCase()
			.normalize('NFD')
			.replace(/[̀-ͯ]/g, '')
			.replace(/[^a-z0-9]+/g, '-')
			.replace(/^-+|-+$/g, '') || 'sjabloon'
	const taken = new Set(templates.map((template) => template.id))
	let id = base
	for (let i = 2; taken.has(id); i++) {
		id = `${base}-${i}`
	}
	return id
}

/**
 * What is wrong with a form before it can be stored, or '' when nothing.
 *
 * @param {Array<object>} templates The list.
 * @param {{name: string, body: string}} form The form.
 * @param {string|null} editingId The id of the template being edited, null when adding.
 * @return {''|'name'|'body'|'exists'} The problem.
 */
export function templateProblem(templates, form, editingId = null) {
	const name = String(form.name || '').trim()
	if (name === '') {
		return 'name'
	}
	if (String(form.body || '').trim() === '') {
		return 'body'
	}
	const clash = templates.some(
		(template) =>
			template.id !== editingId
			&& template.name.trim().toLowerCase() === name.toLowerCase(),
	)
	return clash ? 'exists' : ''
}

/**
 * The list with a template added at the end.
 *
 * @param {Array<object>} templates The list.
 * @param {{name: string, for: string, kind: string, body: string}} form The new template.
 * @return {Array<object>} The new list.
 */
export function addNoteTemplate(templates, form) {
	const name = form.name.trim()
	return [
		...templates,
		{
			id: newTemplateId(templates, name),
			name,
			for: form.for,
			kind: form.kind,
			body: form.body,
		},
	]
}

/**
 * The list with one template changed; its id stays.
 *
 * @param {Array<object>} templates The list.
 * @param {string} id The template's id.
 * @param {{name: string, for: string, kind: string, body: string}} form The new values.
 * @return {Array<object>} The new list.
 */
export function updateNoteTemplate(templates, id, form) {
	return templates.map((template) =>
		template.id === id
			? {
					id,
					name: form.name.trim(),
					for: form.for,
					kind: form.kind,
					body: form.body,
				}
			: template,
	)
}

/**
 * @param {Array<object>} templates The list.
 * @param {string} id The template's id.
 * @return {Array<object>} The list without it.
 */
export function removeNoteTemplate(templates, id) {
	return templates.filter((template) => template.id !== id)
}
