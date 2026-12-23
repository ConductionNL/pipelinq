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

import { openActionForm } from '@conduction/nextcloud-vue'

/**
 * The window event the library's object store sends for every record it
 * creates (`dispatchObjectCreated`).
 */
export const OBJECT_CREATED_EVENT = 'cn-walkthrough:object-created'
import { translatePlural as n, translate as t } from '@nextcloud/l10n'
import { linkLibraryStylesheet } from '../dashboardWidgetApp.js'
import bundledManifest from '../manifest.json'
import pinia from '../pinia.js'
import registry from '../registry.js'
import { actionFromMail, MAIL_CREATE_KINDS, mailCreateAction } from './kinds.js'
import {
	defaultLeadPipeline,
	plainBody,
	readBody,
	readMessage,
	senderAddress,
	senderParty,
} from './mailContext.js'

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
 * The mail's text for the kind's text field, or nothing when it is unreadable.
 *
 * @param {string} kind `ticket` or `lead`.
 * @param {number|string} messageId Mail's id of the message.
 * @return {Promise<object>} `{ description }` or `{ notes }`, or `{}`.
 */
export async function mailText(kind, messageId) {
	try {
		const text = plainBody(await readBody(messageId))
		if (text === '') {
			return {}
		}
		return kind === 'lead' ? { notes: text } : { description: text }
	} catch {
		return {}
	}
}

/**
 * Give the dialog's Vue app what CnAppRoot provides on pipelinq's own pages:
 * the store, the look, the manifest the form's pickers read, the registry and
 * the translations.
 *
 * @spec openspec/specs/mail-to-ticket-or-lead/spec.md
 * @param {object} app The dialog's Vue app, before it mounts.
 * @return {void}
 */
export function installPageContext(app) {
	app.use(pinia)
	app.provide('cnLook', bundledManifest.look || 'nextcloud')
	app.provide('cnManifest', bundledManifest)
	app.provide('cnRegistry', registry)
	app.provide('cnTranslate', (key) => t('pipelinq', key))
	app.config.globalProperties.t = t
	app.config.globalProperties.n = n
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
	// The mail's own text, paragraphs kept, replaces the template's header
	// dump: the mail itself is linked to the record, so its sender, date and
	// reference need not be repeated in the text.
	const text = await mailText(kind, messageId)
	// The library mounts the action's dialog without its button bar and
	// resolves with the created record, or null when it closes without one.
	// The dialog can close before it reports what it saved (its auto-close
	// timer against the save's own follow-up), so the record the store
	// announced while the dialog was open is the fallback: without it the
	// panel connects nothing and the mail never reaches the record.
	const announced = watchCreated(kind)
	try {
		const created = await openActionForm(
			actionFromMail(action, {
				...values,
				...(context?.initialData || {}),
				...text,
			}),
			{ setup: installPageContext },
		)
		return created || announced.record()
	} finally {
		announced.stop()
	}
}

/**
 * Listen for the record of a kind the object store announces as created.
 *
 * @param {string} kind `ticket` or `lead`.
 * @return {{record: function(): (object|null), stop: function(): void}}
 */
export function watchCreated(kind) {
	let record = null
	const listener = (event) => {
		const detail = event?.detail || {}
		const object = detail.object || null
		const schema = String(detail.schema ?? '')
		// The store names the schema by slug or by id; only a record that is
		// plainly the other kind is passed over.
		const other = MAIL_CREATE_KINDS.find(
			(candidate) => candidate !== kind && candidate === schema,
		)
		if (record || !object || other) {
			return
		}
		if (object.id || object.uuid || object['@self']?.id) {
			record = object
		}
	}
	window.addEventListener(OBJECT_CREATED_EVENT, listener)
	return {
		record: () => record,
		stop: () => window.removeEventListener(OBJECT_CREATED_EVENT, listener),
	}
}
