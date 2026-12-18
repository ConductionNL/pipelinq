/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The client page's contacts list hands the library only the row actions the
 * portal-account gate allows, and the manifest declares the gated action.
 *
 * @spec openspec/changes/client-portal-account/specs/client-detail/spec.md#requirement-a-clerk-gives-a-contact-a-portal-account-from-the-client-page-req-cpa-002
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it, vi } from 'vitest'

vi.mock('@conduction/nextcloud-vue', () => ({
	CnObjectListWidget: {
		name: 'CnObjectListWidget',
		methods: {},
		computed: {
			mappedRowActions() {
				return (this.content.rowActions || []).map((a) => a.label)
			},
		},
	},
}))

vi.mock('../../src/services/contactSyncApi.js', () => ({
	createWithContact: vi.fn(),
}))

const { default: Widget } =
	await import('../../src/components/widgets/ContactAwareObjectListWidget.js')

const gated = { label: 'Create portal account', gate: 'portal-account' }
const plain = { label: 'Open' }

describe('contacts list portal-account action', () => {
	it('hides the gated action until the portal is open, and keeps the rest', () => {
		const closed = {
			content: { rowActions: [plain, gated] },
			portalAccountOpen: false,
		}
		const open = {
			content: { rowActions: [plain, gated] },
			portalAccountOpen: true,
		}
		const none = { content: { rowActions: [plain] }, portalAccountOpen: false }

		expect(Widget.computed.mappedRowActions.call(closed)).toEqual(['Open'])
		expect(Widget.computed.mappedRowActions.call(open)).toEqual([
			'Open',
			'Create portal account',
		])
		expect(Widget.computed.mappedRowActions.call(none)).toEqual(['Open'])
	})

	it('is declared on the client page contacts list, opening the dialog with the row and the client', () => {
		const manifest = JSON.parse(
			fs.readFileSync(
				path.resolve(__dirname, '../../src/manifest.json'),
				'utf8',
			),
		)
		const page = manifest.pages.find((p) => p.id === 'ClientDetail')
		const list = page.config.widgets.find(
			(w) => w.id === 'client-quick-contacts',
		)
		const action = list.content.rowActions.find(
			(a) => a.gate === 'portal-account',
		)

		expect(action).toMatchObject({
			type: 'open-modal',
			target: 'PortalAccountDialog',
		})
		// Row actions resolve only @row tokens (nextcloud-vue rowTokens), so the client comes from the contact row.
		expect(action.props).toEqual({
			contactId: '@row.id',
			email: '@row.email',
			clientId: '@row.client',
		})
	})
})
