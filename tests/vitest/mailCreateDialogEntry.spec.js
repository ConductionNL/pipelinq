// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The entry loaded on Mail's page: it offers pipelinq's own New ticket and New
 * lead dialogs to OpenRegister's Mail panel, titled with the translation the
 * page carries (else the kind's own title), and loads the catalogue and the
 * dialog only when one is opened.
 *
 * @spec openspec/specs/mail-to-ticket-or-lead/spec.md
 */

import { beforeEach, describe, expect, it, vi } from 'vitest'

const loadCatalogue = vi.hoisted(() => vi.fn().mockResolvedValue())
const openMailCreateDialog = vi.hoisted(() => vi.fn().mockResolvedValue('opened'))

vi.mock('../../src/l10nOnDemand.js', () => ({
	onDemandCatalogue: vi.fn(() => loadCatalogue),
}))
vi.mock('../../src/mailCreateDialog/kinds.js', () => ({
	MAIL_CREATE_KINDS: ['ticket', 'lead'],
	mailCreateTitle: (kind) => `Own title of ${kind}`,
}))
vi.mock('../../src/mailCreateDialog/openMailCreateDialog.js', () => ({
	openMailCreateDialog,
}))

/**
 * Put the page's carried titles in place (a state element holding base64 JSON).
 *
 * @param {string|null} value The element's value; null for no element.
 */
function carry(value) {
	document.body.innerHTML =
		value === null
			? ''
			: `<input id="initial-state-pipelinq-mailCreateTitles" value="${value}">`
}

/**
 * Load the entry afresh, as the page does once.
 *
 * @return {Promise<Array<object>>} The dialogs the Mail panel was offered.
 */
async function loadEntry() {
	vi.resetModules()
	await import('../../src/mail-create-dialog.js')
	return window.OCA.OpenRegister.mailCreateDialogs
}

beforeEach(() => {
	delete window.OCA
	loadCatalogue.mockClear()
	openMailCreateDialog.mockClear()
})

describe('mail-create-dialog entry', () => {
	it('offers one dialog per kind for the pipelinq register, with the titles the page carries', async () => {
		carry(btoa(JSON.stringify({ ticket: 'Nieuw ticket', lead: 'Nieuwe lead' })))

		const dialogs = await loadEntry()

		expect(
			dialogs.map((dialog) => [dialog.register, dialog.schema, dialog.title]),
		).toEqual([
			['pipelinq', 'ticket', 'Nieuw ticket'],
			['pipelinq', 'lead', 'Nieuwe lead'],
		])
	})

	it("falls back to the kind's own title for a missing, empty or non-string title, and when the page carries none", async () => {
		carry(btoa(JSON.stringify({ ticket: '', lead: 5 })))
		expect((await loadEntry()).map((dialog) => dialog.title)).toEqual([
			'Own title of ticket',
			'Own title of lead',
		])

		delete window.OCA
		carry(null)
		expect((await loadEntry()).map((dialog) => dialog.title)).toEqual([
			'Own title of ticket',
			'Own title of lead',
		])
	})

	it('survives carried titles that cannot be read', async () => {
		carry('not base64 json')
		expect((await loadEntry()).map((dialog) => dialog.title)).toEqual([
			'Own title of ticket',
			'Own title of lead',
		])

		delete window.OCA
		carry(btoa('"just a string"'))
		expect((await loadEntry()).map((dialog) => dialog.title)).toEqual([
			'Own title of ticket',
			'Own title of lead',
		])
	})

	it('adds to the dialogs another app already offered, keeping the namespace it found', async () => {
		carry(null)
		window.OCA = {
			OpenRegister: {
				mailCreateDialogs: [{ register: 'dossiq', schema: 'case' }],
				other: 1,
			},
		}

		const dialogs = await loadEntry()

		expect(dialogs.map((dialog) => dialog.register)).toEqual([
			'dossiq',
			'pipelinq',
			'pipelinq',
		])
		expect(window.OCA.OpenRegister.other).toBe(1)
	})

	it('loads the catalogue and the dialog only when one is opened, then opens that kind with the context', async () => {
		carry(null)
		const dialogs = await loadEntry()
		expect(loadCatalogue).not.toHaveBeenCalled()
		expect(openMailCreateDialog).not.toHaveBeenCalled()

		const context = { mail: { id: 7 } }
		const answer = await dialogs[1].open(context)

		expect(loadCatalogue).toHaveBeenCalledTimes(1)
		expect(openMailCreateDialog).toHaveBeenCalledWith('lead', context)
		expect(answer).toBe('opened')
	})
})
