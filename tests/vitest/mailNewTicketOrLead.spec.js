// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A mail becomes a ticket or a lead from OpenRegister's Mail panel: pipelinq
 * offers its own dialog for both, seeds it with what the mail tells (the
 * sender's contact and client, the default pipeline for a lead), and files the
 * mail and its attachments on what the dialog creates.
 *
 * @spec openspec/specs/mail-to-ticket-or-lead/spec.md
 */

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

const mockAxiosGet = vi.fn()
const mockAxiosPost = vi.fn()
const mockShowWarning = vi.fn()
vi.mock('@nextcloud/axios', () => ({
	default: {
		get: (...args) => mockAxiosGet(...args),
		post: (...args) => mockAxiosPost(...args),
	},
}))
vi.mock('@nextcloud/router', () => ({
	generateUrl: (url, params = {}) => url.replace(/\{(\w+)\}/g, (match, key) => (key in params ? String(params[key]) : match)),
	generateFilePath: (app, type, file) => `/apps/${app}/${type}/${file}`,
}))
vi.mock('@nextcloud/dialogs', () => ({ showWarning: (...args) => mockShowWarning(...args) }))
vi.mock('@nextcloud/l10n', () => ({ translate: (app, text) => text, translatePlural: (app, one) => one }))
vi.mock('@conduction/nextcloud-vue', () => ({ CnActionButtons: {} }))
vi.mock('../../src/pinia.js', () => ({ default: {} }))
vi.mock('../../src/registry.js', () => ({ default: {} }))
vi.mock('../../src/manifest.json', () => ({ default: { pages: [] } }))

const { MAIL_CREATE_KINDS, actionFromMail, mailCreateAction } = await import('../../src/mailCreateDialog/kinds.js')
const { defaultLeadPipeline, senderAddress, senderParty } = await import('../../src/mailCreateDialog/mailContext.js')
const { emlFileName, fileMailOnRecord, recordTarget } = await import('../../src/mailCreateDialog/fileMailOnRecord.js')
const { fileTheMail, mailValues } = await import('../../src/mailCreateDialog/openMailCreateDialog.js')

/**
 * A fetch that answers each url with a small blob.
 *
 * @param {object} failing Urls that answer 404.
 * @return {Function}
 */
function fakeFetch(failing = {}) {
	return vi.fn(async (url) => ({
		ok: !failing[url],
		status: failing[url] ? 404 : 200,
		blob: async () => new Blob(['content of ' + url], { type: 'application/octet-stream' }),
	}))
}

const message = {
	databaseId: 42,
	subject: 'Vraag over mijn factuur',
	from: [{ label: 'Anna de Bakker', email: 'Anna@Bakkerij-Korenschoof.nl' }],
	attachments: [
		{ id: '2', fileName: 'factuur-2026-114.pdf', mime: 'application/pdf', downloadUrl: '/apps/mail/api/messages/42/attachment/2' },
	],
}
const context = { register: { id: 7 }, schema: { id: 31 }, mail: { accountId: 1, messageId: 42 }, initialData: {} }

beforeEach(() => {
	mockAxiosPost.mockResolvedValue({ data: {} })
	globalThis.fetch = fakeFetch()
})

afterEach(() => {
	mockAxiosGet.mockReset()
	mockAxiosPost.mockReset()
	mockShowWarning.mockReset()
})

describe('the Mail entry', () => {
	it('offers a ticket and a lead', async () => {
		window.OCA = {}
		await import('../../src/mail-create-dialog.js')
		const entries = window.OCA.OpenRegister.mailCreateDialogs
		expect(entries.map((entry) => [entry.register, entry.schema])).toEqual([['pipelinq', 'ticket'], ['pipelinq', 'lead']])
		expect(entries.every((entry) => typeof entry.open === 'function')).toBe(true)
		expect(MAIL_CREATE_KINDS).toEqual(['ticket', 'lead'])
	})
})

describe('the form a mail opens', () => {
	it('makes a request ticket on channel email', () => {
		const action = mailCreateAction('ticket')
		expect(action).toMatchObject({ type: 'open-form', register: 'pipelinq', schema: 'ticket' })
		expect(action.props).toEqual({ ticketType: 'request', channel: 'email', status: 'new' })
		expect(action.includeFields).toEqual(expect.arrayContaining(['title', 'client', 'contact', 'description']))
		expect(action.fieldOverrides.title.order).toBe(1)
		expect(action.fieldOverrides.description).toEqual({ order: 6, widget: 'textarea' })
	})

	it('makes an open lead with source email that asks for the pipeline', () => {
		const action = mailCreateAction('lead')
		expect(action).toMatchObject({ type: 'open-form', schema: 'lead', props: { source: 'email', status: 'open' } })
		expect(action.includeFields).toContain('pipeline')
	})

	it('has no form for another schema', () => {
		expect(mailCreateAction('client')).toBeNull()
	})

	it('seeds the mail values under the fixed ones and drops empty ones', () => {
		const opened = actionFromMail(mailCreateAction('ticket'), { title: 'Vraag', ticketType: 'complaint', contact: 'c-1', client: '' })
		expect(opened.props).toEqual({ title: 'Vraag', contact: 'c-1', ticketType: 'request', channel: 'email', status: 'new' })
	})
})

describe('what the mail tells', () => {
	it('reads the sender address in lower case', () => {
		expect(senderAddress(message)).toBe('anna@bakkerij-korenschoof.nl')
		expect(senderAddress({ from: [{ email: 'not an address' }] })).toBe('')
		expect(senderAddress({})).toBe('')
	})

	it('picks the contact with that address and its client', async () => {
		mockAxiosGet.mockResolvedValue({ data: { results: [
			{ id: 'c-2', email: 'other@bakkerij-korenschoof.nl' },
			{ id: 'c-1', email: 'Anna@bakkerij-korenschoof.nl', client: 'k-1' },
		] } })
		expect(await senderParty('anna@bakkerij-korenschoof.nl')).toEqual({ contact: 'c-1', client: 'k-1' })
		expect(mockAxiosGet.mock.calls[0][0]).toBe('/apps/openregister/api/objects/pipelinq/contact')
		expect(mockAxiosGet.mock.calls[0][1].params.email).toBe('anna@bakkerij-korenschoof.nl')
	})

	it('picks nobody for an unknown sender or a failed read', async () => {
		mockAxiosGet.mockResolvedValueOnce({ data: { results: [] } })
		expect(await senderParty('piet@example.org')).toEqual({})
		mockAxiosGet.mockRejectedValueOnce(new Error('403'))
		expect(await senderParty('piet@example.org')).toEqual({})
		expect(await senderParty('')).toEqual({})
	})

	it('puts a lead in the default lead pipeline at its default stage', async () => {
		mockAxiosGet.mockResolvedValue({ data: { results: [
			{ id: 'p-req', isDefault: true, entityType: 'request', stages: [{ name: 'Nieuw', order: 1 }] },
			{ id: 'p-sales', isDefault: true, stages: [{ name: 'Gekwalificeerd', order: 2 }, { name: 'Nieuw', order: 1, isDefault: true }] },
		] } })
		expect(await defaultLeadPipeline()).toEqual({ pipeline: 'p-sales', stage: 'Nieuw' })
	})

	it('leaves the pipeline to the person when none can be read', async () => {
		mockAxiosGet.mockRejectedValue(new Error('down'))
		expect(await defaultLeadPipeline()).toEqual({})
	})

	it('reads the pipeline only for a lead', async () => {
		mockAxiosGet.mockResolvedValue({ data: { results: [{ id: 'c-1', email: 'anna@bakkerij-korenschoof.nl', client: 'k-1' }] } })
		expect(await mailValues('ticket', message)).toEqual({ contact: 'c-1', client: 'k-1' })
		expect(mockAxiosGet.mock.calls.map((call) => call[0])).not.toContain('/apps/openregister/api/objects/pipelinq/pipeline')
	})
})

describe('the mail on the new record', () => {
	it('is named after the subject', () => {
		expect(emlFileName('Vraag over mijn factuur', 42)).toBe('Vraag over mijn factuur.eml')
		expect(emlFileName('Re: vraag / antwoord?', 42)).toBe('Re vraag antwoord.eml')
		expect(emlFileName('', 42)).toBe('mail-42.eml')
	})

	it('targets the register, schema and id of the created record', () => {
		expect(recordTarget(context, { id: 'u-1' })).toEqual({ register: '7', schema: '31', id: 'u-1' })
		expect(recordTarget({}, { '@self': { register: 3, schema: 4, id: 'u-2' } })).toEqual({ register: '3', schema: '4', id: 'u-2' })
		expect(recordTarget({}, { title: 'no id' })).toBeNull()
	})

	it('uploads the .eml and every attachment in one call', async () => {
		const count = await fileMailOnRecord({ register: '7', schema: '31', id: 'u-1' }, message, 42)
		expect(count).toBe(2)
		expect(globalThis.fetch.mock.calls.map((call) => call[0])).toEqual([
			'/apps/mail/api/messages/42/export',
			'/apps/mail/api/messages/42/attachment/2',
		])
		const [url, form] = mockAxiosPost.mock.calls[0]
		expect(url).toBe('/apps/openregister/api/v1/objects/7/31/u-1/files-multipart')
		expect(form.getAll('files[]').map((file) => file.name)).toEqual(['Vraag over mijn factuur.eml', 'factuur-2026-114.pdf'])
	})

	it('keeps the record and warns when the upload is refused', async () => {
		mockAxiosPost.mockRejectedValue(new Error('403'))
		vi.spyOn(console, 'error').mockImplementation(() => {})
		expect(await fileTheMail('ticket', context, message, { id: 'u-1' })).toBe(false)
		expect(mockShowWarning).toHaveBeenCalledWith('The ticket is created, but the mail and its attachments could not be saved on it.')
	})

	it('files the mail once the record is created', async () => {
		expect(await fileTheMail('lead', context, message, { id: 'u-1' })).toBe(true)
		expect(mockAxiosPost).toHaveBeenCalledTimes(1)
		expect(mockShowWarning).not.toHaveBeenCalled()
	})
})
