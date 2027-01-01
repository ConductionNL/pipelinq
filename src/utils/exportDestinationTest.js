/*!
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 */

import { showError, showSuccess } from '@nextcloud/dialogs'
import { emit } from '@nextcloud/event-bus'
import { translate as t } from '@nextcloud/l10n'
import { exportApi } from '../services/exportApi.js'

/**
 * Say whether a tested connection works.
 *
 * @param {boolean} valid Whether the export controller found the connection valid.
 * @return {void}
 */
function announce(valid) {
	if (valid) {
		showSuccess(t('pipelinq', 'Connection valid'))
	} else {
		showError(t('pipelinq', 'Connection failed'))
	}
}

/**
 * The Test connection row action of the export destination list. The export
 * controller answers 200 with `valid: false` for a connection that fails, so
 * a plain api-call action would report success for both; this reads the
 * answer and says which it was, then asks the page to read its rows again so
 * the validation status and time show the new result.
 *
 * @param {{item: object}} context The row action context; `item` is the row.
 * @return {Promise<boolean>} Whether the connection is valid.
 * @spec openspec/specs/bi-export-and-data-warehouse-sink/spec.md#requirement-destination-configuration-and-validation-req-bie-001
 */
export async function testExportDestination({ item } = {}) {
	const id = item?.id
	if (!id) {
		return false
	}
	let valid
	try {
		valid = (await exportApi.testDestination(id))?.valid === true
	} catch {
		showError(t('pipelinq', 'Connection test failed'))
		return false
	}
	announce(valid)
	emit('cn:page:refresh', {})
	return valid
}
