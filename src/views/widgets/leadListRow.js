/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * The row a compact lead list widget draws for one lead: its title above a
 * line of facts. Deals overview and my leads differ only in which facts they
 * show, so the row is built here once.
 */

import { translate as t } from '@nextcloud/l10n'
import { toText } from '../../utils/widgetText.js'

/**
 * Build the row of one lead.
 *
 * @param {object} lead The lead object.
 * @param {Array<string>} facts The facts of the second line; empty ones are left out.
 * @return {{id: string, mainText: string, subText: string}} The row.
 */
export function leadListRow(lead, facts) {
	return {
		id: lead.id,
		mainText: toText(lead.title) || t('pipelinq', 'Untitled lead'),
		subText: facts.filter(Boolean).join(' · '),
	}
}
