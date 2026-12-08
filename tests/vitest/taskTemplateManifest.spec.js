/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Tasks page's create dialog offers the task templates
 * (task-templates-admin REQ-TTA-002).
 *
 * @spec openspec/changes/task-templates-admin/specs/callback-management/spec.md#requirement-an-agent-starts-a-task-from-a-template-req-tta-002
 */

import { describe, expect, it } from 'vitest'
import manifest from '../../src/manifest.json'

describe('task templates on the Tasks page', () => {
	it('offers the crmTask record templates on its create dialog', () => {
		const page = manifest.pages.find((candidate) => candidate.id === 'Tasks')
		expect(page.config.register).toBe('pipelinq')
		expect(page.config.schema).toBe('crmTask')
		expect(page.config.recordTemplates).toBe(true)
	})
})
