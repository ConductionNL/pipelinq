// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * File a mail from Nextcloud Mail on a ticket or lead: the message itself as an
 * `.eml` and each of its attachments, stored as the record's files through
 * OpenRegister's own file upload for the object (the same route dossiq files a
 * mail on a case with).
 *
 * Everything is read from Mail's own API as the signed-in user, so a mail the
 * person cannot open cannot be filed either.
 *
 * @spec openspec/changes/mail-new-ticket-or-lead/specs/mail-to-ticket-or-lead/spec.md
 */

import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'

/**
 * The name the mail itself gets on the record: its subject, made safe for a
 * file name, with `.eml`.
 *
 * @param {string} subject The mail's subject.
 * @param {number|string} messageId Mail's id of the message, for a mail without subject.
 * @return {string}
 */
export function emlFileName(subject, messageId) {
	const safe = String(subject || '')
		// eslint-disable-next-line no-control-regex
		.replace(/[\\/:*?"<>|\u0000-\u001f]+/g, ' ')
		.replace(/\s+/g, ' ')
		.trim()
		.slice(0, 120)
		.trim()
	return (safe !== '' ? safe : `mail-${messageId}`) + '.eml'
}

/**
 * The register, schema and id of the created record, as OpenRegister's file
 * upload for an object names them.
 *
 * @param {object} context What the Mail panel passed to the dialog (`register`, `schema`).
 * @param {object} created The created record.
 * @return {{register: string, schema: string, id: string}|null}
 */
export function recordTarget(context, created) {
	const self = created?.['@self'] || {}
	const register = context?.register?.id ?? self.register
	const schema = context?.schema?.id ?? self.schema
	const id = created?.id || created?.uuid || self.id
	if (register === undefined || register === null || schema === undefined || schema === null || !id) {
		return null
	}
	return { register: String(register), schema: String(schema), id: String(id) }
}

/**
 * Download one file as a `File`, named and typed as given or as the download says.
 *
 * @param {string} url Where to read it.
 * @param {string} fileName The name it gets.
 * @param {string} mime The type it gets, when known.
 * @return {Promise<File>}
 */
async function download(url, fileName, mime) {
	const response = await fetch(url, { credentials: 'same-origin' })
	if (!response.ok) {
		throw new Error(`Download of ${fileName} failed with status ${response.status}`)
	}
	const blob = await response.blob()
	return new File([blob], fileName, { type: mime || blob.type || 'application/octet-stream' })
}

/**
 * The files a mail puts on a record: the message as `.eml` first, then each
 * attachment.
 *
 * @param {object} message Mail's record of the message (`id`/`databaseId`, `subject`, `attachments`).
 * @param {number|string} messageId Mail's id of the message.
 * @return {Promise<Array<File>>}
 */
export async function mailFiles(message, messageId) {
	const files = [
		await download(
			generateUrl('/apps/mail/api/messages/{id}/export', { id: messageId }),
			emlFileName(message?.subject, messageId),
			'message/rfc822',
		),
	]
	for (const attachment of message?.attachments || []) {
		if (!attachment?.downloadUrl) {
			continue
		}
		files.push(await download(
			attachment.downloadUrl,
			attachment.fileName || `attachment-${attachment.id}`,
			attachment.mime,
		))
	}
	return files
}

/**
 * File the mail and its attachments on the record.
 *
 * @param {{register: string, schema: string, id: string}} target The record.
 * @param {object} message Mail's record of the message.
 * @param {number|string} messageId Mail's id of the message.
 * @return {Promise<number>} How many files were filed.
 */
export async function fileMailOnRecord(target, message, messageId) {
	const files = await mailFiles(message, messageId)
	const formData = new FormData()
	for (const file of files) {
		formData.append('files[]', file)
	}
	await axios.post(
		generateUrl('/apps/openregister/api/v1/objects/{register}/{schema}/{id}/files-multipart', target),
		formData,
		{ headers: { 'Content-Type': 'multipart/form-data' }, timeout: 30000 },
	)
	return files.length
}
