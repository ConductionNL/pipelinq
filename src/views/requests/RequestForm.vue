<template>
	<div class="request-form" :class="{ 'request-form--board': boardLayout }">
		<!-- Board PqNewRequest, Sjabloon: a request template the admin keeps
		     (Verzoeksjablonen) fills what the agent did not fill in yet
		     (request-templates-admin). Only when there is one. -->
		<div
			v-if="boardLayout && !request && requestTemplates.length > 0"
			class="form-group rf-template"
			data-testid="request-form-template">
			<label>{{ t('pipelinq', 'Template') }}</label>
			<NcSelect
				:modelValue="chosenTemplate"
				:options="templateChoices"
				:aria-label-combobox="t('pipelinq', 'Template')"
				labelOutside
				label="name"
				:clearable="false"
				@update:modelValue="chooseTemplate" />
			<p
				v-if="templateHint"
				class="rf-hint"
				data-testid="request-form-template-hint">
				{{ templateHint }}
			</p>
		</div>

		<!-- The kind of ticket (board layout only; the edit form keeps the
		     ticket's kind). -->
		<div
			v-if="boardLayout"
			class="form-group rf-type"
			data-testid="request-form-type">
			<label :id="typeLabelId">{{ t('pipelinq', 'What is it?') }}</label>
			<div
				class="rf-type__options"
				role="radiogroup"
				:aria-labelledby="typeLabelId">
				<!-- eslint-disable @nextcloud/no-deprecated-library-props -- NcRadioGroup migration is a separate change -->
				<NcCheckboxRadioSwitch
					v-for="option in typeOptions"
					:key="option.value"
					v-model="form.ticketType"
					:value="option.value"
					name="request-form-type"
					type="radio"
					buttonVariant>
					<template #icon>
						<component :is="option.icon" :size="18" />
					</template>
					{{ option.label }}
				</NcCheckboxRadioSwitch>
				<!-- eslint-enable @nextcloud/no-deprecated-library-props -->
			</div>
		</div>

		<!-- Title -->
		<div class="form-group rf-title">
			<NcTextField
				:modelValue="form.title"
				:label="
					boardLayout ? t('pipelinq', 'Subject') : t('pipelinq', 'Title')
				"
				:error="showTitleError"
				:helperText="showTitleError ? errors.title : ''"
				@update:modelValue="onTitleInput" />
		</div>

		<!-- Description -->
		<div class="form-group rf-description">
			<NcTextArea
				v-if="boardLayout"
				:modelValue="form.description"
				:label="t('pipelinq', 'What does the customer ask?')"
				resize="vertical"
				@update:modelValue="(v) => (form.description = v)" />
			<NcTextField
				v-else
				:modelValue="form.description"
				:label="t('pipelinq', 'Description')"
				@update:modelValue="(v) => (form.description = v)" />
		</div>

		<!-- Status + Priority row; in the board layout Priority + Handler, and
		     Status under More details. -->
		<div class="form-row rf-priority">
			<div
				v-if="!boardLayout || showMore"
				class="form-group"
				:class="{ 'rf-status': boardLayout }">
				<label>{{ t('pipelinq', 'Status') }}</label>
				<NcSelect
					v-model="form.status"
					:options="statusOptions"
					:reduce="(o) => o.value"
					:aria-label-combobox="t('pipelinq', 'Status')"
					labelOutside
					:clearable="false"
					:placeholder="t('pipelinq', 'Status')" />
			</div>
			<div class="form-group">
				<label>{{ t('pipelinq', 'Priority') }}</label>
				<NcSelect
					v-model="form.priority"
					:options="priorityOptions"
					:reduce="(o) => o.value"
					:aria-label-combobox="t('pipelinq', 'Priority')"
					labelOutside
					:clearable="false"
					:placeholder="t('pipelinq', 'Priority')" />
			</div>
			<div
				v-if="boardLayout"
				class="form-group"
				data-testid="request-form-assignee">
				<label>{{ t('pipelinq', 'Handler') }}</label>
				<NcSelect
					v-model="form.assignee"
					:options="assigneeOptions"
					:aria-label-combobox="t('pipelinq', 'Handler')"
					labelOutside
					label="label"
					:reduce="(o) => o.value"
					:clearable="false" />
				<p class="rf-hint">
					{{ t('pipelinq', 'Or leave it in the queue') }}
				</p>
			</div>
		</div>

		<!-- Channel + Category row -->
		<div class="form-row rf-channel">
			<div class="form-group">
				<label>{{ t('pipelinq', 'Channel') }}</label>
				<NcSelect
					v-model="form.channel"
					:options="channelOptions"
					:aria-label-combobox="t('pipelinq', 'Channel')"
					labelOutside
					:clearable="true"
					:placeholder="t('pipelinq', 'Select channel')" />
			</div>
			<div v-if="categoryChoices.length > 0" class="form-group">
				<label>{{ t('pipelinq', 'Category') }}</label>
				<NcSelect
					:modelValue="selectedCategory"
					:options="categoryChoices"
					:aria-label-combobox="t('pipelinq', 'Category')"
					labelOutside
					:clearable="true"
					:placeholder="t('pipelinq', 'Select a category')"
					@update:modelValue="
						(option) => (form.category = option ? option.value : '')
					" />
			</div>
			<div v-else class="form-group">
				<NcTextField
					:modelValue="form.category"
					:label="t('pipelinq', 'Category')"
					@update:modelValue="(v) => (form.category = v)" />
			</div>
		</div>

		<!-- Requested at -->
		<div v-if="!boardLayout || showMore" class="form-group rf-more">
			<NcDateTimePickerNative
				:modelValue="occurredAtDate"
				:label="t('pipelinq', 'Requested at')"
				type="date"
				@update:modelValue="occurredAtDate = $event" />
		</div>

		<!-- Client + Contact. Contact is scoped to the chosen client and stays
		     disabled until there is one — the same cascade Stage has on
		     Pipeline below. Both can create what they cannot find. -->
		<div class="form-row rf-client">
			<div class="form-group" data-testid="request-form-client">
				<CnSearchSelect
					v-if="boardLayout"
					class="rf-client__search"
					:modelValue="form.client || null"
					:options="clientOptions"
					:loading="clientSearching"
					:filterable="false"
					:inputLabel="t('pipelinq', 'Client')"
					:placeholder="t('pipelinq', 'Search by name')"
					data-testid="request-form-client-search"
					@search="onClientSearch"
					@update:modelValue="onClientChange" />
				<CnResourceSelect
					v-else
					register="pipelinq"
					schema="client"
					labelField="name"
					:modelValue="form.client || ''"
					:inputId="`${fieldIdBase}-client`"
					:inputLabel="t('pipelinq', 'Client')"
					:placeholder="t('pipelinq', 'Select or create a client')"
					:preload="true"
					:createHandler="createClient"
					@update:modelValue="onClientChange" />
				<div v-if="boardLayout" class="rf-client__actions">
					<NcButton
						v-if="brpAllowed"
						variant="secondary"
						class="cn-button--tonal"
						:disabled="lookupSaving"
						data-testid="request-form-client-brp"
						@click="brpDialogOpen = true">
						<template #icon>
							<CardAccountDetailsOutline :size="16" />
						</template>
						{{ t('pipelinq', 'Look up in the BRP') }}
					</NcButton>
					<NcButton
						variant="secondary"
						class="cn-button--tonal"
						:disabled="lookupSaving"
						data-testid="request-form-client-kvk"
						@click="kvkDialogOpen = true">
						<template #icon>
							<DomainIcon :size="16" />
						</template>
						{{ t('pipelinq', 'Look up in the KVK') }}
					</NcButton>
					<NcButton
						variant="secondary"
						class="cn-button--tonal"
						@click="newClient">
						<template #icon>
							<AccountPlusOutline :size="16" />
						</template>
						{{ t('pipelinq', 'New client') }}
					</NcButton>
				</div>
				<p v-if="boardLayout" class="rf-hint">
					{{
						t('pipelinq', 'or leave it empty for an anonymous question')
					}}
				</p>
			</div>
			<div
				v-if="!boardLayout || showMore"
				class="form-group"
				:class="{ 'rf-more': boardLayout }"
				data-testid="request-form-contact">
				<CnResourceSelect
					register="pipelinq"
					schema="contact"
					labelField="name"
					:modelValue="form.contact || ''"
					:inputId="`${fieldIdBase}-contact`"
					:inputLabel="t('pipelinq', 'Contact')"
					:filters="contactFilters"
					:disabled="!form.client"
					:preload="true"
					:createHandler="createContact"
					:placeholder="
						form.client
							? t('pipelinq', 'Select or create a contact')
							: t('pipelinq', 'Select a client first')
					"
					@update:modelValue="(v) => (form.contact = v || null)" />
			</div>
		</div>

		<ClientBrpLookupDialog
			v-if="brpDialogOpen"
			@found="onBrpPersonFound"
			@close="brpDialogOpen = false" />
		<ClientKvkLookupDialog
			v-if="kvkDialogOpen"
			@picked="onKvkCompanyPicked"
			@close="kvkDialogOpen = false" />
		<ClientCreateDialog
			v-if="clientDialogOpen"
			:name="pendingName"
			stayOnPage
			@created="onClientCreated"
			@close="closeClientDialog" />
		<ContactCreateDialog
			v-if="contactDialogOpen"
			:client="form.client"
			:name="pendingName"
			@created="onContactCreated"
			@close="closeContactDialog" />

		<!-- Pipeline + Stage row -->
		<div v-if="!boardLayout || showMore" class="form-row rf-more">
			<div class="form-group" data-testid="request-form-pipeline">
				<label>{{ t('pipelinq', 'Pipeline') }}</label>
				<NcSelect
					v-model="form.pipeline"
					:options="pipelineOptions"
					:aria-label-combobox="t('pipelinq', 'Pipeline')"
					labelOutside
					:clearable="true"
					label="label"
					:reduce="(o) => o.value"
					:placeholder="t('pipelinq', 'Select pipeline')"
					@update:modelValue="onPipelineChange" />
			</div>
			<div class="form-group" data-testid="request-form-stage">
				<label>{{ t('pipelinq', 'Stage') }}</label>
				<NcSelect
					v-model="form.stage"
					:options="stageOptions"
					:aria-label-combobox="t('pipelinq', 'Stage')"
					labelOutside
					:clearable="true"
					:disabled="!form.pipeline"
					:placeholder="
						form.pipeline
							? t('pipelinq', 'Select stage')
							: t('pipelinq', 'Select pipeline first')
					" />
			</div>
		</div>

		<p v-if="boardLayout" class="rf-note" data-testid="request-form-term">
			<ClockOutline :size="18" class="rf-note__icon" />
			<span>
				{{
					termNote
					|| t(
						'pipelinq',
						'The deadline follows from the kind of ticket and its service level. A conversation is also saved as a contact moment on this ticket.',
					)
				}}
			</span>
		</p>
		<div v-if="boardLayout" class="rf-more-toggle">
			<NcButton
				variant="tertiary"
				:aria-expanded="showMore ? 'true' : 'false'"
				data-testid="request-form-more"
				@click="showMore = !showMore">
				{{
					showMore
						? t('pipelinq', 'Fewer details')
						: t('pipelinq', 'More details')
				}}
			</NcButton>
		</div>

		<!-- Actions -->
		<div v-if="showActions" class="form-actions">
			<NcButton variant="tertiary" @click="$emit('cancel')">
				{{ t('pipelinq', 'Cancel') }}
			</NcButton>
			<NcButton variant="primary" :disabled="!isValid" @click="onSave">
				{{ isEdit ? t('pipelinq', 'Save') : t('pipelinq', 'Create') }}
			</NcButton>
		</div>
	</div>
</template>

<script>
import { CnResourceSelect, CnSearchSelect } from '@conduction/nextcloud-vue'
import { getCurrentUser } from '@nextcloud/auth'
import {
	NcButton,
	NcCheckboxRadioSwitch,
	NcDateTimePickerNative,
	NcSelect,
	NcTextArea,
	NcTextField,
} from '@nextcloud/vue'
import AccountPlusOutline from 'vue-material-design-icons/AccountPlusOutline.vue'
import AlertCircleOutline from 'vue-material-design-icons/AlertCircleOutline.vue'
import AlertOutline from 'vue-material-design-icons/AlertOutline.vue'
import CardAccountDetailsOutline from 'vue-material-design-icons/CardAccountDetailsOutline.vue'
import ClockOutline from 'vue-material-design-icons/ClockOutline.vue'
import DomainIcon from 'vue-material-design-icons/Domain.vue'
import MessageTextOutline from 'vue-material-design-icons/MessageTextOutline.vue'
import PhoneOutline from 'vue-material-design-icons/PhoneOutline.vue'
import ClientBrpLookupDialog from '../../dialogs/ClientBrpLookupDialog.vue'
import ClientCreateDialog from '../../dialogs/ClientCreateDialog.vue'
import ClientKvkLookupDialog from '../../dialogs/ClientKvkLookupDialog.vue'
import ContactCreateDialog from '../../dialogs/ContactCreateDialog.vue'
import hostedFormMixin from '../../mixins/hostedFormMixin.js'
import linkedPartyCascadeMixin from '../../mixins/linkedPartyCascadeMixin.js'
import pipelineStageMixin from '../../mixins/pipelineStageMixin.js'
import {
	clientFromBrpPerson,
	clientFromKvkCompany,
	matchingClient,
	openTicketCounts,
} from '../../services/clientLookups.js'
import {
	createLookedUpClient,
	fetchBrpAccess,
	lookupFailed,
} from '../../services/clientLookupsApi.js'
import { toDateInputString, toDateObject } from '../../services/localeUtils.js'
import { pipelineAppliesTo } from '../../services/pipelineUtils.js'
import {
	getAllowedTransitions,
	getPriorityLabel,
	getStatusLabel,
} from '../../services/requestStatus.js'
import {
	applyTemplate,
	fetchRequestTemplates,
	titlePlaceholder,
	wordList,
} from '../../services/requestTemplateAdmin.js'
import { dueDayWords, fetchTerm, termWords } from '../../services/requestTerm.js'
import {
	categoryOptions,
	fetchTicketCategories,
} from '../../services/ticketCategories.js'
import { useObjectStore } from '../../store/modules/object.js'
import { useRequestChannelsStore } from '../../store/modules/requestChannels.js'
import { fieldsOr, withoutEmptyFields } from '../../utils/formFields.js'

/**
 * An existing request as the form edits it.
 *
 * @param {object} request The stored request.
 * @return {object} The form.
 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-requests-ui/tasks.md#task-42
 */
function formFromRequest(request) {
	return {
		id: request.id,
		...fieldsOr(request, {
			title: '',
			description: '',
			status: 'new',
			priority: 'normal',
			channel: null,
			category: '',
			occurredAt: null,
			client: null,
			contact: null,
			pipeline: null,
			stage: null,
		}),
	}
}

export default {
	name: 'RequestForm',
	components: {
		AccountPlusOutline,
		CardAccountDetailsOutline,
		ClientBrpLookupDialog,
		ClientCreateDialog,
		ClientKvkLookupDialog,
		DomainIcon,
		ClockOutline,
		CnResourceSelect,
		CnSearchSelect,
		ContactCreateDialog,
		NcButton,
		NcCheckboxRadioSwitch,
		NcDateTimePickerNative,
		NcSelect,
		NcTextArea,
		NcTextField,
	},

	mixins: [hostedFormMixin, linkedPartyCascadeMixin, pipelineStageMixin],

	props: {
		request: {
			type: Object,
			default: null,
		},

		preLinkedClient: {
			type: String,
			default: null,
		},

		/**
		 * The create form of board PqNewRequest: the kind of ticket first,
		 * then the client, subject, question, channel and category, priority
		 * and handler; status, requested at, contact, pipeline and stage sit
		 * behind More details. Only for a new ticket.
		 */
		boardLayout: {
			type: Boolean,
			default: false,
		},
	},

	emits: ['cancel', 'save', 'update:valid'],

	data() {
		return {
			/** The tenant's ticketCategory objects, read when the form opens. */
			ticketCategories: [],
			form: {
				title: '',
				description: '',
				status: 'new',
				priority: 'normal',
				channel: null,
				category: '',
				occurredAt: null,
				client: null,
				contact: null,
				pipeline: null,
				stage: null,
			},

			showMore: false,
			titleTouched: false,
			/** The request templates New request offers, and the one chosen. */
			requestTemplates: [],
			chosenTemplate: null,
			/** The fields the chosen template filled. */
			templateFilled: [],
			/** The form as it opened, after its defaults: what the agent has not changed. */
			formStart: null,
			/** The term a new ticket of the chosen kind gets (`GET /api/sla/term`), or null. */
			term: null,
			/** The clients the board's search field lists, as search rows. */
			clientOptions: [],
			clientSearching: false,
			clientSearchTicket: 0,
			/** Whether the session user may look up in the BRP (GET /api/brp/access). */
			brpAllowed: false,
			brpDialogOpen: false,
			kvkDialogOpen: false,
			/** A client from a lookup is being found or created. */
			lookupSaving: false,
			typeLabelId: `request-form-type-${Math.random().toString(36).slice(2, 8)}`,
			/**
			 * The start of the ids the pickers' inputs get. CnResourceSelect
			 * hands NcSelect an empty id unless it is given one, which leaves
			 * the visible label tied to no input: the disabled contact picker
			 * was then named by its placeholder "Select a client first", so it
			 * also answered to "Client".
			 *
			 * @spec openspec/specs/request-management/spec.md#requirement-request-contact-linking-mvp
			 */
			fieldIdBase: `request-form-${Math.random().toString(36).slice(2, 8)}`,

			// Value and label pairs: NcSelect draws an option's `label`, and a
			// bare code would read as the code ("normal").
			priorityOptions: ['low', 'normal', 'high', 'urgent'].map((value) => ({
				value,
				label: getPriorityLabel(value),
			})),

			// Inline-create plumbing. `resolveCreate` is the promise resolver
			// CnResourceSelect is awaiting: the picker hands control to a full
			// dialog and resumes when that dialog resolves (with the created
			// object) or is cancelled (with null).
			clientDialogOpen: false,
			contactDialogOpen: false,
			pendingName: '',
			resolveCreate: null,
		}
	},

	computed: {
		/**
		 * Bridge the stored `occurredAt` string (formerly `requestedAt`, renamed by
		 * unify-ticket-supertype) to NcDateTimePickerNative, which works with Date
		 * objects. The user-facing label stays "Requested at".
		 *
		 * @spec openspec/specs/unify-ticket-supertype/spec.md#requirement-create-surfaces-write-tickets
		 */
		occurredAtDate: {
			/**
			 * @return {Date|null} The stored `occurredAt` as a Date.
			 * @spec openspec/specs/unify-ticket-supertype/spec.md#requirement-create-surfaces-write-tickets
			 */
			get() {
				return toDateObject(this.form.occurredAt)
			},

			/**
			 * @param {Date|null} date The picked date.
			 * @spec openspec/specs/unify-ticket-supertype/spec.md#requirement-create-surfaces-write-tickets
			 */
			set(date) {
				this.form.occurredAt = toDateInputString(date)
			},
		},

		/**
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-requests-ui/tasks.md#task-44
		 */
		objectStore() {
			return useObjectStore()
		},

		/**
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-requests-ui/tasks.md#task-49
		 */
		requestChannelsStore() {
			return useRequestChannelsStore()
		},

		/**
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-requests-ui/tasks.md#task-39
		 */
		channelOptions() {
			return this.requestChannelsStore.channelNames
		},

		/**
		 * The tenant's active categories as select options, the stored one kept.
		 *
		 * @return {Array<{value: string, label: string}>}
		 * @spec openspec/specs/request-management/spec.md#requirement-a-requests-category-is-picked-from-the-tenants-category-list
		 */
		categoryChoices() {
			return categoryOptions(this.ticketCategories, this.form.category)
		},

		/**
		 * The option of the stored category, or null.
		 *
		 * @return {{value: string, label: string}|null}
		 * @spec openspec/specs/request-management/spec.md#requirement-a-requests-category-is-picked-from-the-tenants-category-list
		 */
		selectedCategory() {
			return (
				this.categoryChoices.find(
					(option) => option.value === this.form.category,
				) || null
			)
		},

		/**
		 * The kinds of ticket the board layout offers.
		 *
		 * @return {Array<{value: string, label: string}>}
		 * @spec openspec/specs/unify-ticket-supertype/spec.md#requirement-create-surfaces-write-tickets
		 */
		typeOptions() {
			return [
				{
					value: 'request',
					label: t('pipelinq', 'Request'),
					icon: MessageTextOutline,
				},
				{
					value: 'melding',
					label: t('pipelinq', 'Public-space report'),
					icon: AlertOutline,
				},
				{
					value: 'complaint',
					label: t('pipelinq', 'Complaint'),
					icon: AlertCircleOutline,
				},
				{
					value: 'interaction',
					label: t('pipelinq', 'Contact moment'),
					icon: PhoneOutline,
				},
			]
		},

		/**
		 * The handler choices: the person filling in the form, or nobody so the
		 * ticket waits in the queue.
		 *
		 * @return {Array<{value: string|null, label: string}>}
		 * @spec openspec/specs/unify-ticket-supertype/spec.md#requirement-create-surfaces-write-tickets
		 */
		assigneeOptions() {
			const user = getCurrentUser()
			const options = [
				{ value: null, label: t('pipelinq', 'Nobody, the queue') },
			]
			if (user) {
				options.unshift({
					value: user.uid,
					label: t('pipelinq', 'Me, {name}', {
						name: user.displayName || user.uid,
					}),
				})
			}
			return options
		},

		isEdit() {
			return !!this.request?.id
		},

		/**
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-requests-ui/tasks.md#task-38
		 */
		availableStatuses() {
			if (!this.isEdit) return ['new']
			const current = this.request.status || 'new'
			return [current, ...getAllowedTransitions(current)]
		},

		/**
		 * The statuses as value and label pairs for the Status select.
		 *
		 * @return {Array<{value: string, label: string}>}
		 * @spec openspec/specs/request-management/spec.md
		 */
		statusOptions() {
			return this.availableStatuses.map((value) => ({
				value,
				label: getStatusLabel(value),
			}))
		},

		/**
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-requests-ui/tasks.md#task-48
		 */
		pipelines() {
			return this.objectStore.collections.pipeline || []
		},

		/**
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-requests-ui/tasks.md#task-50
		 */
		requestPipelines() {
			return this.pipelines.filter((p) => pipelineAppliesTo(p, 'request'))
		},

		/**
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-requests-ui/tasks.md#task-47
		 */
		pipelineOptions() {
			return this.requestPipelines.map((p) => ({
				value: p.id,
				label: p.title,
			}))
		},

		/**
		 * "No template" and the request templates, as the board's Sjabloon select.
		 *
		 * @return {Array<object>}
		 * @spec openspec/specs/request-management/spec.md#requirement-new-request-starts-from-a-request-template-req-rta-002
		 */
		templateChoices() {
			return [
				{ uuid: '', name: t('pipelinq', 'No template') },
				...this.requestTemplates,
			]
		},

		/**
		 * What the chosen template filled, as board PqNewRequest says it: "Vult
		 * categorie, prioriteit en kanaal vooraf in; wat je zelf al invulde
		 * blijft staan. De titel wordt "Melding: {locatie}", vul de locatie in."
		 *
		 * @return {string} '' when no template was chosen.
		 * @spec openspec/specs/request-management/spec.md#requirement-new-request-starts-from-a-request-template-req-rta-002
		 */
		templateHint() {
			if (!this.chosenTemplate || !this.chosenTemplate.uuid) {
				return ''
			}
			const labels = {
				description: t('pipelinq', 'Description'),
				category: t('pipelinq', 'Category'),
				priority: t('pipelinq', 'Priority'),
				channel: t('pipelinq', 'Channel'),
				pipeline: t('pipelinq', 'Pipeline'),
			}
			const language = document.documentElement.lang || 'en'
			const words = this.templateFilled
				.filter((key) => labels[key])
				.map((key) => labels[key])
			const parts = [
				words.length > 0
					? t(
							'pipelinq',
							'Fills in {fields} in advance; what you filled in yourself stays.',
							{ fields: wordList(words, language) },
						)
					: t('pipelinq', 'What you filled in yourself stays.'),
			]
			const placeholder = this.templateFilled.includes('title')
				? titlePlaceholder(this.form.title)
				: ''
			if (placeholder !== '') {
				parts.push(
					t(
						'pipelinq',
						'The title becomes "{title}", fill in the {placeholder}.',
						{ title: this.form.title, placeholder },
					),
				)
			}
			return parts.join(' ')
		},

		/**
		 * The term in the board's words: "De termijn volgt uit de soort: een
		 * verzoek wordt binnen 2 werkdagen beantwoord, dus uiterlijk 9 oktober.
		 * Het gesprek wordt ook als contactmoment bij dit verzoek opgeslagen."
		 *
		 * @return {string} '' when the kind has no term (the note then says it in general).
		 * @spec openspec/specs/sla-engine-and-escalation/spec.md#requirement-new-request-names-the-term-the-kind-gets-req-rtn-001
		 */
		termNote() {
			if (!this.term) {
				return ''
			}
			const words = termWords(this.term.duration, this.term.calendar)
			const day = dueDayWords(
				this.term.dueAt,
				document.documentElement.lang || 'en',
			)
			if (words === '' || day === '') {
				return ''
			}
			return [
				t(
					'pipelinq',
					'The term follows from the kind: a request is answered within {term}, so by {date}.',
					{ term: words, date: day },
				),
				t(
					'pipelinq',
					'A conversation is also saved as a contact moment on this ticket.',
				),
			].join(' ')
		},

		/**
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-requests-ui/tasks.md#task-43
		 */
		errors() {
			const errors = {}
			if (!this.form.title || !this.form.title.trim()) {
				errors.title = t('pipelinq', 'Title is required')
			}
			return errors
		},

		/**
		 * Whether the subject's "required" message shows: only once someone
		 * typed in the field, so a new form does not open in error.
		 *
		 * @return {boolean}
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-requests-ui/tasks.md#task-43
		 */
		showTitleError() {
			return this.titleTouched && !!this.errors.title
		},
	},

	watch: {
		/**
		 * Read the term again when the kind changes.
		 *
		 * @param {string} ticketType The chosen kind.
		 * @spec openspec/specs/sla-engine-and-escalation/spec.md#requirement-new-request-names-the-term-the-kind-gets-req-rtn-001
		 */
		'form.ticketType': function (ticketType) {
			this.loadTerm(ticketType)
		},
	},

	/**
	 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-requests-ui/tasks.md#task-42
	 */
	async created() {
		// What a new request starts with that needs no data is set before the
		// reads below, so a ticket saved while they are still on their way is
		// already the agent's. Set after them, a save mid-suite (a slower
		// server) stored no assignee and the ticket never reached My work.
		if (!this.request) {
			this.prepareNewRequest()
		}

		const [, , categories, templates] = await Promise.all([
			this.objectStore.fetchCollection('pipeline', { _limit: 100 }),
			this.requestChannelsStore.fetchChannels(),
			fetchTicketCategories(),
			this.boardLayout && !this.request ? fetchRequestTemplates() : [],
		])
		this.ticketCategories = categories
		this.requestTemplates = templates
		if (this.boardLayout && !this.request) {
			this.loadBrpAccess()
		}

		if (this.request) {
			this.form = formFromRequest(this.request)
			return
		}
		// The default pipeline is known only once the pipelines are read.
		this.autoAssignDefaultPipeline()
		this.formStart = { ...this.form }
	},

	methods: {
		/**
		 * A client as a row of the board's search list: initials, the name,
		 * and what kind of client it is and where.
		 *
		 * Every row is a client that exists, so it is marked known; when the
		 * open tickets were counted, the row names them too.
		 *
		 * @param {object} client A client object.
		 * @param {number|null} [openTickets] Its open tickets, or null when not counted.
		 * @return {{id: string, label: string, secondary: string, avatar: boolean}} The row.
		 * @spec openspec/changes/request-dialog-client-lookups/specs/request-management/spec.md#requirement-the-new-request-dialog-finds-the-client-or-looks-them-up
		 */
		clientRow(client, openTickets = null) {
			const kind =
				client.type === 'organization'
					? t('pipelinq', 'Organisation')
					: t('pipelinq', 'Resident')
			const tickets =
				Number.isInteger(openTickets) && openTickets > 0
					? openTickets === 1
						? t('pipelinq', '{count} open ticket', {
								count: openTickets,
							})
						: t('pipelinq', '{count} open tickets', {
								count: openTickets,
							})
					: ''
			return {
				id: client.id,
				label: client.name || '',
				secondary: [
					kind,
					client.address || client.place,
					tickets,
					t('pipelinq', 'Known'),
				]
					.filter(Boolean)
					.join(' · '),

				avatar: true,
			}
		},

		/**
		 * The open tickets of the found clients, counted in one search.
		 * Without an answer the rows simply name none.
		 *
		 * @param {Array<object>} clients The found clients.
		 * @return {Promise<{[clientId: string]: number}>} Client id to open tickets.
		 * @spec openspec/changes/request-dialog-client-lookups/specs/request-management/spec.md#requirement-the-new-request-dialog-finds-the-client-or-looks-them-up
		 */
		async openTicketsOf(clients) {
			const ids = clients.map((c) => c.id).filter(Boolean)
			if (ids.length === 0) {
				return {}
			}
			try {
				const tickets = await this.objectStore.fetchCollectionForOptions(
					'ticket',
					{ client: ids, _limit: 200 },
				)
				return openTicketCounts(tickets)
			} catch {
				return {}
			}
		},

		/**
		 * Whether the session user may look up in the BRP. The server checks
		 * again on every lookup; this only decides whether the pill shows.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/request-dialog-client-lookups/specs/request-management/spec.md#requirement-the-new-request-dialog-finds-the-client-or-looks-them-up
		 */
		async loadBrpAccess() {
			this.brpAllowed = await fetchBrpAccess()
		},

		/**
		 * Put the client a lookup found on the ticket: the existing one with
		 * that identity, else a new one from the found fields.
		 *
		 * @param {object} fields The client fields the lookup made.
		 * @param {object} search The client search that finds the existing one.
		 * @return {Promise<void>}
		 * @spec openspec/changes/request-dialog-client-lookups/specs/request-management/spec.md#requirement-the-new-request-dialog-finds-the-client-or-looks-them-up
		 */
		async useLookedUpClient(fields, search) {
			if (!fields.name) {
				lookupFailed(
					t('pipelinq', 'The lookup gave no name to make a client from.'),
				)
				return
			}
			this.lookupSaving = true
			try {
				const candidates = await this.objectStore.fetchCollectionForOptions(
					'client',
					{ ...search, _limit: 20 },
				)
				let client = matchingClient(candidates, fields)
				if (!client) {
					client = await createLookedUpClient(fields)
				}
				if (!client || !client.id) {
					lookupFailed(t('pipelinq', 'Failed to create client.'))
					return
				}
				this.clientOptions = [
					this.clientRow(client),
					...this.clientOptions.filter((o) => o.id !== client.id),
				]
				this.onClientChange(client.id)
			} catch {
				lookupFailed(t('pipelinq', 'Failed to create client.'))
			} finally {
				this.lookupSaving = false
			}
		},

		/**
		 * A person the BRP found: the resident client with the same name and
		 * address, or a new one. The BSN is not part of it.
		 *
		 * @param {object} person The `persoon` of the lookup.
		 * @return {Promise<void>}
		 * @spec openspec/changes/request-dialog-client-lookups/specs/request-management/spec.md#requirement-the-new-request-dialog-finds-the-client-or-looks-them-up
		 */
		async onBrpPersonFound(person) {
			this.brpDialogOpen = false
			const fields = clientFromBrpPerson(person)
			await this.useLookedUpClient(fields, {
				_search: fields.name,
				type: 'person',
			})
		},

		/**
		 * A company picked from the KVK: the client with its KVK number, or a
		 * new organisation client.
		 *
		 * @param {object} company The KVK search row.
		 * @return {Promise<void>}
		 * @spec openspec/changes/request-dialog-client-lookups/specs/request-management/spec.md#requirement-the-new-request-dialog-finds-the-client-or-looks-them-up
		 */
		async onKvkCompanyPicked(company) {
			this.kvkDialogOpen = false
			const fields = clientFromKvkCompany(company)
			await this.useLookedUpClient(fields, { kvkNumber: fields.kvkNumber })
		},

		/**
		 * List the clients matching the typed name. A slower answer to an
		 * older search never replaces a newer one.
		 *
		 * @param {string} query The typed text.
		 * @return {Promise<void>}
		 * @spec openspec/changes/request-dialog-client-lookups/specs/request-management/spec.md#requirement-the-new-request-dialog-finds-the-client-or-looks-them-up
		 */
		async onClientSearch(query) {
			const term = (query || '').trim()
			const ticket = ++this.clientSearchTicket
			if (term === '') {
				this.clientOptions = this.clientOptions.filter(
					(o) => o.id === this.form.client,
				)
				return
			}
			this.clientSearching = true
			try {
				const found = await this.objectStore.fetchCollectionForOptions(
					'client',
					{ _search: term, _limit: 20 },
				)
				const clients = Array.isArray(found) ? found : []
				if (ticket === this.clientSearchTicket) {
					this.clientOptions = clients.map((c) => this.clientRow(c))
				}
				const open = await this.openTicketsOf(clients)
				if (ticket === this.clientSearchTicket) {
					this.clientOptions = clients.map((c) =>
						this.clientRow(c, open[c.id] || 0),
					)
				}
			} catch {
				if (ticket === this.clientSearchTicket) {
					this.clientOptions = []
				}
			} finally {
				if (ticket === this.clientSearchTicket) {
					this.clientSearching = false
				}
			}
		},

		/**
		 * Put the client the form opened with (or just created) in the list,
		 * so the field shows its name.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/request-dialog-client-lookups/specs/request-management/spec.md#requirement-the-new-request-dialog-finds-the-client-or-looks-them-up
		 */
		async loadPickedClient() {
			const id = this.form.client
			if (!id || this.clientOptions.some((o) => o.id === id)) {
				return
			}
			try {
				const client = await this.objectStore.fetchObject(
					'client',
					String(id),
				)
				if (client && this.form.client === id) {
					this.clientOptions = [
						this.clientRow(client),
						...this.clientOptions,
					]
				}
			} catch {
				// The field then shows the id rather than failing the form.
			}
		},

		/**
		 * Create a client from the New client button and put it on the ticket.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/lead-management/spec.md#requirement-linked-party-selection-on-the-create-form-mvp
		 */
		async newClient() {
			const created = await this.createClient('')
			if (created && created.id) {
				this.clientOptions = [
					this.clientRow(created),
					...this.clientOptions.filter((o) => o.id !== created.id),
				]
				this.onClientChange(created.id)
			}
		},

		/**
		 * Fill the form from a request template: only the fields the agent
		 * did not change; "No template" fills nothing.
		 *
		 * @param {object|null} template The chosen template.
		 * @return {void}
		 * @spec openspec/specs/request-management/spec.md#requirement-new-request-starts-from-a-request-template-req-rta-002
		 */
		chooseTemplate(template) {
			this.chosenTemplate = template
			if (!template || !template.uuid) {
				this.templateFilled = []
				return
			}
			const { form, filled } = applyTemplate(
				this.form,
				this.formStart,
				template,
			)
			this.form = form
			this.templateFilled = filled
		},

		/**
		 * Read the term a new ticket of the kind gets (board layout, new
		 * ticket only); an answer for a kind the agent has since left is
		 * dropped.
		 *
		 * @param {string} ticketType The kind.
		 * @return {Promise<void>}
		 * @spec openspec/specs/sla-engine-and-escalation/spec.md#requirement-new-request-names-the-term-the-kind-gets-req-rtn-001
		 */
		async loadTerm(ticketType) {
			if (!this.boardLayout || this.request) {
				return
			}
			const term = await fetchTerm(ticketType)
			if (this.form.ticketType === ticketType) {
				this.term = term
			}
		},

		/**
		 * A new request: the client it was opened on; on the board, the
		 * picked client, the request type and the current user as handler.
		 * The default pipeline follows once the pipelines are read (created).
		 *
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-requests-ui/tasks.md#task-42
		 */
		prepareNewRequest() {
			if (this.preLinkedClient) {
				this.form.client = this.preLinkedClient
			}
			if (this.boardLayout) {
				this.loadPickedClient()
				this.form.ticketType = 'request'
				this.form.assignee = getCurrentUser()?.uid || null
			}
		},

		/**
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-requests-ui/tasks.md#task-37
		 */
		autoAssignDefaultPipeline() {
			const defaultPipeline = this.requestPipelines.find((p) => p.isDefault)
			if (defaultPipeline) {
				this.form.pipeline = defaultPipeline.id
				this.placeOnFirstOpenStage(defaultPipeline)
			}
		},

		/**
		 * @param {string} value The typed subject.
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-requests-ui/tasks.md#task-43
		 */
		onTitleInput(value) {
			this.form.title = value
			this.titleTouched = true
		},

		/**
		 * Emits the request without its empty fields.
		 *
		 * @spec openspec/specs/request-management/spec.md#requirement-a-requests-category-is-picked-from-the-tenants-category-list
		 */
		onSave() {
			this.titleTouched = true
			if (!this.isValid) return

			const data = withoutEmptyFields({ ...this.form }, [
				'channel',
				'occurredAt',
				'client',
				'contact',
				'pipeline',
				'stage',
				'category',
				'assignee',
				'ticketType',
			])

			this.$emit('save', data)
		},
	},
}
</script>

<style scoped src="../formLayout.css"></style>

<style scoped>
.request-form {
	max-width: 600px;
}

.request-form--board {
	display: flex;
	flex-direction: column;
	max-width: none;
}

.request-form--board .rf-type {
	order: 1;
}

.request-form--board .rf-client {
	order: 2;
}

.request-form--board .rf-title {
	order: 3;
}

.request-form--board .rf-description {
	order: 4;
}

.request-form--board .rf-channel {
	order: 5;
}

.request-form--board .rf-priority {
	order: 6;
}

.request-form--board .rf-note {
	order: 7;
}

.request-form--board .rf-more-toggle {
	order: 8;
}

.request-form--board .rf-more {
	order: 9;
}

.rf-type__options {
	display: flex;
	flex-wrap: wrap;
	gap: 8px;
}

.rf-client__actions {
	display: flex;
	flex-wrap: wrap;
	gap: 8px;
	margin-top: 8px;
}

.rf-note {
	display: flex;
	gap: 10px;
	align-items: flex-start;
	margin: 0;
	padding: 12px 14px;
	border-radius: 10px;
	background: var(--color-background-hover);
	color: var(--color-main-text);
	font-size: 14px;
}

.rf-note__icon {
	flex: none;
	color: var(--color-text-maxcontrast);
}

.rf-hint {
	margin: 4px 0 0;
	color: var(--color-text-maxcontrast);
	font-size: 13px;
}
</style>
