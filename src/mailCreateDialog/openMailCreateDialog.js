// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * Mount pipelinq's New ticket or New lead dialog on Mail's page for
 * OpenRegister's Mail panel and resolve with the created record, or with null
 * when the person cancels. The panel then connects the mail to the record, and
 * pipelinq files the mail on it server-side (MailConnectedListener), the same
 * way as for a mail connected to an existing ticket or lead.
 *
 * @spec openspec/specs/mail-to-ticket-or-lead/spec.md
 */

import { translatePlural as n, translate as t } from '@nextcloud/l10n'
import { createApp, h } from 'vue'
import MailCreateHost from './MailCreateHost.vue'
import { linkLibraryStylesheet } from '../dashboardWidgetApp.js'
import bundledManifest from '../manifest.json'
import pinia from '../pinia.js'
import registry from '../registry.js'
import { actionFromMail, mailCreateAction } from './kinds.js'
import { defaultLeadPipeline, readMessage, senderAddress, senderParty } from './mailContext.js'

/**
 * What the mail tells the form beyond the panel's filled template: the sender's
 * contact and client, and for a lead its pipeline.
 *
 * @param {string} kind `ticket` or `lead`.
 * @param {object} message Mail's record of the message.
 * @return {Promise<object>}
 */
export async function mailValues(kind, message) {
	const [party, placed] = await Promise.all([
		senderParty(senderAddress(message)),
		kind === 'lead' ? defaultLeadPipeline() : Promise.resolve({}),
	])
	return { ...party, ...placed }
}

/**
 * Show the dialog and resolve with what it saved.
 *
 * @param {object} action The seeded open-form action.
 * @return {Promise<object|null>}
 */
function showDialog(action) {
	return new Promise((resolve) => {
		const host = document.createElement('div')
		document.body.appendChild(host)
		const app = createApp({
			render: () => h(MailCreateHost, {
				action,
				onDone: (created) => {
					app.unmount()
					host.remove()
					resolve(created || null)
				},
			}),
		})
		app.use(pinia)
		// What CnAppRoot provides on pipelinq's own pages: the manifest the
		// form's pickers read, the registry and the translations.
		app.provide('cnLook', bundledManifest.look || 'nextcloud')
		app.provide('cnManifest', bundledManifest)
		app.provide('cnRegistry', registry)
		app.provide('cnTranslate', (key) => t('pipelinq', key))
		app.config.globalProperties.t = t
		app.config.globalProperties.n = n
		app.mount(host)
	})
}

/**
 * Open the dialog for a kind.
 *
 * @param {string} kind `ticket` or `lead`.
 * @param {{initialData: object, register: object, schema: object, mail: {accountId: number, messageId: number}}} context What the Mail panel passes.
 * @return {Promise<object|null>} The created record, or null.
 */
export async function openMailCreateDialog(kind, context) {
	const action = mailCreateAction(kind)
	if (!action) {
		throw new Error(`pipelinq makes no ${kind} from a mail`)
	}
	linkLibraryStylesheet()
	const messageId = context?.mail?.messageId
	let message = {}
	try {
		message = await readMessage(messageId)
	} catch {
		// Without Mail's record the form still opens with the panel's values.
	}
	const values = await mailValues(kind, message)
	return showDialog(actionFromMail(action, { ...values, ...(context?.initialData || {}) }))
}
