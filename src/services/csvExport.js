/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * Rows as a semicolon CSV (the separator Dutch spreadsheets open), and the
 * browser download of one.
 *
 * @spec openspec/specs/pipeline/spec.md
 */

/**
 * @param {Array<object>} rows The rows.
 * @param {Array<string>} keys The columns, in order; the first line names them.
 * @return {string} The CSV text.
 * @spec openspec/specs/pipeline/spec.md
 */
export function toCsv(rows, keys) {
	return [
		keys.join(';'),
		...rows.map((row) => keys.map((key) => csvCell(row?.[key])).join(';')),
	].join('\n')
}

/**
 * One value as a CSV cell: empty for null or undefined, quoted (with its
 * quotes doubled) when it holds a quote, a semicolon or a newline.
 *
 * @param {string|number|boolean|null|undefined} value The value.
 * @return {string} The cell text.
 * @spec openspec/specs/pipeline/spec.md
 */
function csvCell(value) {
	const text = value === null || value === undefined ? '' : String(value)
	if (!/[";\n]/.test(text)) {
		return text
	}
	return '"' + text.replace(/"/g, '""') + '"'
}

/**
 * Hand rows to the browser as a CSV file.
 *
 * @param {string} filename The file name.
 * @param {Array<object>} rows The rows.
 * @param {Array<string>} keys The columns.
 * @return {void}
 * @spec openspec/specs/pipeline/spec.md
 */
export function downloadCsv(filename, rows, keys) {
	downloadBlob(
		filename,
		new Blob(['﻿' + toCsv(rows, keys)], { type: 'text/csv;charset=utf-8' }),
	)
}

/**
 * Hand a file the app already holds to the browser as a download.
 *
 * @param {string} filename The file name.
 * @param {Blob} blob The file.
 * @return {void}
 * @spec openspec/specs/contactmomenten-rapportage/spec.md#requirement-export-and-bi-integration
 */
export function downloadBlob(filename, blob) {
	const link = document.createElement('a')
	link.href = URL.createObjectURL(blob)
	link.download = filename
	link.click()
	URL.revokeObjectURL(link.href)
}
