/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The mobile timer's home screen manifest (time-entry-mobile-offline 2.3,
 * REQ-003). Nextcloud's theming app already links a manifest for every app
 * page (`/apps/theming/manifest/pipelinq`, starting at the app's root), and a
 * browser uses only the FIRST `<link rel="manifest">` of a page. A second link
 * from the page template is never read (found live at 375 px), so while the
 * timer page is open it points the page's effective manifest at
 * `img/manifest.webmanifest`, which starts on the timer, and puts the old
 * address back when the page closes.
 *
 * @spec openspec/changes/archive/2026-11-30-time-entry-mobile-offline/tasks.md#task-2.3
 */

/**
 * Point the page's manifest at the timer's own; return a function that puts
 * the page back as it was.
 *
 * @param {string} href The address of the timer's web app manifest.
 * @param {Document} doc The document to change (the page's own by default).
 * @return {() => void} Restores the previous manifest link.
 * @spec openspec/changes/archive/2026-11-30-time-entry-mobile-offline/tasks.md#task-2.3
 */
export function pointManifestAtTimer(href, doc = document) {
	const existing = doc.head.querySelector('link[rel="manifest"]')
	if (existing === null) {
		const link = doc.createElement('link')
		link.rel = 'manifest'
		link.href = href
		doc.head.appendChild(link)
		return () => link.remove()
	}

	const previous = existing.getAttribute('href')
	const previousCrossOrigin = existing.getAttribute('crossorigin')
	existing.setAttribute('href', href)
	existing.removeAttribute('crossorigin')
	return () => {
		existing.setAttribute('href', previous)
		if (previousCrossOrigin !== null) {
			existing.setAttribute('crossorigin', previousCrossOrigin)
		}
	}
}
