<template>
	<div
		v-if="boardLayout"
		class="client-form client-form--board"
		data-testid="client-form">
		<fieldset class="client-form__type">
			<legend>{{ t('pipelinq', 'Type') }}</legend>
			<NcCheckboxRadioSwitch
				v-for="option in typeOptions"
				:key="option.value"
				v-model="form.type"
				type="radio"
				:value="option.value"
				name="client-type"
				:data-testid="'client-type-' + option.value">
				{{ option.label }}
			</NcCheckboxRadioSwitch>
		</fieldset>
		<!-- The account owner sits under Type, with its note, as board
		     PqNewCustomer draws it (it was under More details). -->
		<div
			class="client-form__field client-form__wide"
			data-testid="client-board-account-owner">
			<label for="client-board-account-owner" class="client-form__label">{{
				t('pipelinq', 'Account owner')
			}}</label>
			<NcSelect
				v-model="form.accountOwner"
				inputId="client-board-account-owner"
				:inputLabel="t('pipelinq', 'Account owner')"
				labelOutside
				:options="userOptions"
				:reduce="(option) => option.id"
				label="displayName"
				:filterable="false"
				:loading="searchingUsers"
				:placeholder="t('pipelinq', 'Search a user')"
				aria-describedby="client-board-account-owner-note"
				data-testid="client-account-owner-select"
				@search="searchUsers" />
			<span id="client-board-account-owner-note" class="client-form__note">{{
				t(
					'pipelinq',
					'The colleague responsible for this client. Set to you by default; it does not limit who may see the client.',
				)
			}}</span>
		</div>
		<div class="client-form__field client-form__wide">
			<label for="client-board-name" class="client-form__label">{{
				t('pipelinq', 'Name')
			}}</label>
			<NcTextField
				id="client-board-name"
				:label="t('pipelinq', 'Name')"
				labelOutside
				:modelValue="form.name"
				:error="!!shownErrors.name"
				:helperText="shownErrors.name"
				:maxlength="255"
				data-testid="client-name-input"
				@update:modelValue="(v) => (form.name = v)" />
		</div>
		<div class="client-form__field">
			<label for="client-board-email" class="client-form__label">{{
				t('pipelinq', 'Email')
			}}</label>
			<NcTextField
				id="client-board-email"
				:label="t('pipelinq', 'Email')"
				labelOutside
				:modelValue="form.email"
				:error="!!shownErrors.email"
				:helperText="shownErrors.email"
				type="email"
				data-testid="client-email-input"
				@update:modelValue="(v) => (form.email = v)" />
		</div>
		<div class="client-form__field">
			<label for="client-board-phone" class="client-form__label">{{
				t('pipelinq', 'Phone')
			}}</label>
			<NcTextField
				id="client-board-phone"
				:label="t('pipelinq', 'Phone')"
				labelOutside
				:modelValue="form.phone"
				:error="!!shownErrors.phone"
				:helperText="shownErrors.phone"
				data-testid="client-phone-input"
				@update:modelValue="(v) => (form.phone = v)" />
		</div>
		<div
			v-if="duplicate"
			class="client-form__wide client-form__duplicate"
			role="status"
			data-testid="client-duplicate">
			<AlertOutline
				class="client-form__duplicate-icon"
				:size="20"
				data-testid="client-duplicate-icon" />
			<span class="client-form__duplicate-body">
				<strong>{{
					t(
						'pipelinq',
						'Possible duplicate: {name} has the same {field}',
						{ name: duplicate.name, field: duplicate.field },
					)
				}}</strong>
				<span class="client-form__duplicate-actions">
					<a :href="duplicate.href" data-testid="client-duplicate-open">{{
						t('pipelinq', 'Open that client')
					}}</a>
					<a
						href="#"
						data-testid="client-duplicate-save"
						@click.prevent="onSave"
						>{{ t('pipelinq', 'Save anyway') }}</a
					>
				</span>
			</span>
		</div>
		<div class="client-form__field client-form__wide">
			<label for="client-board-address" class="client-form__label">{{
				t('pipelinq', 'Address')
			}}</label>
			<NcTextField
				id="client-board-address"
				:label="t('pipelinq', 'Address')"
				labelOutside
				:modelValue="form.address"
				data-testid="client-address-input"
				@update:modelValue="(v) => (form.address = v)" />
		</div>
		<div class="client-form__field">
			<label for="client-board-industry" class="client-form__label">{{
				t('pipelinq', 'Industry')
			}}</label>
			<NcSelect
				v-model="form.industry"
				inputId="client-board-industry"
				:inputLabel="t('pipelinq', 'Industry')"
				labelOutside
				multiple
				:options="industryOptions"
				:placeholder="t('pipelinq', 'Pick sectors')"
				data-testid="client-industry-select" />
		</div>
		<div class="client-form__field">
			<label for="client-board-website" class="client-form__label">{{
				t('pipelinq', 'Website')
			}}</label>
			<NcTextField
				id="client-board-website"
				:label="t('pipelinq', 'Website')"
				labelOutside
				:modelValue="form.website"
				:error="!!shownErrors.website"
				:helperText="shownErrors.website"
				data-testid="client-website-input"
				@update:modelValue="(v) => (form.website = v)" />
		</div>
		<div class="client-form__field client-form__wide">
			<label for="client-board-notes" class="client-form__label">{{
				t('pipelinq', 'Client notes')
			}}</label>
			<NcTextArea
				id="client-board-notes"
				:label="t('pipelinq', 'Client notes')"
				labelOutside
				:modelValue="form.notes"
				rows="3"
				data-testid="client-notes-input"
				@update:modelValue="(v) => (form.notes = v)" />
		</div>
		<details class="client-form__wide client-form__more">
			<summary>{{ t('pipelinq', 'More details') }}</summary>
			<div class="client-form__more-fields">
				<div class="client-form__field">
					<label for="client-board-language" class="client-form__label">{{
						t('pipelinq', 'Correspondence language')
					}}</label>
					<NcSelect
						v-model="form.correspondenceLanguage"
						inputId="client-board-language"
						:inputLabel="t('pipelinq', 'Correspondence language')"
						labelOutside
						:options="languageOptions"
						:reduce="(option) => option.id"
						label="label"
						data-testid="client-language-select" />
				</div>
				<div class="client-form__field">
					<label for="client-board-timezone" class="client-form__label">{{
						t('pipelinq', 'Timezone')
					}}</label>
					<NcSelect
						v-model="form.timezone"
						inputId="client-board-timezone"
						:inputLabel="t('pipelinq', 'Timezone')"
						labelOutside
						:options="timezoneOptions"
						:placeholder="t('pipelinq', 'Select a timezone')"
						data-testid="client-timezone-select" />
				</div>
				<div v-if="partyKindChoices.length" class="client-form__field">
					<label
						for="client-board-party-kind"
						class="client-form__label"
						>{{ t('pipelinq', 'Kind of party') }}</label
					>
					<NcSelect
						v-model="partyKind"
						inputId="client-board-party-kind"
						:inputLabel="t('pipelinq', 'Kind of party')"
						labelOutside
						:options="partyKindChoices"
						:reduce="(option) => option.id"
						label="label"
						:placeholder="t('pipelinq', 'Choose a kind')"
						data-testid="client-party-kind-select" />
				</div>
				<ClientCustomFieldInputs
					v-if="customFields.length"
					:fields="customFields"
					:values="customValues"
					@update:values="(v) => (customValues = v)" />
			</div>
		</details>
	</div>
	<div v-else class="client-form" data-testid="client-form">
		<div class="form-group">
			<label for="client-name">{{ t('pipelinq', 'Name') }} *</label>
			<NcTextField
				id="client-name"
				labelOutside
				:label="t('pipelinq', 'Name')"
				:modelValue="form.name"
				:error="!!shownErrors.name"
				:helperText="shownErrors.name"
				:maxlength="255"
				data-testid="client-name-input"
				@update:modelValue="(v) => (form.name = v)" />
		</div>

		<div class="form-row">
			<div class="form-group">
				<label for="client-type">{{ t('pipelinq', 'Type') }} *</label>
				<NcSelect
					v-model="form.type"
					inputId="client-type"
					:inputLabel="t('pipelinq', 'Type')"
					labelOutside
					:options="typeOptions"
					:reduce="(o) => o.value"
					:placeholder="t('pipelinq', 'Select type')"
					data-testid="client-type-select" />
				<p v-if="shownErrors.type" class="field-error" role="alert">
					{{ shownErrors.type }}
				</p>
			</div>
			<div v-if="partyKindChoices.length" class="form-group">
				<label for="client-party-kind">{{
					t('pipelinq', 'Kind of party')
				}}</label>
				<NcSelect
					v-model="partyKind"
					inputId="client-party-kind"
					:inputLabel="t('pipelinq', 'Kind of party')"
					labelOutside
					:options="partyKindChoices"
					:reduce="(option) => option.id"
					label="label"
					:placeholder="t('pipelinq', 'Choose a kind')"
					data-testid="client-party-kind-select" />
			</div>
			<div class="form-group">
				<label for="client-email">{{ t('pipelinq', 'Email') }}</label>
				<NcTextField
					id="client-email"
					labelOutside
					:label="t('pipelinq', 'Email')"
					:modelValue="form.email"
					:error="!!shownErrors.email"
					:helperText="shownErrors.email"
					type="email"
					data-testid="client-email-input"
					@update:modelValue="(v) => (form.email = v)" />
			</div>
		</div>

		<div class="form-row">
			<div class="form-group">
				<label for="client-phone">{{ t('pipelinq', 'Phone') }}</label>
				<NcTextField
					id="client-phone"
					labelOutside
					:label="t('pipelinq', 'Phone')"
					:modelValue="form.phone"
					:error="!!shownErrors.phone"
					:helperText="shownErrors.phone"
					data-testid="client-phone-input"
					@update:modelValue="(v) => (form.phone = v)" />
			</div>
			<div class="form-group">
				<label for="client-website">{{ t('pipelinq', 'Website') }}</label>
				<NcTextField
					id="client-website"
					labelOutside
					:label="t('pipelinq', 'Website')"
					:modelValue="form.website"
					:error="!!shownErrors.website"
					:helperText="shownErrors.website"
					data-testid="client-website-input"
					@update:modelValue="(v) => (form.website = v)" />
			</div>
		</div>

		<div class="form-row">
			<div class="form-group">
				<label for="client-industry">{{ t('pipelinq', 'Industry') }}</label>
				<NcSelect
					v-model="form.industry"
					inputId="client-industry"
					:inputLabel="t('pipelinq', 'Industry')"
					labelOutside
					multiple
					:options="industryOptions"
					:placeholder="t('pipelinq', 'Pick sectors')"
					data-testid="client-industry-select" />
			</div>
			<!-- Labels from the shared list (shared-label-list). -->
			<div class="form-group" data-testid="client-form-labels">
				<LabelSelect v-model="form.labels" />
			</div>
			<div class="form-group">
				<label for="client-account-owner">{{
					t('pipelinq', 'Account owner')
				}}</label>
				<NcSelect
					v-model="form.accountOwner"
					inputId="client-account-owner"
					:inputLabel="t('pipelinq', 'Account owner')"
					labelOutside
					:options="userOptions"
					:reduce="(option) => option.id"
					label="displayName"
					:filterable="false"
					:loading="searchingUsers"
					:placeholder="t('pipelinq', 'Search a user')"
					data-testid="client-account-owner-select"
					@search="searchUsers" />
			</div>
		</div>

		<div class="form-row">
			<div class="form-group">
				<label for="client-language">{{
					t('pipelinq', 'Correspondence language')
				}}</label>
				<NcSelect
					v-model="form.correspondenceLanguage"
					inputId="client-language"
					:inputLabel="t('pipelinq', 'Correspondence language')"
					labelOutside
					:options="languageOptions"
					:reduce="(option) => option.id"
					label="label"
					data-testid="client-language-select" />
			</div>
			<div class="form-group">
				<label for="client-timezone">{{ t('pipelinq', 'Timezone') }}</label>
				<NcSelect
					v-model="form.timezone"
					inputId="client-timezone"
					:inputLabel="t('pipelinq', 'Timezone')"
					labelOutside
					:options="timezoneOptions"
					:placeholder="t('pipelinq', 'Select a timezone')"
					data-testid="client-timezone-select" />
			</div>
		</div>

		<div class="form-group">
			<label for="client-address">{{ t('pipelinq', 'Address') }}</label>
			<NcTextField
				id="client-address"
				labelOutside
				:label="t('pipelinq', 'Address')"
				:modelValue="form.address"
				data-testid="client-address-input"
				@update:modelValue="(v) => (form.address = v)" />
		</div>

		<div class="form-group">
			<label for="client-notes">{{ t('pipelinq', 'Notes') }}</label>
			<textarea
				id="client-notes"
				v-model="form.notes"
				rows="3"
				data-testid="client-notes-input" />
		</div>

		<fieldset
			v-if="customFields.length"
			class="client-form__other"
			data-testid="client-other-details">
			<legend>{{ t('pipelinq', 'Other details') }}</legend>
			<ClientCustomFieldInputs
				:fields="customFields"
				:values="customValues"
				@update:values="(v) => (customValues = v)" />
		</fieldset>

		<div v-if="showActions" class="client-form__actions">
			<NcButton
				variant="primary"
				:disabled="!isValid"
				data-testid="client-form-save"
				@click="onSave">
				{{ t('pipelinq', 'Save') }}
			</NcButton>
			<NcButton data-testid="client-form-cancel" @click="$emit('cancel')">
				{{ t('pipelinq', 'Cancel') }}
			</NcButton>
		</div>
	</div>
</template>

<script>
import axios from '@nextcloud/axios'
import { getLanguage, translate } from '@nextcloud/l10n'
import { generateOcsUrl, generateUrl } from '@nextcloud/router'
import {
	NcButton,
	NcCheckboxRadioSwitch,
	NcSelect,
	NcTextArea,
	NcTextField,
} from '@nextcloud/vue'
import AlertOutline from 'vue-material-design-icons/AlertOutline.vue'
import ClientCustomFieldInputs from '../../components/ClientCustomFieldInputs.vue'
import LabelSelect from '../../components/LabelSelect.vue'
import touchedErrorsMixin from '../../mixins/touchedErrorsMixin.js'
import {
	customClientFields,
	customFieldValuesOf,
	customFieldValuesToSave,
} from '../../services/clientCustomFields.js'
import { findClientDuplicate } from '../../services/clientDuplicates.js'
import {
	clientPartyKinds,
	partyKindsForType,
} from '../../services/clientPartyKinds.js'
import {
	clientFormFrom,
	defaultLanguage,
	emptyClientForm,
	INDUSTRY_SECTORS,
	prefilledClientFields,
} from '../../utils/clientFormFields.js'
import { CLIENT_TYPE_LABELS, enumOptions } from '../../utils/enumLabels.js'
import { populateFormWatcher } from '../../utils/formFields.js'

const EMAIL_REGEX = /^[^\s@]+@[^\s@]+\.[^\s@]+$/
const PHONE_REGEX = /^[+]?[\d\s\-().]{7,20}$/
const URL_REGEX = /^https?:\/\/.+\..+/

/**
 * The fields checked against a format once filled in, in form order.
 */
const FORMAT_CHECKS = [
	{
		field: 'email',
		pattern: EMAIL_REGEX,
		message: () => t('pipelinq', 'Invalid email format'),
	},
	{
		field: 'phone',
		pattern: PHONE_REGEX,
		message: () => t('pipelinq', 'Invalid phone format'),
	},
	{
		field: 'website',
		pattern: URL_REGEX,
		message: () => t('pipelinq', 'Invalid URL format'),
	},
]

/**
 * What is wrong with the name, if anything.
 *
 * @param {string} name The name typed in.
 * @return {string} The error, or ''.
 * @spec openspec/changes/archive/2026-06-14-reverse-2026-05-26-fe-clients-ui/tasks.md#task-31
 */
function nameError(name) {
	if (!name.trim()) {
		return t('pipelinq', 'Name is required')
	}
	return name.length > 255
		? t('pipelinq', 'Name must be at most 255 characters')
		: ''
}

/**
 * Add an error for each filled-in field that does not match its format.
 *
 * @param {object} errors The errors so far, added to in place.
 * @param {object} form The form.
 * @spec openspec/changes/archive/2026-06-14-reverse-2026-05-26-fe-clients-ui/tasks.md#task-31
 */
function addFormatErrors(errors, form) {
	for (const check of FORMAT_CHECKS) {
		const value = form[check.field]
		if (value && !check.pattern.test(value)) {
			errors[check.field] = check.message()
		}
	}
}

/**
 * @spec openspec/changes/archive/2026-05-31-2026-03-20-client-management/tasks.md#task-3.1
 */
/**
 * The signed-in user, or null.
 *
 * @return {{uid: string, displayName: string}|null} The user.
 * @spec exclude reads the session user, no behaviour of its own.
 */
function currentUser() {
	return window.OC?.getCurrentUser?.() || null
}

/**
 * The signed-in user as the account owner picker's only option, or none.
 *
 * @return {Array<{id: string, displayName: string}>} The options.
 * @spec exclude reads the session user, no behaviour of its own.
 */
function currentUserOptions() {
	const user = currentUser()
	return user ? [{ id: user.uid, displayName: user.displayName || user.uid }] : []
}

/**
 * The time zones this browser knows, or none when it cannot list them.
 *
 * @return {string[]} The zone names.
 * @spec exclude reads the browser's Intl support, no behaviour of its own.
 */
function supportedTimezones() {
	return typeof Intl.supportedValuesOf === 'function'
		? Intl.supportedValuesOf('timeZone')
		: []
}

const TYPE_MAPPING = {
	person: 'schema:Person',
	organization: 'schema:Organization',
}

export default {
	name: 'ClientForm',
	components: {
		AlertOutline,
		ClientCustomFieldInputs,
		LabelSelect,
		NcButton,
		NcCheckboxRadioSwitch,
		NcTextArea,
		NcTextField,
		NcSelect,
	},

	mixins: [touchedErrorsMixin],

	props: {
		client: {
			type: Object,
			default: () => ({}),
		},

		/**
		 * Render the built-in Save / Cancel buttons. Set to `false` when the
		 * host supplies its own action buttons (e.g. a parent NcDialog driving
		 * the form via a ref + the `update:valid` event).
		 *
		 * Defaults ON deliberately: a host that supplies its own action bar
		 * opts OUT. Inverting the name would make every ordinary use pass a
		 * negative prop just to get the normal form.
		 */
		/** A name to start a new client with, e.g. what was typed in a picker. */
		initialName: {
			type: String,
			default: '',
		},

		/**
		 * Values to start a new client with, e.g. the fields Paste or scan
		 * proposed. Only the form's own fields are taken.
		 */
		initialValues: {
			type: Object,
			default: null,
		},

		showActions: {
			type: Boolean,
			// eslint-disable-next-line vue/no-boolean-default
			default: true,
		},

		/** Lay the form out as board PqNewCustomer draws it, and warn about a likely duplicate. */
		boardLayout: {
			type: Boolean,
			default: false,
		},
	},

	emits: ['cancel', 'save', 'update:valid'],

	data() {
		return {
			/** A client that already has this e-mail address or name, or null. */
			duplicate: null,
			duplicateTimer: null,
			form: {
				...emptyClientForm(),
				name: this.initialName || '',
				accountOwner: currentUser()?.uid || null,
				...prefilledClientFields(this.initialValues),
			},

			typeOptions: enumOptions(CLIENT_TYPE_LABELS, (text) =>
				translate('pipelinq', text),
			),

			industryOptions: INDUSTRY_SECTORS,
			languages: [],
			userOptions: currentUserOptions(),

			searchingUsers: false,
			timezoneOptions: supportedTimezones(),

			/** The fields an administrator added to the client schema, read at runtime. */
			customFields: [],
			/** Their values in this form, by key. */
			customValues: {},

			/** The party kinds a client is offered, from the administrator's vocabulary. */
			partyKindOptions: [],
			/** The chosen kind of party (the kind's id), or null. */
			partyKind: null,
		}
	},

	computed: {
		/**
		 * The kinds offered for the client's type: a person is offered the
		 * kinds a natural person can be, an organisation the others.
		 *
		 * @return {Array<{id: string, label: string}>} The options.
		 * @spec openspec/specs/client-management/spec.md#requirement-a-client-records-what-kind-of-party-it-is
		 */
		partyKindChoices() {
			return partyKindsForType(
				this.partyKindOptions,
				this.form.type,
				this.partyKind,
			)
		},

		/** @return {string} What the duplicate check looks at. */
		duplicateKey() {
			return `${(this.form.email || '').trim().toLowerCase()}|${(this.form.name || '').trim().toLowerCase()}`
		},

		/**
		 * Derived from the form, like LeadForm, so an empty required field shows
		 * its error from the start rather than only after it is edited.
		 *
		 * @spec openspec/changes/archive/2026-06-14-reverse-2026-05-26-fe-clients-ui/tasks.md#task-31
		 */
		errors() {
			const errors = {}
			const name = nameError(this.form.name)
			if (name) {
				errors.name = name
			}
			if (!this.form.type) {
				errors.type = t('pipelinq', 'Type is required')
			}
			addFormatErrors(errors, this.form)
			return errors
		},

		/**
		 * @spec openspec/changes/archive/2026-06-14-reverse-2026-05-26-fe-clients-ui/tasks.md#task-27
		 */
		isValid() {
			return Object.keys(this.errors).length === 0
		},

		/**
		 * The instance's languages, labelled in the user's own language.
		 *
		 * @return {Array<{id: string, label: string}>} The options.
		 * @spec openspec/specs/client-management/spec.md
		 */
		languageOptions() {
			let names = null
			try {
				names = new Intl.DisplayNames([getLanguage()], { type: 'language' })
			} catch {
				names = null
			}
			return this.languages.map((tag) => {
				let label = tag
				try {
					label = names?.of(tag.replace('_', '-')) || tag
				} catch {
					// A tag Intl does not know keeps its code as the label.
				}
				return { id: tag, label }
			})
		},
	},

	watch: {
		/**
		 * Look for a client with the same e-mail address or name once one is typed.
		 *
		 * @spec openspec/changes/archive/2026-05-31-2026-03-20-client-management/tasks.md#task-3.1
		 */
		duplicateKey() {
			clearTimeout(this.duplicateTimer)
			if (!this.boardLayout || this.client?.id) {
				return
			}
			this.duplicateTimer = setTimeout(() => this.checkDuplicate(), 400)
		},

		// Surface validity so a host (e.g. a parent NcDialog) can enable or
		// disable its own submit button.
		isValid: {
			immediate: true,
			handler(val) {
				this.$emit('update:valid', val)
			},
		},

		/** @spec openspec/changes/archive/2026-06-14-reverse-2026-05-26-fe-clients-ui/tasks.md#task-26 */
		client: populateFormWatcher(),
	},

	/**
	 * Load the languages and the fields an administrator added to the client schema.
	 *
	 * @spec openspec/specs/client-management/spec.md#requirement-a-field-an-administrator-adds-to-the-client-schema-shows-on-the-client-pages
	 */
	mounted() {
		this.loadLanguages()
		this.loadCustomFields()
		this.loadPartyKinds()
	},

	methods: {
		/**
		 * Ask for a client that already has this e-mail address or this name.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-05-31-2026-03-20-client-management/tasks.md#task-3.1
		 */
		async checkDuplicate() {
			const key = this.duplicateKey
			const found = await findClientDuplicate({
				email: this.form.email,
				name: this.form.name,
			})
			if (key !== this.duplicateKey) {
				return
			}
			this.duplicate = found
				? {
						...found,
						field:
							found.field === 'email'
								? translate('pipelinq', 'email address')
								: translate('pipelinq', 'name'),

						href: this.$router
							? this.$router.resolve({
									name: 'ClientDetail',
									params: { id: found.id },
								}).href
							: '',
					}
				: null
		},

		/**
		 * @param {object} data The contact to load into the form.
		 * @spec openspec/changes/archive/2026-06-14-reverse-2026-05-26-fe-clients-ui/tasks.md#task-29
		 */
		populateForm(data) {
			this.form = clientFormFrom(data)
			this.customValues = customFieldValuesOf(this.customFields, data)
			this.partyKind = data?.partyKind || null
		},

		/**
		 * Read the party kinds a client is offered.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/client-management/spec.md#requirement-a-client-records-what-kind-of-party-it-is
		 */
		async loadPartyKinds() {
			this.partyKindOptions = await clientPartyKinds()
			if (this.client?.id && this.partyKind === null) {
				this.partyKind = this.client.partyKind || null
			}
		},

		/**
		 * Read the client schema as OpenRegister serves it now and offer the
		 * fields an administrator added to it, so a new field needs no release.
		 * Without the schema the form keeps its own fields only.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/client-management/spec.md#requirement-a-field-an-administrator-adds-to-the-client-schema-shows-on-the-client-pages
		 */
		async loadCustomFields() {
			try {
				// Loaded here, not at the top: the store pulls in the whole
				// nextcloud-vue surface, which the form itself does not need.
				const { useObjectStore } =
					await import('../../store/modules/object.js')
				const schema = await useObjectStore().fetchSchema('client')
				this.customFields = customClientFields(schema)
			} catch {
				this.customFields = []
			}
			this.customValues = customFieldValuesOf(
				this.customFields,
				this.client?.id ? this.client : null,
			)
		},

		/**
		 * Load the languages the instance can write in, and preselect one
		 * for a new client (D2).
		 *
		 * @spec openspec/specs/client-management/spec.md
		 */
		async loadLanguages() {
			try {
				const { data } = await axios.get(
					generateUrl('/apps/pipelinq/api/correspondence-languages'),
				)
				this.languages = Array.isArray(data?.languages) ? data.languages : []
				if (!this.form.correspondenceLanguage && !this.client?.id) {
					this.form.correspondenceLanguage = defaultLanguage(
						this.languages,
						data?.instanceDefault || '',
						getLanguage(),
					)
				}
			} catch {
				this.languages = []
			}
		},

		/**
		 * Search Nextcloud users for the account owner picker (D4).
		 *
		 * @param {string} query What the user typed.
		 * @spec openspec/specs/client-management/spec.md
		 */
		async searchUsers(query) {
			if (!query || query.length < 2) {
				return
			}
			this.searchingUsers = true
			try {
				const { data } = await axios.get(
					generateOcsUrl('core/autocomplete/get'),
					{
						params: {
							search: query,
							itemType: 'pipelinq',
							itemId: 'client',
							'shareTypes[]': 0,
							limit: 20,
						},
					},
				)
				this.userOptions = (data?.ocs?.data || []).map((user) => ({
					id: user.id,
					displayName: user.label || user.id,
				}))
			} catch {
				// Keep the options there were; the picker stays usable.
			} finally {
				this.searchingUsers = false
			}
		},

		/**
		 * @spec openspec/changes/archive/2026-06-14-reverse-2026-05-26-fe-clients-ui/tasks.md#task-28
		 * @spec openspec/changes/archive/2026-05-31-2026-03-20-client-management/tasks.md#task-3.1
		 */
		onSave() {
			this.markSaveAttempted()
			if (!this.isValid) {
				return
			}
			const data = {
				...this.form,
				...customFieldValuesToSave(
					this.customFields,
					this.customValues,
					!!this.client?.id,
				),
			}
			if (this.partyKind) {
				data.partyKind = this.partyKind
			} else if (this.client?.partyKind) {
				data.partyKind = null
			}
			if (this.client?.id) {
				data.id = this.client.id
			}
			data['@type'] = TYPE_MAPPING[data.type] ?? 'schema:Person'
			this.$emit('save', data)
		},
	},
}
</script>

<style scoped src="../fieldGroupLayout.css"></style>

<style scoped lang="scss">
@use '../../assets/scss/shared-rules.scss' as *;

.client-form {
	max-width: 800px;
}

.client-form__other {
	display: grid;
	grid-template-columns: 1fr 1fr;
	gap: 16px;
	margin-bottom: 16px;
}

.client-form--board {
	display: grid;
	grid-template-columns: 1fr 1fr;
	gap: 16px;
	max-width: none;
}

.client-form__wide,
.client-form__type {
	grid-column: 1 / -1;
}

/* The label above the field, as board PqNewCustomer draws it. */
.client-form__field {
	display: flex;
	flex-direction: column;
	gap: 6px;
	min-width: 0;
}

.client-form__label {
	font-size: 14px;
	font-weight: 600;
}

.client-form__note {
	font-size: 13px;
	color: var(--color-text-maxcontrast);
}

.client-form__type {
	display: flex;
	flex-wrap: wrap;
	gap: 0 16px;
	margin: 0;
	padding: 0;
	border: 0;
}

.client-form__type legend {
	width: 100%;
	margin-bottom: 4px;
	padding: 0;
	font-size: 14px;
	font-weight: 600;
}

/* The board's bordered warning notice: a 20px icon before the title, the
   two links under it. */
.client-form__duplicate {
	display: flex;
	align-items: flex-start;
	gap: 10px;
	padding: 12px 14px;
	border: 1px solid var(--cn-board-notice-border, #f0d9a8);
	border-radius: 8px;
	background: var(--cn-board-notice-bg, #fff4de);
	color: var(--cn-board-notice-ink, var(--color-warning-text, #7a4f00));
	font-size: 14px;
}

.client-form__duplicate-icon {
	flex: none;
}

.client-form__duplicate-body {
	display: flex;
	flex-direction: column;
	gap: 4px;
}

.client-form--board :deep(#client-board-notes) {
	min-height: 89.5px;
}

.client-form__duplicate-actions {
	display: flex;
	gap: 16px;
}

.client-form__duplicate-actions a {
	color: inherit;
	font-weight: 600;
	text-decoration: underline;
}

.client-form__more summary {
	cursor: pointer;
	font-size: 14px;
	line-height: normal;
	color: var(--color-text-maxcontrast);
}

.client-form__more-fields {
	display: grid;
	grid-template-columns: 1fr 1fr;
	gap: 16px;
	margin-top: 12px;
}

.form-group textarea {
	@include textarea-field;
}

.field-error {
	color: var(--color-error);
	font-size: 12px;
	margin-top: 4px;
}

.client-form__actions {
	display: flex;
	gap: 12px;
	margin-top: 20px;
}
</style>
