// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The duration clock and the contact moment draft. The quick log starts its
 * duration clock when it opens, and the clock writes the running time into
 * the form every second. Found live (30 Nov 2026): every tick restarted the
 * draft's two seconds of quiet, so while the clock ran the draft was never
 * written and a closed tab lost what the agent had typed. A tick now updates
 * the waiting draft without restarting its quiet time, and a running clock on
 * its own is not a draft.
 *
 * @spec openspec/specs/contact-moment-drafts/spec.md#requirement-a-manual-contact-moment-is-kept-as-a-private-draft-req-cmd2-001
 */

import { afterEach, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/router', () => ({ generateUrl: (p) => '/index.php' + p }))
vi.mock('../../src/store/modules/object.js', () => ({ useObjectStore: () => ({}) }))

let mixin
let DraftAutosaver

beforeAll(async () => {
	window.OC = { requestToken: 'tok' }
	mixin = (await import('../../src/mixins/contactMomentDraftMixin.js')).default
	DraftAutosaver = (await import('../../src/services/contactMomentDraft.js'))
		.DraftAutosaver
})

beforeEach(() => {
	vi.useFakeTimers()
})

afterEach(() => {
	vi.useRealTimers()
})

/**
 * A quick log host: the mixin's data and methods, a form, and a real
 * autosaver whose writes are recorded.
 *
 * @return {{ctx: object, write: Function, remove: Function}} The host and its spies.
 */
function quickLog() {
	const write = vi.fn().mockResolvedValue(undefined)
	const remove = vi.fn().mockResolvedValue(undefined)
	const ctx = {
		...mixin.data(),
		draftWatching: true,
		author: 'sanne',
		draftContext: { author: 'sanne', clientId: 'c1', requestId: null },
		draftDefaults: {},
		form: { title: '', notes: '', duration: '', client: 'c1' },
	}
	for (const [name, fn] of Object.entries(mixin.methods)) {
		ctx[name] = fn.bind(ctx)
	}
	ctx.autosaver = new DraftAutosaver({ write, remove, delayMs: 2000 })
	return { ctx, write, remove }
}

/**
 * Let the clock run: write a new time into the form every second.
 *
 * @param {object} ctx The host.
 * @param {number} from The first second.
 * @param {number} seconds How many seconds.
 */
async function tick(ctx, from, seconds) {
	for (let s = from; s < from + seconds; s++) {
		ctx.form.duration = `PT${s}S`
		ctx.scheduleDraft()
		await vi.advanceTimersByTimeAsync(1000)
	}
}

describe('the draft while the duration clock runs', () => {
	it('is written two seconds after the last typing, although the clock keeps ticking', async () => {
		const { ctx, write } = quickLog()
		await tick(ctx, 1, 3)
		ctx.form.title = 'Adreswijziging'
		ctx.form.notes = 'Belt morgen terug'
		ctx.scheduleDraft()
		await tick(ctx, 4, 4)

		expect(write).toHaveBeenCalledTimes(1)
		const [payload] = write.mock.calls[0]
		expect(payload.title).toBe('Adreswijziging')
		expect(payload.notes).toBe('Belt morgen terug')
		expect(payload['@self']).toEqual({ status: 'draft' })
		// The write carries the time the clock showed when it fired.
		expect(payload.duration).toMatch(/^PT\d+S$/)
	})

	it('writes nothing for a running clock alone', async () => {
		const { ctx, write } = quickLog()
		await tick(ctx, 1, 10)
		expect(write).not.toHaveBeenCalled()
	})

	it('keeps the latest time for the flush when the page closes', async () => {
		const { ctx, write } = quickLog()
		ctx.form.title = 'Adreswijziging'
		ctx.scheduleDraft()
		await vi.advanceTimersByTimeAsync(2000)
		expect(write).toHaveBeenCalledTimes(1)

		await tick(ctx, 3, 5)
		expect(write).toHaveBeenCalledTimes(1)

		await ctx.autosaver.flush({ keepalive: true })
		expect(write).toHaveBeenCalledTimes(2)
		expect(write.mock.calls[1][0].duration).toBe('PT7S')
		expect(write.mock.calls[1][1]).toEqual({ keepalive: true })
	})

	it('still restarts the quiet time for typing', async () => {
		const { ctx, write } = quickLog()
		ctx.form.title = 'A'
		ctx.scheduleDraft()
		await vi.advanceTimersByTimeAsync(1500)
		ctx.form.title = 'Ad'
		ctx.scheduleDraft()
		await vi.advanceTimersByTimeAsync(1500)
		expect(write).not.toHaveBeenCalled()
		await vi.advanceTimersByTimeAsync(500)
		expect(write).toHaveBeenCalledTimes(1)
		expect(write.mock.calls[0][0].title).toBe('Ad')
	})
})

describe('DraftAutosaver.refresh', () => {
	it('replaces the waiting draft without moving its timer', async () => {
		const write = vi.fn().mockResolvedValue(undefined)
		const saver = new DraftAutosaver({ write, remove: vi.fn(), delayMs: 2000 })
		saver.schedule({ title: 'a' })
		await vi.advanceTimersByTimeAsync(1500)
		saver.refresh({ title: 'a', duration: 'PT2S' })
		await vi.advanceTimersByTimeAsync(500)
		expect(write).toHaveBeenCalledTimes(1)
		expect(write.mock.calls[0][0]).toEqual({ title: 'a', duration: 'PT2S' })
	})

	it('does nothing for an empty form with nothing waiting, nor after stop', async () => {
		const write = vi.fn().mockResolvedValue(undefined)
		const remove = vi.fn().mockResolvedValue(undefined)
		const saver = new DraftAutosaver({ write, remove, delayMs: 2000 })
		saver.refresh(null)
		await saver.flush()
		expect(remove).not.toHaveBeenCalled()

		saver.stop()
		saver.refresh({ title: 'a' })
		await saver.flush()
		expect(write).not.toHaveBeenCalled()
	})
})
