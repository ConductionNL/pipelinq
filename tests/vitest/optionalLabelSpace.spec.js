// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * A field label's "(optional)" keeps its space ("Telefoon (optioneel)", as the
 * boards PqCallNewContact, PqCallOutcome and PqComposeLetter draw it). The
 * template compiler strips a plain leading space inside the span, so the
 * label read "Contactpersoon(optioneel)"; a non-breaking space survives.
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const SRC = path.resolve(__dirname, '../../src')

/**
 * Every .vue file under a folder.
 *
 * @param {string} dir The folder.
 * @return {string[]} The files.
 */
function vueFiles(dir) {
	return fs.readdirSync(dir, { withFileTypes: true }).flatMap((entry) => {
		const full = path.join(dir, entry.name)
		if (entry.isDirectory()) {
			return vueFiles(full)
		}
		return entry.name.endsWith('.vue') ? [full] : []
	})
}

describe('an optional field label', () => {
	it('does not start its "(optional)" span with a plain space the compiler strips', () => {
		const offenders = vueFiles(SRC).filter((file) =>
			/__optional"> \{\{/.test(fs.readFileSync(file, 'utf8')),
		)
		expect(offenders.map((file) => path.relative(SRC, file))).toEqual([])
	})
})
