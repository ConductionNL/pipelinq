// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * Request templates (board PqAdmin, Algemeen > Verzoeksjablonen; board
 * PqNewRequest, Sjabloon; request-templates-admin). A request template is an
 * OpenRegister record template of register `pipelinq`, schema `ticket`: the
 * admin keeps it, New request offers it and fills only what the agent did
 * not fill in yet. The shared record-template logic is in
 * recordTemplateAdmin.js.
 */

import * as records from './recordTemplateAdmin.js'

/** The register and schema a request template belongs to. */
export const REQUEST_TEMPLATE_SOURCE = Object.freeze({ register: 'pipelinq', schema: 'ticket' })

/** The priorities a ticket can have, in the schema's order. */
export const REQUEST_PRIORITIES = Object.freeze(['low', 'normal', 'high', 'urgent'])

/** The longest ticket title the schema accepts. */
export const TITLE_MAX = 255

/** The ticket fields a request template fills in, in the board's order, with their checks. */
export const REQUEST_TEMPLATE_FIELDS = Object.freeze([
	{ key: 'title', max: TITLE_MAX, tooLong: 'The title has at most 255 characters.' },
	{ key: 'description' },
	{ key: 'category' },
	{ key: 'priority', allowed: REQUEST_PRIORITIES, notAllowed: 'Choose a priority from the list.' },
	{ key: 'channel' },
	{ key: 'pipeline' },
])

const kind = records.templateKind(REQUEST_TEMPLATE_SOURCE, REQUEST_TEMPLATE_FIELDS)

/** The ticket templates of pipelinq out of an OpenRegister list answer, by name. */
export const requestTemplatesOf = kind.templatesOf

/** The form for a request template, or an empty one. */
export const formOf = kind.formOf

/** The first problem with a request template form, untranslated ('' when none). */
export const templateProblem = kind.templateProblem

/** The ticket values a form fills in. */
export const valuesOf = kind.valuesOf

/** The public ticket template OpenRegister keeps for a form. */
export const templateToSave = kind.templateToSave

/**
 * Whether a form value counts as not filled in by the agent: empty, or still
 * what the form opened with (a default such as priority Normaal or the
 * default pipeline is not the agent's choice).
 *
 * @param {*} value The form's value now.
 * @param {*} start The value the form opened with.
 * @return {boolean}
 * @spec openspec/changes/request-templates-admin/specs/request-management/spec.md#requirement-new-request-starts-from-a-request-template-req-rta-002
 */
function untouched(value, start) {
	return value === null || value === undefined || value === '' || value === start
}

/**
 * Fill a New request form from a template, as board PqNewRequest says: "wat
 * je zelf al invulde blijft staan". A field the agent changed keeps their
 * value; every other field the template gives takes the template's.
 *
 * @param {object} form The form now.
 * @param {object} start The form as it opened (after its defaults).
 * @param {object} template The chosen template.
 * @return {{form: object, filled: Array<string>}} The new form and the fields the template filled.
 * @spec openspec/changes/request-templates-admin/specs/request-management/spec.md#requirement-new-request-starts-from-a-request-template-req-rta-002
 */
export function applyTemplate(form, start, template) {
	const values = valuesOf(formOf(template))
	const next = { ...form }
	const filled = []
	for (const [key, value] of Object.entries(values)) {
		if (untouched(form[key], start?.[key])) {
			next[key] = value
			filled.push(key)
		}
	}
	return { form: next, filled }
}

/**
 * The first placeholder in a title pattern ("Melding: {locatie}" gives
 * "locatie"), so the form can say what to fill in; '' when there is none.
 *
 * @param {string} title A template's title.
 * @return {string} The placeholder's name.
 * @spec openspec/changes/request-templates-admin/specs/request-management/spec.md#requirement-new-request-starts-from-a-request-template-req-rta-002
 */
export function titlePlaceholder(title) {
	const match = /\{([^{}]+)\}/.exec(String(title ?? ''))
	return match ? match[1].trim() : ''
}

/**
 * Read the request templates New request offers (the ones the agent may use,
 * as OpenRegister lists them). A failed read offers none.
 *
 * @return {Promise<Array<object>>} The templates, by name.
 * @spec openspec/changes/request-templates-admin/specs/request-management/spec.md#requirement-new-request-starts-from-a-request-template-req-rta-002
 */
export async function fetchRequestTemplates() {
	try {
		// Loaded when New request opens, so the form's module needs no request token.
		const { default: axios } = await import('@nextcloud/axios')
		const { data } = await axios.get(records.templatesUrl(), { params: { ...REQUEST_TEMPLATE_SOURCE } })
		return requestTemplatesOf(data)
	} catch {
		return []
	}
}

/**
 * A list of words joined as the reader's language joins them ("categorie,
 * prioriteit en kanaal"), lower-cased for the middle of a sentence.
 *
 * @param {Array<string>} words The words.
 * @param {string} [language] A BCP 47 language tag.
 * @return {string}
 * @spec openspec/changes/request-templates-admin/specs/request-management/spec.md#requirement-new-request-starts-from-a-request-template-req-rta-002
 */
export function wordList(words, language = 'en') {
	const lowered = words.map((word) => String(word).toLocaleLowerCase(language || undefined))
	try {
		return new Intl.ListFormat(language || 'en', { type: 'conjunction' }).format(lowered)
	} catch {
		return lowered.join(', ')
	}
}
