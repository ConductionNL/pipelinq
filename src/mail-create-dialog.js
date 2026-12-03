// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * On Mail's page: offer pipelinq's own New ticket and New lead dialogs to
 * OpenRegister's Mail panel, so "New Ticket from this mail" and "New Lead from
 * this mail" open pipelinq's form instead of OpenRegister's generic one, the
 * way dossiq offers its New case dialog.
 *
 * The panel reads `window.OCA.OpenRegister.mailCreateDialogs` when a button is
 * pressed, so it does not matter which script loads first. This entry only
 * registers; the dialog's code loads on the press. Each entry carries the
 * kind's translated name, which the panel uses as the section title.
 *
 * @spec openspec/specs/mail-to-ticket-or-lead/spec.md
 */

import { MAIL_CREATE_KINDS, mailCreateTitle } from './mailCreateDialog/kinds.js'

window.OCA = window.OCA || {}
window.OCA.OpenRegister = window.OCA.OpenRegister || {}
window.OCA.OpenRegister.mailCreateDialogs = window.OCA.OpenRegister.mailCreateDialogs || []
for (const kind of MAIL_CREATE_KINDS) {
	window.OCA.OpenRegister.mailCreateDialogs.push({
		register: 'pipelinq',
		schema: kind,
		title: mailCreateTitle(kind),
		open: async (context) => {
			const { openMailCreateDialog } = await import(/* webpackChunkName: "mail-create-dialog-app" */ './mailCreateDialog/openMailCreateDialog.js')
			return openMailCreateDialog(kind, context)
		},
	})
}
