/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The pipeline a link names: `/pipeline?pipeline=<id or slug>`.
 *
 * @spec openspec/changes/pipeline-deep-link/specs/pipeline/spec.md
 */

/**
 * A title as a slug: lower case, accents dropped, every run of other
 * characters one hyphen. "Uitbreidingen bij klanten" reads
 * `uitbreidingen-bij-klanten`.
 *
 * @param {string} title The title.
 * @return {string} The slug, empty for an empty title.
 * @spec openspec/changes/pipeline-deep-link/specs/pipeline/spec.md#requirement-a-link-opens-the-board-on-the-pipeline-it-names-req-pdl-001
 */
export function pipelineSlug(title) {
	return String(title || '')
		.normalize('NFD')
		.replace(/[̀-ͯ]/g, '')
		.toLowerCase()
		.replace(/[^a-z0-9]+/g, '-')
		.replace(/^-+|-+$/g, '')
}

/**
 * The id of the pipeline a link names. The reference matches a pipeline's
 * id first, then its slug (the object's own slug, or its title as a slug).
 *
 * @param {Array<object>} pipelines The pipelines.
 * @param {string|Array<string>|null|undefined} ref The `pipeline` query value.
 * @return {string|null} The pipeline id, or null when no pipeline matches.
 * @spec openspec/changes/pipeline-deep-link/specs/pipeline/spec.md#requirement-a-link-opens-the-board-on-the-pipeline-it-names-req-pdl-001
 */
export function findLinkedPipeline(pipelines, ref) {
	const value = Array.isArray(ref) ? ref[0] : ref
	if (typeof value !== 'string' || value.trim() === '') return null
	const wanted = value.trim()
	const list = (pipelines || []).filter((p) => p && p.id)

	const byId = list.find((p) => p.id === wanted)
	if (byId) return byId.id

	const slug = pipelineSlug(wanted)
	if (slug === '') return null
	const bySlug = list.find((p) => {
		const own = p.slug || p['@self']?.slug
		return (own && pipelineSlug(own) === slug) || pipelineSlug(p.title) === slug
	})
	return bySlug ? bySlug.id : null
}
