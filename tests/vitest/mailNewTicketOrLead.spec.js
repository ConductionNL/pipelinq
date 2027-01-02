// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A mail becomes a ticket or a lead from OpenRegister's Mail panel: pipelinq
 * offers its own dialog for both, seeds it with what the mail tells (the
 * sender's contact and client, the default pipeline for a lead). Filing the mail
 * on the record is server-side (MailConnectedListener).
 *
 * @spec openspec/specs/mail-to-ticket-or-lead/spec.md
 */

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

const mockAxiosGet = vi.fn()
const mockAxiosPost = vi.fn()
vi.mock('@nextcloud/axios', () => ({
	default: {
		get: (...args) => mockAxiosGet(...args),
		post: (...args) => mockAxiosPost(...args),
	},
}))
vi.mock('@nextcloud/router', () => ({
	generateUrl: (url, params = {}) =>
		url.replace(/\{(\w+)\}/g, (match, key) =>
			key in params ? String(params[key]) : match,
		),
	generateFilePath: (app, type, file) => `/apps/${app}/${type}/${file}`,
}))
vi.mock('@nextcloud/l10n', () => ({
	translate: (app, text) => text,
	translatePlural: (app, one) => one,
}))
const mockOpenActionForm = vi.fn()
vi.mock('@conduction/nextcloud-vue', () => ({
	openActionForm: (...args) => mockOpenActionForm(...args),
}))
vi.mock('../../src/pinia.js', () => ({ default: {} }))
vi.mock('../../src/registry.js', () => ({ default: {} }))
vi.mock('../../src/manifest.json', () => ({ default: { pages: [] } }))

const { MAIL_CREATE_KINDS, actionFromMail, mailCreateAction, mailCreateTitle } =
	await import('../../src/mailCreateDialog/kinds.js')
const { defaultLeadPipeline, plainBody, senderAddress, senderParty } =
	await import('../../src/mailCreateDialog/mailContext.js')
const {
	OBJECT_CREATED_EVENT,
	installPageContext,
	mailText,
	mailValues,
	openMailCreateDialog,
} = await import('../../src/mailCreateDialog/openMailCreateDialog.js')

const message = {
	databaseId: 42,
	subject: 'Vraag over mijn factuur',
	from: [{ label: 'Anna de Bakker', email: 'Anna@Bakkerij-Korenschoof.nl' }],
	attachments: [
		{
			id: '2',
			fileName: 'factuur-2026-114.pdf',
			mime: 'application/pdf',
			downloadUrl: '/apps/mail/api/messages/42/attachment/2',
		},
	],
}

beforeEach(() => {
	mockAxiosPost.mockResolvedValue({ data: {} })
})

afterEach(() => {
	mockAxiosGet.mockReset()
	mockAxiosPost.mockReset()
})

describe('the Mail entry', () => {
	it('offers a ticket and a lead', async () => {
		window.OCA = {}
		await import('../../src/mail-create-dialog.js')
		const entries = window.OCA.OpenRegister.mailCreateDialogs
		expect(entries.map((entry) => [entry.register, entry.schema])).toEqual([
			['pipelinq', 'ticket'],
			['pipelinq', 'lead'],
		])
		expect(entries.every((entry) => typeof entry.open === 'function')).toBe(true)
		expect(MAIL_CREATE_KINDS).toEqual(['ticket', 'lead'])
	})

	it("names each section in the reader's language", async () => {
		const entries = window.OCA.OpenRegister.mailCreateDialogs
		expect(entries.map((entry) => entry.title)).toEqual(['Ticket', 'Lead'])
		expect(mailCreateTitle('contact')).toBeNull()
	})

	it('names them with the titles the page carries, so Mail needs no pipelinq catalogue (mail-entry-translations-on-demand)', async () => {
		vi.resetModules()
		window.OCA = {}
		const carried = document.createElement('input')
		carried.type = 'hidden'
		carried.id = 'initial-state-pipelinq-mailCreateTitles'
		carried.value = btoa(JSON.stringify({ ticket: 'Verzoek', lead: 'Kans' }))
		document.body.appendChild(carried)
		try {
			await import('../../src/mail-create-dialog.js')
			expect(
				window.OCA.OpenRegister.mailCreateDialogs.map(
					(entry) => entry.title,
				),
			).toEqual(['Verzoek', 'Kans'])
		} finally {
			carried.remove()
		}
	})

	it('asks for no catalogue until a dialog opens, then loads it first (mail-entry-translations-on-demand)', async () => {
		vi.resetModules()
		window.OCA = {}
		const own = document.createElement('script')
		own.src =
			'http://localhost/apps/pipelinq/js/pipelinq-mail-create-dialog-l10nOnDemand.js?v=k1'
		Object.defineProperty(document, 'currentScript', {
			value: own,
			configurable: true,
		})
		document.documentElement.setAttribute('lang', 'nl')
		const dialog = vi.fn(() => 'opened')
		vi.doMock('../../src/mailCreateDialog/openMailCreateDialog.js', () => ({
			openMailCreateDialog: dialog,
		}))
		try {
			await import('../../src/mail-create-dialog.js')
			Object.defineProperty(document, 'currentScript', {
				value: null,
				configurable: true,
			})
			const tags = () =>
				[...document.head.querySelectorAll('script')].filter((tag) =>
					tag.src.includes('/l10n/'),
				)
			expect(tags()).toHaveLength(0)
			const opening = window.OCA.OpenRegister.mailCreateDialogs[0].open({
				message: {},
			})
			await vi.waitFor(() => expect(tags()).toHaveLength(1))
			expect(tags()[0].src).toBe(
				'http://localhost/apps/pipelinq/l10n/nl.js?v=k1',
			)
			expect(dialog).not.toHaveBeenCalled()
			tags()[0].onload()
			await expect(opening).resolves.toBe('opened')
			expect(dialog).toHaveBeenCalledWith('ticket', { message: {} })
		} finally {
			vi.doUnmock('../../src/mailCreateDialog/openMailCreateDialog.js')
			document.documentElement.removeAttribute('lang')
			document.head.innerHTML = ''
		}
	})
})

describe('the form a mail opens', () => {
	it('makes a request ticket on channel email', () => {
		const action = mailCreateAction('ticket')
		expect(action).toMatchObject({
			type: 'open-form',
			register: 'pipelinq',
			schema: 'ticket',
		})
		expect(action.props).toEqual({
			ticketType: 'request',
			channel: 'email',
			status: 'new',
		})
		expect(action.includeFields).toEqual(
			expect.arrayContaining(['title', 'client', 'contact', 'description']),
		)
		expect(action.fieldOverrides.title.order).toBe(1)
		expect(action.fieldOverrides.description).toEqual({
			order: 6,
			widget: 'textarea',
		})
	})

	it('makes an open lead with source email that asks for the pipeline', () => {
		const action = mailCreateAction('lead')
		expect(action).toMatchObject({
			type: 'open-form',
			schema: 'lead',
			props: { source: 'email', status: 'open' },
		})
		expect(action.includeFields).toContain('pipeline')
	})

	it.each(MAIL_CREATE_KINDS)(
		'creates a client from the %s form through the New client dialog, so it is saved contact-first',
		(kind) => {
			const client = mailCreateAction(kind).fieldOverrides.client
			expect(client.createModal).toBe('ClientCreateDialog')
			expect(client.order).toBe(2)
		},
	)

	it('has no form for another schema', () => {
		expect(mailCreateAction('client')).toBeNull()
	})

	it('seeds the mail values under the fixed ones and drops empty ones', () => {
		const opened = actionFromMail(mailCreateAction('ticket'), {
			title: 'Vraag',
			ticketType: 'complaint',
			contact: 'c-1',
			client: '',
		})
		expect(opened.props).toEqual({
			title: 'Vraag',
			contact: 'c-1',
			ticketType: 'request',
			channel: 'email',
			status: 'new',
		})
	})
})

describe('what the mail tells', () => {
	it('reads the sender address in lower case', () => {
		expect(senderAddress(message)).toBe('anna@bakkerij-korenschoof.nl')
		expect(senderAddress({ from: [{ email: 'not an address' }] })).toBe('')
		expect(senderAddress({})).toBe('')
	})

	it('picks the contact with that address and its client', async () => {
		mockAxiosGet.mockResolvedValue({
			data: {
				results: [
					{ id: 'c-2', email: 'other@bakkerij-korenschoof.nl' },
					{
						id: 'c-1',
						email: 'Anna@bakkerij-korenschoof.nl',
						client: 'k-1',
					},
				],
			},
		})
		expect(await senderParty('anna@bakkerij-korenschoof.nl')).toEqual({
			contact: 'c-1',
			client: 'k-1',
		})
		expect(mockAxiosGet.mock.calls[0][0]).toBe(
			'/apps/openregister/api/objects/pipelinq/contact',
		)
		expect(mockAxiosGet.mock.calls[0][1].params.email).toBe(
			'anna@bakkerij-korenschoof.nl',
		)
	})

	it('picks nobody for an unknown sender or a failed read', async () => {
		mockAxiosGet.mockResolvedValueOnce({ data: { results: [] } })
		expect(await senderParty('piet@example.org')).toEqual({})
		mockAxiosGet.mockRejectedValueOnce(new Error('403'))
		expect(await senderParty('piet@example.org')).toEqual({})
		expect(await senderParty('')).toEqual({})
	})

	it('puts a lead in the default lead pipeline at its default stage', async () => {
		mockAxiosGet.mockResolvedValue({
			data: {
				results: [
					{
						id: 'p-req',
						isDefault: true,
						entityType: 'request',
						stages: [{ name: 'Nieuw', order: 1 }],
					},
					{
						id: 'p-sales',
						isDefault: true,
						stages: [
							{ name: 'Gekwalificeerd', order: 2 },
							{ name: 'Nieuw', order: 1, isDefault: true },
						],
					},
				],
			},
		})
		expect(await defaultLeadPipeline()).toEqual({
			pipeline: 'p-sales',
			stage: 'Nieuw',
		})
	})

	it('leaves the pipeline to the person when none can be read', async () => {
		mockAxiosGet.mockRejectedValue(new Error('down'))
		expect(await defaultLeadPipeline()).toEqual({})
	})

	it('reads the pipeline only for a lead', async () => {
		mockAxiosGet.mockResolvedValue({
			data: {
				results: [
					{
						id: 'c-1',
						email: 'anna@bakkerij-korenschoof.nl',
						client: 'k-1',
					},
				],
			},
		})
		expect(await mailValues('ticket', message)).toEqual({
			contact: 'c-1',
			client: 'k-1',
		})
		expect(mockAxiosGet.mock.calls.map((call) => call[0])).not.toContain(
			'/apps/openregister/api/objects/pipelinq/pipeline',
		)
	})
})

describe('the dialog', () => {
	it('opens the seeded action through the library and resolves with what it created', async () => {
		mockAxiosGet.mockResolvedValue({ data: { results: [] } })
		mockOpenActionForm.mockResolvedValueOnce({ id: 't-1' })
		const created = await openMailCreateDialog('ticket', {
			initialData: { title: 'Vraag' },
			mail: { accountId: 1, messageId: 42 },
		})
		expect(created).toEqual({ id: 't-1' })
		const [action, options] = mockOpenActionForm.mock.calls[0]
		expect(action.type).toBe('open-form')
		expect(options.setup).toBe(installPageContext)
	})

	it("puts the mail's own text, not the template's header dump, in the description", async () => {
		mockAxiosGet.mockImplementation((url) =>
			Promise.resolve(
				url.endsWith('/body')
					? {
							data: {
								data: {
									body: 'Hallo,\n\nEr is ingelogd.\r\nGroet',
									hasHtmlBody: false,
								},
							},
						}
					: { data: { results: [] } },
			),
		)
		mockOpenActionForm.mockResolvedValueOnce({ id: 't-1' })
		await openMailCreateDialog('ticket', {
			initialData: {
				title: 'Beveiligingsmelding',
				description:
					'From: Google <no-reply@accounts.google.com> Received: 2026-12-22 Mail: 7/193654',
			},
			mail: { accountId: 7, messageId: 193654 },
		})
		const [action] = mockOpenActionForm.mock.calls.at(-1)
		expect(action.props.description).toBe('Hallo,\n\nEr is ingelogd.\nGroet')
		expect(action.props.title).toBe('Beveiligingsmelding')
		mockAxiosGet.mockReset()
	})

	it('resolves with the record the store announced when the dialog closed before reporting it', async () => {
		mockAxiosGet.mockResolvedValue({ data: { results: [] } })
		mockOpenActionForm.mockImplementationOnce(async () => {
			window.dispatchEvent(
				new CustomEvent(OBJECT_CREATED_EVENT, {
					detail: { schema: 'lead', object: { id: 'l-9' } },
				}),
			)
			window.dispatchEvent(
				new CustomEvent(OBJECT_CREATED_EVENT, {
					detail: { schema: 'ticket', object: { id: 't-7' } },
				}),
			)
			return null
		})
		expect(
			await openMailCreateDialog('ticket', {
				mail: { accountId: 7, messageId: 193654 },
			}),
		).toEqual({ id: 't-7' })
		window.dispatchEvent(
			new CustomEvent(OBJECT_CREATED_EVENT, {
				detail: { schema: 'ticket', object: { id: 't-8' } },
			}),
		)
		mockOpenActionForm.mockResolvedValueOnce(null)
		expect(
			await openMailCreateDialog('ticket', { mail: { messageId: 42 } }),
		).toBeNull()
	})

	it('resolves with null when the dialog closes without a record', async () => {
		mockAxiosGet.mockResolvedValue({ data: { results: [] } })
		mockOpenActionForm.mockResolvedValueOnce(null)
		expect(
			await openMailCreateDialog('ticket', { mail: { messageId: 42 } }),
		).toBeNull()
	})

	it("gives the dialog the store, look, manifest, registry and translations of pipelinq's own pages", () => {
		const provided = {}
		const app = {
			use: vi.fn(),
			provide: (key, value) => {
				provided[key] = value
			},
			config: { globalProperties: {} },
		}
		installPageContext(app)
		expect(app.use).toHaveBeenCalledTimes(1)
		expect(Object.keys(provided).sort()).toEqual([
			'cnLook',
			'cnManifest',
			'cnRegistry',
			'cnTranslate',
		])
		expect(provided.cnTranslate('Ticket')).toBe('Ticket')
		expect(typeof app.config.globalProperties.t).toBe('function')
		expect(typeof app.config.globalProperties.n).toBe('function')
	})
})

describe('the mail text', () => {
	it('keeps the paragraphs of an HTML body and drops its markup', () => {
		expect(
			plainBody({
				hasHtmlBody: true,
				body: '<p>Hallo,</p><p>Er is   ingelogd<br>op een nieuw apparaat.</p><div><a href="https://x.test">Bekijk</a></div>',
			}),
		).toBe('Hallo,\n\nEr is ingelogd\nop een nieuw apparaat.\n\nBekijk')
		expect(plainBody({ body: '  a\n\n\n\nb  ' })).toBe('a\n\nb')
		expect(plainBody({})).toBe('')
	})

	it('fills notes for a lead, and nothing when the body cannot be read', async () => {
		mockAxiosGet.mockResolvedValueOnce({
			data: { data: { body: 'Offerte graag' } },
		})
		expect(await mailText('lead', 3)).toEqual({ notes: 'Offerte graag' })
		mockAxiosGet.mockRejectedValueOnce(new Error('403'))
		expect(await mailText('ticket', 3)).toEqual({})
	})
})
