// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * The rules of the Eigen klantvelden section (board PqAdmin, Algemeen):
 * the same checks lib/Service/ClientFields/ClientCustomFields.php makes, so
 * the page names a problem before it saves.
 *
 * @module services/clientCustomFieldAdmin
 * @spec openspec/specs/client-management/spec.md#requirement-an-admin-manages-the-custom-client-fields-req-ccf-001
 */

import { generateUrl } from '@nextcloud/router'

/**
 * The types, in the board's order, with their English labels.
 *
 * @type {Array<{id: string, label: string}>}
 */
export const FIELD_TYPES = [
	{ id: 'choice', label: 'Choice list' },
	{ id: 'text', label: 'Text' },
	{ id: 'date', label: 'Date' },
	{ id: 'number', label: 'Numeric' },
]

/**
 * The key a label makes: camelCase ASCII, starting with a letter.
 *
 * @param {string} label The label.
 * @return {string} The key; '' when the label holds no letter.
 * @spec openspec/specs/client-management/spec.md#requirement-an-admin-manages-the-custom-client-fields-req-ccf-001
 */
export function keyOf(label) {
	const ascii = String(label ?? '')
		.normalize('NFD')
		.replace(/\p{Mn}+/gu, '')
	const words = ascii.split(/[^A-Za-z0-9]+/).filter((word) => word !== '')
	const key = words
		.map((word, index) => {
			const lower = word.toLowerCase()
			return index === 0
				? lower
				: lower.charAt(0).toUpperCase() + lower.slice(1)
		})
		.join('')
		.replace(/^[0-9]+/, '')
	return key.charAt(0).toLowerCase() + key.slice(1)
}

/**
 * The options of a choice: text separated by commas, trimmed, empties dropped.
 *
 * @param {string|string[]} value The options.
 * @return {string[]}
 * @spec openspec/specs/client-management/spec.md#requirement-an-admin-manages-the-custom-client-fields-req-ccf-001
 */
export function optionsOf(value) {
	const list = Array.isArray(value) ? value : String(value ?? '').split(',')
	return list
		.map((option) => String(option).trim())
		.filter((option) => option !== '')
}

/**
 * The first problem with a field in the form, in English ('' when none).
 *
 * @param {{label: string, type: string, maxLength: string, options: string}} form The form.
 * @return {string}
 * @spec openspec/specs/client-management/spec.md#requirement-an-admin-manages-the-custom-client-fields-req-ccf-001
 */
export function fieldProblem(form) {
	return labelProblem(form) || typeProblem(form)
}

/**
 * @param {object} form The form.
 * @return {string} The problem with the label, or ''.
 */
function labelProblem(form) {
	const label = String(form?.label ?? '').trim()
	if (label === '' || label.length > 80 || keyOf(label) === '') {
		return 'Give the field a label of at most 80 characters with at least one letter.'
	}
	return ''
}

/**
 * @param {object} form The form.
 * @return {string} The problem with the type and what hangs on it, or ''.
 */
function typeProblem(form) {
	if (!FIELD_TYPES.some((type) => type.id === form.type)) {
		return 'Choose a type: text, choice, date or number.'
	}
	if (form.type === 'text') {
		return maxLengthProblem(String(form.maxLength ?? '').trim())
	}
	if (form.type === 'choice') {
		return optionsProblem(optionsOf(form.options))
	}
	return ''
}

/**
 * @param {string} max The trimmed maximum length of a text field; '' for none.
 * @return {string} The problem, or ''.
 */
function maxLengthProblem(max) {
	if (
		max === ''
		|| (/^\d+$/.test(max) && Number(max) >= 1 && Number(max) <= 1000)
	) {
		return ''
	}
	return 'The maximum length is a whole number from 1 to 1000.'
}

/**
 * @param {string[]} options The options of a choice.
 * @return {string} The problem, or ''.
 */
function optionsProblem(options) {
	if (options.length < 2 || options.length > 50) {
		return 'A choice has 2 to 50 options, separated by commas.'
	}
	if (options.some((option) => option.length > 80)) {
		return 'An option has at most 80 characters.'
	}
	const lower = options.map((option) => option.toLowerCase())
	if (new Set(lower).size !== lower.length) {
		return 'Each option may appear only once.'
	}
	return ''
}

/**
 * The body to send for the form.
 *
 * @param {{label: string, type: string, maxLength: string, options: string}} form The form.
 * @return {{label: string, type: string, maxLength: (number|null), options: (string[]|null)}}
 * @spec openspec/specs/client-management/spec.md#requirement-an-admin-manages-the-custom-client-fields-req-ccf-001
 */
export function fieldToSave(form) {
	const max = String(form.maxLength ?? '').trim()
	return {
		label: String(form.label).trim(),
		type: form.type,
		maxLength: form.type === 'text' && max !== '' ? Number(max) : null,
		options: form.type === 'choice' ? optionsOf(form.options) : null,
	}
}

/**
 * The form for a stored field, or an empty one.
 *
 * @param {object|null} field A stored field.
 * @return {{label: string, type: string, maxLength: string, options: string}}
 * @spec openspec/specs/client-management/spec.md#requirement-an-admin-manages-the-custom-client-fields-req-ccf-001
 */
export function formOf(field) {
	if (!field) {
		return { label: '', type: 'choice', maxLength: '', options: '' }
	}
	return {
		label: field.label,
		type: field.type,
		maxLength: field.maxLength ? String(field.maxLength) : '',
		options: Array.isArray(field.options) ? field.options.join(', ') : '',
	}
}

/**
 * The address of the fields, of one field, or of one field's usage.
 *
 * @param {string} [key] A field's key.
 * @param {string} [suffix] 'usage' for the count of clients with a value.
 * @return {string}
 * @spec openspec/specs/client-management/spec.md#requirement-an-admin-manages-the-custom-client-fields-req-ccf-001
 */
export function fieldsUrl(key = '', suffix = '') {
	const path = [
		'/apps/pipelinq/api/settings/client-fields',
		key && '{key}',
		suffix,
	]
		.filter(Boolean)
		.join('/')
	return generateUrl(path, { key })
}
