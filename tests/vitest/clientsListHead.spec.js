// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * The clients list draws the page head board PqCustomersSelection draws: the
 * title 'Inwoners en bedrijven' shown, without an icon, the same words as the
 * menu entry and the client page's breadcrumb. Without showTitle the title
 * was visually hidden.
 *
 * @spec openspec/specs/client-management/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'
import manifest from '../../src/manifest.json'

const page = manifest.pages.find((p) => p.id === 'Clients')
const nl = JSON.parse(
	fs.readFileSync(path.resolve(__dirname, '../../l10n/source/nl.json'), 'utf8'),
).translations

describe('the clients list head (board PqCustomersSelection)', () => {
	it('shows the title without an icon', () => {
		expect(page.config.showTitle).toBe(true)
		expect(page.config.showTitleIcon).toBe(false)
	})

	it('reads the board title in Dutch', () => {
		expect(nl[page.title]).toBe('Inwoners en bedrijven')
	})
})
