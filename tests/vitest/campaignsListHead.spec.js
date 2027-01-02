// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * The campaigns list draws the page head board PqCampaigns draws: the title
 * without an icon, Download, Campaign report and the primary New campaign
 * with its plus. Without showTitle the head was not drawn at all.
 *
 * @spec openspec/specs/marketing-campaigns/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'
import campaigns from '../../src/manifest.d/78-marketing-campaigns.json'

const config = campaigns.pages.find((p) => p.id === 'Campaigns').config
const nl = JSON.parse(
	fs.readFileSync(path.resolve(__dirname, '../../l10n/source/nl.json'), 'utf8'),
).translations

describe('the campaigns list head (board PqCampaigns)', () => {
	it('shows the title without an icon', () => {
		expect(config.showTitle).toBe(true)
		expect(config.showTitleIcon).toBe(false)
	})

	it('has the board buttons in the board order, New campaign primary with a plus', () => {
		expect(config.headerButtons.map((b) => nl[b.label])).toEqual([
			'Downloaden',
			'Campagnerapport',
			'Nieuwe campagne',
		])
		expect(config.headerButtons[2]).toMatchObject({
			action: 'add',
			variant: 'primary',
			icon: 'Plus',
		})
		expect(config.headerButtons.slice(0, 2).every((b) => b.icon)).toBe(true)
	})
})
