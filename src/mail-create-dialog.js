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
 * registers; the dialog's code and pipelinq's translations load on the press.
 * Each entry carries the kind's translated name (carried by the page), which
 * the panel uses as the section title.
 *
 * @spec openspec/specs/mail-to-ticket-or-lead/spec.md
 */

import { onDemandCatalogue } from './l10nOnDemand.js'
import { MAIL_CREATE_KINDS, mailCreateTitle } from './mailCreateDialog/kinds.js'

// pipelinq's catalogue (0.9 MB in Dutch) is not on Mail's page: this entry's
// file name holds "l10n", so Util::addScript adds none. A dialog loads it when
// it opens; the section titles come translated with the page.
const loadCatalogue = onDemandCatalogue('pipelinq', document.currentScript)

/**
 * The section titles the page carries, translated on the server (MailCreateDialogListener).
 *
 * @return {object} Title by kind; empty when the page carries none.
 * @spec openspec/changes/mail-entry-translations-on-demand/specs/mail-to-ticket-or-lead/spec.md
 */
function carriedTitles() {
	try {
		const element = document.getElementById(
			'initial-state-pipelinq-mailCreateTitles',
		)
		const titles = element ? JSON.parse(atob(element.value)) : null
		return titles && typeof titles === 'object' ? titles : {}
	} catch {
		return {}
	}
}

const titles = carriedTitles()

window.OCA = window.OCA || {}
window.OCA.OpenRegister = window.OCA.OpenRegister || {}
window.OCA.OpenRegister.mailCreateDialogs =
	window.OCA.OpenRegister.mailCreateDialogs || []
for (const kind of MAIL_CREATE_KINDS) {
	window.OCA.OpenRegister.mailCreateDialogs.push({
		register: 'pipelinq',
		schema: kind,
		title:
			typeof titles[kind] === 'string' && titles[kind] !== ''
				? titles[kind]
				: mailCreateTitle(kind),
		open: async (context) => {
			await loadCatalogue()
			const { openMailCreateDialog } = await import(
				/* webpackChunkName: "mail-create-dialog-app" */ './mailCreateDialog/openMailCreateDialog.js'
			)
			return openMailCreateDialog(kind, context)
		},
	})
}
