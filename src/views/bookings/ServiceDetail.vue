<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- SPDX-FileCopyrightText: 2026 Conduction B.V. -->
<!--
  Service detail + edit page — appointment-booking member 11.

  View mode uses CnDetailPage: Service information and Policies side by side,
  the composition full width below them. The composition card edits its own
  steps in place (Edit steps), and a step can name a product with a quantity
  and a unit. Edit opens the schema-driven CnFormDialog, with
  ServiceStepsEditor in its multiStep slot; creating a service (id "new")
  still uses the full-page ServiceForm.

  On save we delegate to the central ObjectService; the server expires the
  cached availability of the resources the service runs on
  (AvailabilityCacheInvalidationListener, REQ-APT-015).

  @spec openspec/changes/archive/2026-06-14-appointment-booking-11-admin-ui/tasks.md
  @spec openspec/specs/appointment-booking/spec.md
-->
<template>
	<div v-if="isNew">
		<div class="service-detail__header">
			<NcButton :to="{ name: 'Services' }">
				{{ t('pipelinq', 'Back to list') }}
			</NcButton>
			<h2>
				{{ t('pipelinq', 'New service') }}
			</h2>
		</div>
		<ServiceForm
			:service="serviceData"
			@save="onFormSave"
			@cancel="onFormCancel" />
	</div>

	<CnDetailPage
		v-else
		:title="serviceData.name || t('pipelinq', 'Service')"
		:subtitle="t('pipelinq', 'Service')"
		:backRoute="{ name: 'Services' }"
		:backLabel="t('pipelinq', 'Back to list')"
		:loading="loading"
		:sidebar="{ enabled: !isNew && !loading }"
		objectType="appointmentService"
		:objectId="serviceId"
		:sidebarProps="sidebarProps"
		:breadcrumb="boardHeader.breadcrumb"
		:statusPill="boardHeader.statusPill"
		:headerMeta="boardHeader.headerMeta"
		:headerMetaWhen="boardHeader.headerMetaWhen"
		:sideColumn="sideColumn"
		:headerActions="headerActions"
		:actionsMenu="{ label: t('pipelinq', 'More') }"
		:follow="false">
		<template #actions>
			<NcButton @click="openEditDialog">
				<template #icon>
					<Pencil :size="20" />
				</template>
				{{ t('pipelinq', 'Edit') }}
			</NcButton>
		</template>

		<CnTabs :ariaLabel="t('pipelinq', 'Service')">
			<template #nav-end>
				<CnActionsMenu
					:showRefresh="true"
					:refreshing="loading"
					variant="secondary"
					:title="serviceData.name || t('pipelinq', 'Service')"
					surface="page:service-detail"
					testidBase="service-detail"
					@refresh="refresh" />
			</template>
			<CnTab :title="t('pipelinq', 'Overview')">
				<div class="service-detail__stack">
					<CnDetailCard :title="t('pipelinq', 'Service details')">
						<div class="info-grid">
							<div class="info-field">
								<label>{{ t('pipelinq', 'Name') }}</label>
								<span>{{ serviceData.name || '-' }}</span>
							</div>
							<div class="info-field">
								<label>{{ t('pipelinq', 'Status') }}</label>
								<CnStatusBadge
									:label="statusLabel(serviceData.status)"
									:colorMap="{ active: 'success' }"
									:colorKey="serviceData.status" />
							</div>
							<div class="info-field">
								<label>{{ t('pipelinq', 'Duration') }}</label>
								<span>{{
									formatDuration(serviceData.durationMinutes)
								}}</span>
							</div>
							<div class="info-field">
								<label>{{ t('pipelinq', 'Price') }}</label>
								<span>{{
									formatCurrency(
										serviceData.price,
										serviceData.currency,
									)
								}}</span>
							</div>
							<div class="info-field">
								<label>{{
									t('pipelinq', 'Buffer before / after')
								}}</label>
								<span>{{
									t('pipelinq', '{before} min / {after} min', {
										before: serviceData.bufferBeforeMinutes || 0,
										after: serviceData.bufferAfterMinutes || 0,
									})
								}}</span>
							</div>
							<div class="info-field">
								<label>{{ t('pipelinq', 'Online to book') }}</label>
								<span>{{
									serviceData.bookableOnline
										? t('pipelinq', 'Yes')
										: t('pipelinq', 'No')
								}}</span>
							</div>
						</div>
						<div
							v-if="serviceData.description"
							class="info-field info-field--full">
							<label>{{ t('pipelinq', 'Description') }}</label>
							<p>{{ serviceData.description }}</p>
						</div>
					</CnDetailCard>
					<CnDetailCard :title="t('pipelinq', 'Rules')">
						<div class="info-grid">
							<div class="info-field">
								<label>{{
									t('pipelinq', 'Deposit required')
								}}</label>
								<span>{{
									serviceData.requiresDeposit
										? t('pipelinq', 'Yes')
										: t('pipelinq', 'No')
								}}</span>
							</div>
							<div class="info-field">
								<label>{{
									t('pipelinq', 'Amount of deposit')
								}}</label>
								<span>{{
									serviceData.depositAmount
										? formatCurrency(
												serviceData.depositAmount,
												serviceData.currency,
											)
										: t('pipelinq', 'not set')
								}}</span>
							</div>
							<div class="info-field">
								<label>{{ t('pipelinq', 'No-show fee') }}</label>
								<span>{{
									formatCurrency(
										serviceData.noShowFee,
										serviceData.currency,
									)
								}}</span>
							</div>
							<div class="info-field">
								<label>{{
									t('pipelinq', 'Cancellation policy')
								}}</label>
								<span>{{ cancellationPolicyLabel }}</span>
							</div>
							<div class="info-field">
								<label>{{
									t('pipelinq', 'Cancellation term')
								}}</label>
								<span
									>{{ serviceData.cancellationHoursBefore || 0 }}
									{{ t('pipelinq', 'hours') }}</span
								>
							</div>
							<div class="info-field">
								<label>{{ t('pipelinq', 'Skills required') }}</label>
								<span>{{ requiredSkillsLabel }}</span>
							</div>
						</div>
					</CnDetailCard>
				</div>

				<CnDetailCard
					:title="t('pipelinq', 'Built in steps')"
					data-testid="service-composition">
					<template #actions>
						<template v-if="editingSteps">
							<NcButton
								:disabled="savingSteps"
								@click="cancelEditSteps">
								{{ t('pipelinq', 'Cancel') }}
							</NcButton>
							<NcButton
								variant="primary"
								:disabled="savingSteps"
								@click="saveSteps">
								{{ t('pipelinq', 'Save steps') }}
							</NcButton>
						</template>
						<NcButton
							v-else
							class="cn-button--tonal"
							@click="startEditSteps">
							<template #icon>
								<PencilOutline :size="16" />
							</template>
							{{ t('pipelinq', 'Edit steps') }}
						</NcButton>
					</template>
					<ServiceStepsEditor
						v-if="editingSteps"
						v-model="draftSteps"
						:durationMinutes="serviceData.durationMinutes"
						@catalogue="rememberProductNames" />
					<div v-else-if="!steps.length" class="section-empty">
						<p>{{ t('pipelinq', 'This service has one step.') }}</p>
					</div>
					<div v-else class="viewTableContainer">
						<table class="viewTable">
							<thead>
								<tr>
									<th scope="col">{{ t('pipelinq', '#') }}</th>
									<th scope="col">
										{{ t('pipelinq', 'Product') }}
									</th>
									<th scope="col">
										{{ t('pipelinq', 'Quantity') }}
									</th>
									<th scope="col">
										{{ t('pipelinq', 'Duration') }}
									</th>
									<th scope="col">
										{{ t('pipelinq', 'Resource type') }}
									</th>
									<th scope="col">{{ t('pipelinq', 'Skill') }}</th>
									<th scope="col">
										{{ t('pipelinq', 'Allow gap') }}
									</th>
								</tr>
							</thead>
							<tbody>
								<tr v-for="(step, idx) in steps" :key="idx">
									<td>{{ idx + 1 }}</td>
									<td>{{ productName(step.productId) }}</td>
									<td>{{ stepAmount(step) || '-' }}</td>
									<td>{{ step.durationMinutes }} min</td>
									<td>
										{{
											resourceTypeLabel(step.resourceType)
											|| '-'
										}}
									</td>
									<td>{{ step.skillRequired || '-' }}</td>
									<td>
										{{
											step.allowGap
												? t('pipelinq', 'Yes')
												: t('pipelinq', 'No')
										}}
									</td>
								</tr>
							</tbody>
						</table>
					</div>
				</CnDetailCard>
			</CnTab>
			<CnTab :title="t('pipelinq', 'History')" lazy>
				<CnAuditTrailCard
					register="pipelinq"
					schema="appointmentService"
					:objectId="serviceId" />
			</CnTab>
		</CnTabs>

		<DeleteServiceDialog
			v-if="showDelete"
			:name="serviceData.name"
			@confirm="confirmDelete"
			@cancel="showDelete = false" />

		<CnFormDialog
			v-if="showEditDialog && serviceSchema"
			ref="editDialog"
			:schema="serviceSchema"
			:item="serviceData"
			:dialogTitle="t('pipelinq', 'Edit service')"
			:excludeFields="['requiredResourceTypes']"
			:fieldOverrides="editFieldOverrides"
			size="large"
			:columns="2"
			@confirm="onEditConfirm"
			@close="showEditDialog = false">
			<!-- The schema form cannot edit an array of step objects. The
			     duration is read off the dialog's live form data, with the
			     saved value until the ref is set. -->
			<template #field-multiStep="{ value, updateField }">
				<ServiceStepsEditor
					:modelValue="value || []"
					:durationMinutes="
						$refs.editDialog?.formData?.durationMinutes
						?? serviceData.durationMinutes
					"
					@update:modelValue="
						(steps) => updateField('multiStep', steps)
					" />
			</template>
		</CnFormDialog>
	</CnDetailPage>
</template>

<script>
import {
	CnActionsMenu,
	CnAuditTrailCard,
	CnDetailCard,
	CnDetailPage,
	CnFormDialog,
	CnStatusBadge,
	CnTab,
	CnTabs,
	useObjectSubscription,
} from '@conduction/nextcloud-vue'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { translate } from '@nextcloud/l10n'
import { NcButton } from '@nextcloud/vue'
import { computed } from 'vue'
import Pencil from 'vue-material-design-icons/Pencil.vue'
import PencilOutline from 'vue-material-design-icons/PencilOutline.vue'
import ServiceStepsEditor from '../../components/bookings/ServiceStepsEditor.vue'
import DeleteServiceDialog from '../../dialogs/DeleteServiceDialog.vue'
import ServiceForm from './ServiceForm.vue'
import { bookingCurrency } from '../../components/bookings/bookingFormat.js'
import { stepAmount } from '../../services/serviceSteps.js'
import { useObjectStore } from '../../store/modules/object.js'
import {
	CANCELLATION_POLICY_LABELS,
	enumLabel,
	RESOURCE_TYPE_LABELS,
} from '../../utils/enumLabels.js'

/** The page header the PqService board draws. */
const SERVICE_BOARD_HEADER = Object.freeze({
	breadcrumb: { label: 'Services', route: 'Services', separator: '/' },
	statusPill: {
		field: 'status',
		colorMap: { active: 'success', draft: 'default', archived: 'default' },
		labels: { draft: 'Draft', active: 'Active', archived: 'Archived' },
	},
	headerMeta: '{durationMinutes|plural:minute:minutes} · {price|currency}',
	// Board PqService: "20 minuten · € 81,40 · online te boeken". The unit rides on
	// the token (plural), so a service without a price keeps "20 minuten".
	headerMetaWhen: [
		{
			when: { field: 'bookableOnline', value: true },
			text: '{durationMinutes|plural:minute:minutes} · {price|currency} · online to book',
		},
	],
})

/**
 * The side cards the PqService board draws: how busy the service is, its
 * upcoming appointments and the resources that can do it. The figures and
 * the matching resources come from the server, so the page uses the booking
 * path's own matching rule rather than a copy of it.
 *
 * @spec openspec/changes/services-and-resources-at-a-glance/specs/appointment-booking/spec.md#requirement-a-service-page-shows-how-busy-the-service-is-req-srg-003
 */
const SERVICE_SIDE_COLUMN = Object.freeze([
	{
		id: 'service-bookings',
		type: 'stat',
		title: 'Bookings',
		content: {
			label: 'Bookings',
			caption: 'this week, {noShowsThisMonth} no-shows this month',
			endpointSource: {
				url: '/apps/pipelinq/api/appointment-services/@objectId/figures',
			},
			valueField: 'bookingsThisWeek',
			clickRoute: 'Bookings',
		},
	},
	{
		id: 'service-appointments',
		type: 'record-list',
		title: 'Appointments for this service',
		content: {
			register: 'pipelinq',
			schema: 'appointmentBooking',
			filter: { serviceId: '@objectId', 'startAt[gte]': '@now' },
			sort: { startAt: 'asc' },
			limit: 5,
			presentation: 'rows',
			title: '{startAt|weekday}, {startAt|time}',
			meta: '{status}',
			valueLabels: {
				status: {
					'pending-deposit': 'Awaiting deposit',
					confirmed: 'Confirmed',
					completed: 'Finished',
					'no-show': 'No-show',
					'cancelled-by-customer': 'Cancelled by the customer',
					'cancelled-by-business': 'Cancelled by us',
					rescheduled: 'Rescheduled',
				},
			},
			rowRoute: 'BookingDetail',
			emptyText: 'No upcoming appointments',
		},
	},
	{
		id: 'service-resources',
		type: 'record-list',
		title: 'Resources that can do this',
		content: {
			endpointSource: {
				url: '/apps/pipelinq/api/appointment-services/@objectId/eligible-resources',
				responsePath: 'resources',
			},
			presentation: 'rows',
			title: '{name}',
			meta: [
				'{type} · max {maxConcurrent} at a time',
				'{type} · {skills|values}',
				'{type}',
			],
			valueLabels: {
				type: { staff: 'Staff', room: 'Room', equipment: 'Equipment' },
			},
			rowRoute: 'ResourceDetail',
			emptyText: 'No resource matches',
		},
	},
])

const STATUS_LABELS = {
	draft: 'Draft',
	active: 'Active',
	archived: 'Archived',
}

export default {
	name: 'ServiceDetail',
	components: {
		NcButton,
		Pencil,
		PencilOutline,
		CnActionsMenu,
		CnAuditTrailCard,
		CnDetailPage,
		CnDetailCard,
		CnFormDialog,
		CnStatusBadge,
		CnTab,
		CnTabs,
		ServiceForm,
		ServiceStepsEditor,
		DeleteServiceDialog,
	},

	props: {
		id: { type: String, default: null },
	},

	/**
	 * Live updates for the viewed service (or-object-{uuid} via the
	 * nc-vue liveUpdatesPlugin, default-on since beta.212). Events are
	 * refetch hints — the plugin re-runs fetchObject('appointmentService', id)
	 * into the same store cache serviceData renders from. Re-scopes on
	 * id change, releases on unmount, skips the create archetype.
	 *
	 * @param {object} props Component props
	 * @return {object} Empty — the subscription is side-effect only
	 * @spec openspec/specs/realtime-updates-ui/spec.md
	 */
	setup(props) {
		const objectStore = useObjectStore()
		const liveObjectId = computed(() =>
			props.id && props.id !== 'new' ? props.id : null,
		)
		useObjectSubscription(objectStore, 'appointmentService', liveObjectId, {
			enabled: computed(() =>
				Boolean(
					liveObjectId.value && objectStore.objectTypeRegistry?.service,
				),
			),
		})
		return {}
	},

	data() {
		return {
			showEditDialog: false,
			showDelete: false,
			editingSteps: false,
			savingSteps: false,
			draftSteps: [],
			productNames: {},
		}
	},

	computed: {
		/**
		 * The board header of the service page (PqService): the status pill,
		 * the breadcrumb back to the list and the duration as the meta line.
		 *
		 * @return {object}
		 * @spec openspec/specs/appointment-booking/spec.md
		 */
		boardHeader() {
			return SERVICE_BOARD_HEADER
		},

		/**
		 * The side cards of the service page: its bookings and the resources
		 * that can carry it.
		 *
		 * @return {Array<object>}
		 * @spec openspec/specs/appointment-booking/spec.md
		 */
		sideColumn() {
			return SERVICE_SIDE_COLUMN
		},

		/**
		 * Delete sits in the More menu, as the board draws it.
		 *
		 * @return {Array<object>}
		 * @spec openspec/specs/appointment-booking/spec.md
		 */
		headerActions() {
			return [
				{
					id: 'delete-service',
					label: t('pipelinq', 'Delete'),
					icon: 'Delete',
					onSelect: () => {
						this.showDelete = true
					},
				},
			]
		},

		/**
		 * The service's cancellation policy as words; a service without one
		 * has the schema default, free cancellation.
		 *
		 * @return {string}
		 *
		 * @spec openspec/specs/appointment-booking/spec.md
		 */
		cancellationPolicyLabel() {
			return enumLabel(
				CANCELLATION_POLICY_LABELS,
				this.serviceData.cancellationPolicy || 'free',
				(text) => translate('pipelinq', text),
			)
		},

		objectStore() {
			return useObjectStore()
		},

		serviceId() {
			return this.id || null
		},

		isNew() {
			return !this.serviceId || this.serviceId === 'new'
		},

		loading() {
			return this.objectStore.loading?.service || false
		},

		serviceData() {
			if (this.isNew) return {}
			return (
				this.objectStore.getObject('appointmentService', this.serviceId)
				|| {}
			)
		},

		steps() {
			return Array.isArray(this.serviceData.multiStep)
				? this.serviceData.multiStep
				: []
		},

		requiredSkillsLabel() {
			const skills = this.serviceData.requiredSkills || []
			return skills.length ? skills.join(', ') : '-'
		},

		/**
		 * The service schema, once fetched, for the edit dialog.
		 *
		 * @return {object|null}
		 *
		 * @spec openspec/specs/appointment-booking/spec.md
		 */
		serviceSchema() {
			return this.objectStore.getSchema('appointmentService')
		},

		/**
		 * Labels, order and the rules ServiceForm enforced, for the edit
		 * dialog's schema-generated fields (the schema carries no titles).
		 *
		 * @return {object} fieldOverrides for CnFormDialog.
		 *
		 * @spec openspec/specs/appointment-booking/spec.md
		 */
		editFieldOverrides() {
			return {
				name: { label: t('pipelinq', 'Name'), order: 1 },
				status: {
					label: t('pipelinq', 'Status'),
					order: 2,
					enumLabels: {
						draft: t('pipelinq', 'Draft'),
						active: t('pipelinq', 'Active'),
						archived: t('pipelinq', 'Archived'),
					},
				},

				description: {
					label: t('pipelinq', 'Description'),
					order: 3,
					widget: 'textarea',
				},

				durationMinutes: {
					label: t('pipelinq', 'Duration (minutes)'),
					order: 4,
					validation: { minimum: 1, maximum: 1440 },
				},

				bufferBeforeMinutes: {
					label: t('pipelinq', 'Buffer before (min)'),
					order: 5,
				},

				bufferAfterMinutes: {
					label: t('pipelinq', 'Buffer after (min)'),
					order: 6,
				},

				price: { label: t('pipelinq', 'Price'), order: 7 },
				currency: {
					label: t('pipelinq', 'Currency'),
					order: 8,
					validation: { maxLength: 3 },
				},

				requiredSkills: {
					label: t('pipelinq', 'Required skills'),
					order: 9,
				},

				multiStep: {
					label: t('pipelinq', 'Multi-step composition'),
					order: 10,
					widget: 'json',
				},

				bookableOnline: {
					label: t('pipelinq', 'Online to book'),
					order: 11,
				},

				requiresDeposit: {
					label: t('pipelinq', 'Deposit required'),
					order: 12,
				},

				depositAmount: {
					label: t('pipelinq', 'Deposit amount'),
					order: 13,
					visibleWhen: { field: 'requiresDeposit', truthy: true },
				},

				noShowFee: { label: t('pipelinq', 'No-show fee'), order: 14 },
				cancellationPolicy: {
					label: t('pipelinq', 'Cancellation policy'),
					order: 15,
					enumLabels: Object.fromEntries(
						Object.entries(CANCELLATION_POLICY_LABELS).map(
							([value, label]) => [
								value,
								translate('pipelinq', label),
							],
						),
					),
				},

				cancellationHoursBefore: {
					label: t('pipelinq', 'Cancellation hours before'),
					order: 16,
				},
			}
		},

		sidebarProps() {
			const cfg = this.objectStore.objectTypeRegistry?.service || {}
			return {
				title: t('pipelinq', 'Service'),
				register: cfg.register || '',
				schema: cfg.schema || '',
				hiddenTabs: ['tasks'],
			}
		},
	},

	watch: {
		/**
		 * Resolve the product names of the steps whenever they change.
		 *
		 * @spec openspec/changes/booking-and-service-pages/specs/appointment-booking/spec.md
		 */
		steps: {
			immediate: true,
			/**
			 * Fetch the names of the products the changed steps name.
			 *
			 * @param {Array<object>} steps The service's steps.
			 * @spec openspec/changes/booking-and-service-pages/specs/appointment-booking/spec.md
			 */
			handler(steps) {
				this.loadProductNames(steps)
			},
		},
	},

	async mounted() {
		if (!this.isNew) {
			await this.objectStore.fetchObject('appointmentService', this.serviceId)
		}
	},

	methods: {
		stepAmount,

		/**
		 * Read the service again (the tab row's Actions menu, Refresh).
		 *
		 * @spec openspec/specs/appointment-booking/spec.md#requirement-a-service-reads-in-overview-and-history-tabs
		 * @return {Promise<void>}
		 */
		async refresh() {
			await this.objectStore.fetchObject('appointmentService', this.serviceId)
		},

		/**
		 * The label for a step's stored resource type (`staff` reads Staff).
		 *
		 * @param {string} value The stored resource type.
		 * @return {string} The label, '' without a value.
		 *
		 * @spec openspec/specs/appointment-booking/spec.md
		 */
		resourceTypeLabel(value) {
			return enumLabel(RESOURCE_TYPE_LABELS, value, (text) =>
				translate('pipelinq', text),
			)
		},

		/**
		 * The name of a step's product, '-' without one, the id when unknown.
		 *
		 * @param {string} id The product id.
		 * @return {string}
		 *
		 * @spec openspec/changes/booking-and-service-pages/specs/appointment-booking/spec.md
		 */
		productName(id) {
			if (!id) return '-'
			return this.productNames[id] || id
		},

		/**
		 * Fetch the names of the products the steps name, once per id.
		 *
		 * @param {Array<object>} steps The steps.
		 * @return {Promise<void>}
		 *
		 * @spec openspec/changes/booking-and-service-pages/specs/appointment-booking/spec.md
		 */
		async loadProductNames(steps) {
			const ids = [
				...new Set((steps || []).map((s) => s?.productId).filter(Boolean)),
			].filter((id) => !(id in this.productNames))
			for (const id of ids) {
				const product = await this.objectStore.fetchObject('product', id)
				const name = product?.name || product?.title
				// A failed read is not remembered: the id stays unknown, so the
				// next change of the steps asks again instead of showing the
				// uuid until a reload.
				if (name) {
					this.productNames = { ...this.productNames, [id]: name }
				}
			}
		},

		/**
		 * Remember the names of the products the step editor loaded, so a
		 * step saved with a product shows its name at once.
		 *
		 * @param {Array<object>} products The catalogue rows.
		 * @return {void}
		 *
		 * @spec openspec/specs/appointment-booking/spec.md#requirement-a-saved-composition-step-shows-its-product-name-req-raf-040
		 */
		rememberProductNames(products) {
			const names = { ...this.productNames }
			for (const product of products || []) {
				const name = product?.name || product?.title
				if (product?.id && name) {
					names[product.id] = name
				}
			}
			this.productNames = names
		},

		/**
		 * Edit the composition in its own card, on a copy of the steps.
		 *
		 * @spec openspec/changes/booking-and-service-pages/specs/appointment-booking/spec.md
		 */
		startEditSteps() {
			this.draftSteps = this.steps.map((step) => ({ ...step }))
			this.editingSteps = true
		},

		/**
		 * Leave the composition editor without saving.
		 *
		 * @spec openspec/changes/booking-and-service-pages/specs/appointment-booking/spec.md
		 */
		cancelEditSteps() {
			this.editingSteps = false
			this.draftSteps = []
		},

		/**
		 * Save the edited steps.
		 *
		 * @return {Promise<void>}
		 *
		 * @spec openspec/changes/booking-and-service-pages/specs/appointment-booking/spec.md
		 */
		async saveSteps() {
			this.savingSteps = true
			try {
				const saved = await this.objectStore.saveObject(
					'appointmentService',
					{
						...this.serviceData,
						multiStep: this.draftSteps,
						id: this.serviceId,
					},
				)
				if (!saved) {
					const error = this.objectStore.getError?.('appointmentService')
					showError(
						error?.message || t('pipelinq', 'Failed to save service.'),
					)
					return
				}
				showSuccess(t('pipelinq', 'Steps saved.'))
				this.editingSteps = false
				await this.objectStore.fetchObject(
					'appointmentService',
					this.serviceId,
				)
			} finally {
				this.savingSteps = false
			}
		},

		/**
		 * Fetch the service schema and open the edit dialog on it.
		 *
		 * @return {Promise<void>}
		 *
		 * @spec openspec/specs/appointment-booking/spec.md
		 */
		async openEditDialog() {
			await this.objectStore.fetchSchema('appointmentService')
			if (!this.serviceSchema) {
				showError(t('pipelinq', 'Could not load the service form.'))
				return
			}
			this.showEditDialog = true
		},

		/**
		 * Save the edit dialog's data and report the outcome back to it.
		 *
		 * @param {object} formData The dialog's form data.
		 *
		 * @spec openspec/specs/appointment-booking/spec.md
		 */
		async onEditConfirm(formData) {
			const dialog = this.$refs.editDialog
			const saved = await this.objectStore.saveObject('appointmentService', {
				...formData,
				id: this.serviceId,
			})
			if (!saved) {
				const error = this.objectStore.getError?.('appointmentService')
				dialog?.setResult({
					error:
						error?.message || t('pipelinq', 'Failed to save service.'),
				})
				return
			}
			dialog?.setResult({ success: true })
			await this.objectStore.fetchObject('appointmentService', this.serviceId)
		},

		async onFormSave(formData) {
			const saved = await this.objectStore.saveObject(
				'appointmentService',
				formData,
			)
			if (!saved) {
				const error = this.objectStore.getError?.('appointmentService')
				showError(error?.message || t('pipelinq', 'Failed to save service.'))
				return
			}
			showSuccess(t('pipelinq', 'Service saved.'))
			this.$router.push({
				name: 'ServiceDetail',
				params: { id: saved.id },
			})
		},

		onFormCancel() {
			this.$router.push({ name: 'Services' })
		},

		async confirmDelete() {
			this.showDelete = false
			const ok = await this.objectStore.deleteObject(
				'appointmentService',
				this.serviceId,
			)
			if (ok) {
				this.$router.push({ name: 'Services' })
			} else {
				const error = this.objectStore.getError?.('appointmentService')
				showError(
					error?.message || t('pipelinq', 'Failed to delete service.'),
				)
			}
		},

		formatDuration(minutes) {
			const n = Number(minutes) || 0
			if (n < 60) return t('pipelinq', '{n} min', { n })
			const h = Math.floor(n / 60)
			const m = n % 60
			return m === 0
				? t('pipelinq', '{n}h', { n: h })
				: t('pipelinq', '{h}h {m}min', { h, m })
		},

		/**
		 * An amount in the given currency, or the reporting currency.
		 *
		 * @param {number|string} value The amount.
		 * @param {string} [currency] The currency code.
		 * @return {string} The formatted amount.
		 * @spec openspec/specs/commercial-dashboard/spec.md
		 */
		formatCurrency(value, currency) {
			return bookingCurrency(value, currency)
		},

		statusLabel(status) {
			return t('pipelinq', STATUS_LABELS[status] || status || '-')
		},
	},
}
</script>

<style scoped>
.service-detail__header {
	display: flex;
	align-items: center;
	gap: 16px;
	margin-bottom: 20px;
	padding: 20px 20px 0;
}

/* The service details and its rules stacked, as the board draws them. */
.service-detail__stack {
	display: flex;
	flex-direction: column;
	gap: 16px;
}

.info-grid {
	display: grid;
	grid-template-columns: repeat(auto-fit, minmax(min(100%, 200px), 1fr));
	gap: 16px;
}

.info-field {
	margin-bottom: 8px;
}

.info-field {
	padding-bottom: 8px;
	border-bottom: 1px solid var(--color-border);
}

.info-field label {
	display: block;
	font-weight: normal;
	margin-bottom: 2px;
	color: var(--color-text-maxcontrast);
	font-size: 13px;
}

.info-field span {
	font-weight: 600;
}

.info-field--full {
	grid-column: 1 / -1;
	margin-top: 16px;
}

.viewTableContainer {
	background: var(--color-main-background);
	border-radius: 8px;
	overflow: hidden;
	box-shadow: none;
	border: 1px solid var(--color-border);
}

.viewTable {
	width: 100%;
	border-collapse: collapse;
}

.viewTable th,
.viewTable td {
	padding: 12px;
	text-align: start;
	border-bottom: 1px solid var(--color-border);
}

.viewTable th {
	background-color: var(--color-background-dark);
	font-weight: 500;
	color: var(--color-text-maxcontrast);
}

.section-empty {
	text-align: center;
	color: var(--color-text-maxcontrast);
	padding: 20px;
}
</style>
