/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A source file folded to one line, so specs that read source text assert
 * the code and not the layout prettier gives it. Every whitespace run
 * becomes one space, the space just inside ( and [ goes, and a trailing
 * comma before a closing ) ] or } goes. Tokens are untouched, so a spec
 * on the folded text still goes red when the code it reads changes.
 *
 * @param {string} source The file's text.
 * @return {string} The folded text.
 */

export function fold(source) {
	return source
		.replace(/\s+/g, ' ')
		.replace(/,\s*\)/g, ')')
		.replace(/,\s*\]/g, ']')
		.replace(/,\s*\}/g, ' }')
		.replace(/([([]) /g, '$1')
		.replace(/ ([)\]])/g, '$1')
}
