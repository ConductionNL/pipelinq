/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The row actions of the BI export lists: the list view each page asks for,
 * row navigation, the connection test, the run retry and the job switch.
 */

import { beforeAll, beforeEach, describe, expect, it, vi } from 'vitest'

const mocks = vi.hoisted(() => ({
	openRowTarget: vi.fn(),
	useListView: vi.fn((schema, options) => ({ schema, options })),
	showError: vi.fn(),
	showSuccess: vi.fn(),
	inject: vi.fn(() => 'sidebar-state'),
	exportApi: {
		testDestination: vi.fn(),
		retryRun: vi.fn(),
		enableJob: vi.fn(),
		disableJob: vi.fn(),
	},
}))

vi.mock('@conduction/nextcloud-vue', () => ({
	CnIndexPage: {},
	openRowTarget: mocks.openRowTarget,
	useListView: mocks.useListView,
}))
vi.mock('@nextcloud/dialogs', () => ({
	showError: mocks.showError,
	showSuccess: mocks.showSuccess,
}))
vi.mock('@nextcloud/vue', () => ({ NcButton: {} }))
// The node-environment SFC build wraps setup() in a useSSRContext() call.
vi.mock('vue', async (importOriginal) => ({
	...(await importOriginal()),
	inject: mocks.inject,
	useSSRContext: () => ({}),
}))
vi.mock('../../src/store/modules/object.js', () => ({
	useObjectStore: () => 'object-store',
}))
vi.mock('../../src/services/exportApi.js', () => ({ exportApi: mocks.exportApi }))
vi.mock('../../src/modals/ExportTestRunModal.vue', () => ({ default: {} }))
vi.mock('../../src/components/FullExportSection.vue', () => ({ default: {} }))

const pages = {}

beforeAll(async () => {
	globalThis.t = (app, text) => text
	for (const name of ['ExportJobs']) {
		pages[name] = (await import(`../../src/views/export/${name}.vue`)).default
	}
}, 60000)

beforeEach(() => {
	vi.clearAllMocks()
})

/**
 * A method context: the translator, a router, a refresh and the busy row.
 *
 * @param {object} [extra] Fields to add.
 * @return {object} The context.
 */
function context(extra = {}) {
	return {
		t: globalThis.t,
		$router: { push: vi.fn() },
		refresh: vi.fn(async () => {}),
		busyId: 'untouched',
		...extra,
	}
}

describe('ExportJobs', () => {
	const page = () => pages.ExportJobs

	it('opens a job, starts a new one and opens the test run of a row', () => {
		const ctx = context({ testRunJobId: null })
		page().methods.openJob.call(ctx, { id: 'j-1' }, 'evt')
		expect(mocks.openRowTarget).toHaveBeenCalledWith(
			'evt',
			{ name: 'ExportJobDetail', params: { id: 'j-1' } },
			ctx.$router,
		)
		page().methods.createNew.call(ctx)
		expect(ctx.$router.push).toHaveBeenCalledWith({ name: 'ExportJobNew' })
		page().methods.testRun.call(ctx, { id: 'j-2' })
		expect(ctx.testRunJobId).toBe('j-2')
	})

	it('enables and disables a job, then refreshes the index', async () => {
		const onRefreshEvent = vi.fn(async () => {})
		const ctx = context({ $refs: { index: { onRefreshEvent } } })
		await page().methods.setEnabled.call(ctx, { id: 'j-1' }, true)
		await page().methods.setEnabled.call(ctx, { id: 'j-1' }, false)
		expect(mocks.exportApi.enableJob).toHaveBeenCalledWith('j-1')
		expect(mocks.exportApi.disableJob).toHaveBeenCalledWith('j-1')
		expect(mocks.showSuccess.mock.calls).toEqual([
			['Job enabled'],
			['Job disabled'],
		])
		expect(onRefreshEvent).toHaveBeenCalledTimes(2)
	})

	it('works without a mounted index', async () => {
		await expect(
			page().methods.setEnabled.call(
				context({ $refs: {} }),
				{ id: 'j-1' },
				true,
			),
		).resolves.toBeUndefined()
	})

	it('reports a failed switch and rethrows it so the toggle reverts', async () => {
		const error = new Error('Destination is invalid')
		mocks.exportApi.enableJob.mockRejectedValueOnce(error)
		await expect(
			page().methods.setEnabled.call(
				context({ $refs: {} }),
				{ id: 'j-1' },
				true,
			),
		).rejects.toBe(error)
		expect(mocks.showError).toHaveBeenCalledWith('Could not change job status')
		expect(mocks.showSuccess).not.toHaveBeenCalled()
	})
})
