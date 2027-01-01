/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The client page carries the "Open the portal as the client" header action
 * the PqCustomer board draws, shown only for a client that names a portal.
 *
 * @spec openspec/changes/client-page-board-layout/specs/client-detail/spec.md
 */

import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'

const manifest = JSON.parse(
	readFileSync(resolve(__dirname, '../..', 'src', 'manifest.json'), 'utf8'),
)
const page = manifest.pages.find((entry) => entry.id === 'ClientDetail')
const action = page.config.headerActions.find((entry) => entry.id === 'open-portal')

describe('the client page portal action', () => {
	it('is a header action labelled as the board draws it', () => {
		expect(action.label).toBe('Open the portal as the client')
		expect(action.type).toBe('navigate')
	})

	it('opens the portal site', () => {
		expect(action.target).toBe('/index.php/apps/portaliq/site')
	})

	it('shows only when the client names a portal', () => {
		expect(action.visibleWhen).toEqual({ field: 'portal', op: 'notEmpty' })
	})
})
