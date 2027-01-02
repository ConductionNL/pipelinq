<!--
  - SPDX-License-Identifier: EUPL-1.2
  - SPDX-FileCopyrightText: 2026 Conduction B.V.
-->
<template>
	<RecordTemplateSection
		class="request-templates"
		:name="t('pipelinq', 'Request templates')"
		:description="
			t(
				'pipelinq',
				'Fill in the New request form in advance. A template has a name, a title or title pattern, a description, a category, a priority, a channel and possibly a pipeline.',
			)
		"
		:emptyText="t('pipelinq', 'No request templates yet.')"
		:nameHeader="t('pipelinq', 'Name')"
		:source="source"
		:fields="fields"
		:cells="cells"
		:deleteQuestion="deleteQuestion"
		:translateProblem="problemText"
		testidPrefix="request-template" />
</template>

<script>
import RecordTemplateSection from '../../components/admin/RecordTemplateSection.vue'
import { pipelineAppliesTo } from '../../services/pipelineUtils.js'
import { requestChannelLabel } from '../../services/requestChannelLabels.js'
import { getPriorityLabel } from '../../services/requestStatus.js'
import {
	REQUEST_PRIORITIES,
	REQUEST_TEMPLATE_FIELDS,
	REQUEST_TEMPLATE_SOURCE,
} from '../../services/requestTemplateAdmin.js'
import {
	categoryOptions,
	fetchTicketCategories,
} from '../../services/ticketCategories.js'
import { useObjectStore } from '../../store/modules/object.js'
import { useRequestChannelsStore } from '../../store/modules/requestChannels.js'

/**
 * The request templates an admin keeps (board PqAdmin, Verzoeksjablonen). Each
 * is an OpenRegister record template of pipelinq's ticket, saved public; New
 * request offers them (board PqNewRequest, Sjabloon).
 *
 * @spec openspec/specs/request-management/spec.md#requirement-an-admin-keeps-the-request-templates-on-the-admin-page-req-rta-001
 */
export default {
	name: 'RequestTemplateSettings',
	components: { RecordTemplateSection },

	data() {
		return { source: REQUEST_TEMPLATE_SOURCE, categories: [], pipelines: [] }
	},

	computed: {
		/**
		 * @return {Array<string>} The tenant's request channels.
		 * @spec openspec/specs/request-management/spec.md#requirement-an-admin-keeps-the-request-templates-on-the-admin-page-req-rta-001
		 */
		channels() {
			return useRequestChannelsStore().channelNames
		},

		/**
		 * The fields a request template fills, with their words and choices.
		 *
		 * @return {Array<object>}
		 * @spec openspec/specs/request-management/spec.md#requirement-an-admin-keeps-the-request-templates-on-the-admin-page-req-rta-001
		 */
		fields() {
			const labels = {
				title: { label: t('pipelinq', 'Title') },
				description: { label: t('pipelinq', 'Description') },
				category: {
					label: t('pipelinq', 'Category'),
					options: categoryOptions(this.categories).map((option) => ({
						id: option.value,
						label: option.label,
					})),
				},

				priority: {
					label: t('pipelinq', 'Priority'),
					options: REQUEST_PRIORITIES.map((id) => ({
						id,
						label: getPriorityLabel(id),
					})),
				},

				channel: {
					label: t('pipelinq', 'Channel'),
					options: this.channels.map((name) => ({
						id: name,
						label: requestChannelLabel(name),
					})),
				},

				pipeline: {
					label: t('pipelinq', 'Pipeline'),
					options: this.pipelines.map((pipeline) => ({
						id: pipeline.id,
						label: pipeline.title || pipeline.id,
					})),
				},
			}
			return REQUEST_TEMPLATE_FIELDS.map((field) => ({
				...field,
				...labels[field.key],
			}))
		},

		/**
		 * The board's columns after Naam: Titel, Categorie, and Prioriteit, kanaal, pijplijn.
		 *
		 * @return {Array<object>}
		 * @spec openspec/specs/request-management/spec.md#requirement-an-admin-keeps-the-request-templates-on-the-admin-page-req-rta-001
		 */
		cells() {
			return [
				{
					id: 'title',
					label: t('pipelinq', 'Title'),
					text: (template) => template.values?.title ?? '',
				},
				{
					id: 'category',
					label: t('pipelinq', 'Category'),
					text: (template) =>
						this.optionLabel('category', template.values?.category),
				},
				{
					id: 'routing',
					label: t('pipelinq', 'Priority, channel, pipeline'),
					text: this.routingText,
				},
			]
		},
	},

	/**
	 * Read the categories, channels and request pipelines for the selects.
	 *
	 * @spec openspec/specs/request-management/spec.md#requirement-an-admin-keeps-the-request-templates-on-the-admin-page-req-rta-001
	 */
	mounted() {
		this.loadChoices()
	},

	methods: {
		/**
		 * Read what the selects offer. A failed read leaves a select empty and
		 * a stored value as it is.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/request-management/spec.md#requirement-an-admin-keeps-the-request-templates-on-the-admin-page-req-rta-001
		 */
		async loadChoices() {
			const objectStore = useObjectStore()
			const [categories] = await Promise.all([
				fetchTicketCategories(),
				useRequestChannelsStore()
					.fetchChannels()
					.catch(() => null),
				Promise.resolve(
					objectStore.fetchCollection('pipeline', { _limit: 100 }),
				).catch(() => null),
			])
			this.categories = categories
			const pipelines = objectStore.collections?.pipeline
			this.pipelines = (Array.isArray(pipelines) ? pipelines : []).filter(
				(pipeline) => pipelineAppliesTo(pipeline, 'request'),
			)
		},

		/**
		 * @param {string} key A select field's key.
		 * @param {string} value A stored value.
		 * @return {string} The option's words, or the value itself.
		 * @spec openspec/specs/request-management/spec.md#requirement-an-admin-keeps-the-request-templates-on-the-admin-page-req-rta-001
		 */
		optionLabel(key, value) {
			if (!value) {
				return ''
			}
			const field = this.fields.find((candidate) => candidate.key === key)
			const option = (field?.options ?? []).find(
				(candidate) => candidate.id === value,
			)
			return option?.label ?? value
		},

		/**
		 * Priority, channel and pipeline in words, as "Normaal · Website · Service".
		 *
		 * @param {object} template A stored template.
		 * @return {string}
		 * @spec openspec/specs/request-management/spec.md#requirement-an-admin-keeps-the-request-templates-on-the-admin-page-req-rta-001
		 */
		routingText(template) {
			return ['priority', 'channel', 'pipeline']
				.map((key) => this.optionLabel(key, template.values?.[key]))
				.filter((words) => words !== '')
				.join(' · ')
		},

		/**
		 * @param {string} name A template's name.
		 * @return {string} The delete question.
		 * @spec openspec/specs/request-management/spec.md#requirement-an-admin-keeps-the-request-templates-on-the-admin-page-req-rta-001
		 */
		deleteQuestion(name) {
			return t(
				'pipelinq',
				'Delete template "{name}"? Agents are no longer offered it when they create a request.',
				{ name },
			)
		},

		/**
		 * @param {string} problem A request template problem as the checks name it.
		 * @return {string} The problem in the reader's language.
		 * @spec openspec/specs/request-management/spec.md#requirement-an-admin-keeps-the-request-templates-on-the-admin-page-req-rta-001
		 */
		problemText(problem) {
			const texts = {
				'The title has at most 255 characters.': t(
					'pipelinq',
					'The title has at most 255 characters.',
				),

				'Choose a priority from the list.': t(
					'pipelinq',
					'Choose a priority from the list.',
				),
			}
			return texts[problem] ?? problem
		},
	},
}
</script>
