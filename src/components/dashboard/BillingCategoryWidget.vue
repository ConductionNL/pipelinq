<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- SPDX-FileCopyrightText: 2026 Conduction B.V. -->
<!--
  Dashboard donut widget — hours per billing category. REQ-BCT-004.

  Loads:
   - all billing categories (for color + name lookup) via the billingCategory
     Pinia store
   - the billing lines (`billingTimeEntry`, REQ-TEC-030) and groups
     `hours` per `billingCategory` slug/uuid client-side

  Renders a CnChartWidget donut. Clicking a segment navigates to the
  time-entry list filtered by the chosen category.

  The "Hours by billing category" title and "Uncategorized" bucket
  use t() — never hardcoded.
-->
<template>
	<NcEmptyContent
		v-if="!loading && !hasData"
		:name="t('pipelinq', 'No hours recorded')"
		:description="
			t(
				'pipelinq',
				'When approved time entries are present, hours will be shown per billing category here.',
			)
		" />

	<CnChartWidget
		v-else
		type="donut"
		:title="t('pipelinq', 'Hours by billing category')"
		:labels="labels"
		:series="series"
		:colors="colors"
		@segmentClick="onSegmentClick" />
</template>

<script>
import { CnChartWidget } from '@conduction/nextcloud-vue'
import { generateUrl } from '@nextcloud/router'
import { NcEmptyContent } from '@nextcloud/vue'
import { jsonRequestHeaders } from '../../services/requestHeaders.js'
import { useBillingCategoryStore } from '../../store/modules/billingCategory.js'
import { initializeStores } from '../../store/store.js'

const UNCATEGORIZED_KEY = '__uncategorized__'

/**
 * Where the billing lines live when the object type registry does not name
 * them. The slug moved from `timeEntry` to `billingTimeEntry` (REQ-TEC-030),
 * and OpenRegister resolves a register and schema slug in the object path.
 */
const BILLING_LINES = { register: 'pipelinq', schema: 'billingTimeEntry' }

/**
 * The billing line type: the registry's own entry when it has one, else the
 * register and schema slugs. A stale `timeEntry` entry is not read: that slug
 * is humaniq's or planninq's booking, not a billing line.
 *
 * @param {object} registry The object type registry.
 * @return {{register: string, schema: string}} The billing line type.
 * @spec openspec/specs/time-entry-core/spec.md#requirement-the-billing-time-entry-is-named-for-what-it-is-req-tec-030
 */
function billingLineType(registry) {
	return registry?.billingTimeEntry || BILLING_LINES
}

/**
 * @param {{register: string, schema: string}} type The time entry type.
 * @return {string} The URL of up to 500 of its objects.
 */
function timeEntriesUrl(type) {
	return generateUrl(
		'/apps/openregister/api/objects/'
			+ type.register
			+ '/'
			+ type.schema
			+ '?_limit=500',
	)
}

/**
 * The hours per billing category, in the order each category first
 * appears; an entry without one counts as uncategorised.
 *
 * @param {Array<object>} timeEntries The time entries.
 * @return {Map<string, number>} The hours per category key.
 */
function hoursByCategory(timeEntries) {
	const totals = new Map()
	for (const te of timeEntries) {
		const key = te.billingCategory || UNCATEGORIZED_KEY
		const hours = Number(te.hours) || 0
		totals.set(key, (totals.get(key) || 0) + hours)
	}
	return totals
}

export default {
	name: 'BillingCategoryWidget',
	components: { CnChartWidget, NcEmptyContent },
	setup() {
		const billingCategoryStore = useBillingCategoryStore()
		return { billingCategoryStore }
	},

	data() {
		return {
			loading: true,
			timeEntries: [],
		}
	},

	computed: {
		/**
		 * Map slug/uuid -> category record for fast lookup.
		 *
		 * @return {object} Category index.
		 */
		categoryIndex() {
			const idx = {}
			for (const c of this.billingCategoryStore.categories || []) {
				if (c.id) idx[c.id] = c
				if (c['@self']?.uuid) idx[c['@self'].uuid] = c
				if (c['@self']?.slug) idx[c['@self'].slug] = c
			}
			return idx
		},

		/**
		 * Total hours per category key (slug/uuid). Unresolved keys roll
		 * into the "Uncategorized" bucket.
		 *
		 * @return {Array<object>} [{key, label, hours, color}, …]
		 */
		buckets() {
			const result = []
			for (const [key, hours] of hoursByCategory(this.timeEntries).entries()) {
				const cat =
					key !== UNCATEGORIZED_KEY ? this.categoryIndex[key] : null
				result.push({
					key,
					label: cat ? cat.name : t('pipelinq', 'Uncategorized'),
					hours: Math.round(hours * 100) / 100,
					color: cat?.color || '#6c757d',
				})
			}
			return result
		},

		labels() {
			return this.buckets.map((b) => b.label)
		},

		series() {
			return this.buckets.map((b) => b.hours)
		},

		colors() {
			return this.buckets.map((b) => b.color)
		},

		hasData() {
			return this.buckets.some((b) => b.hours > 0)
		},
	},

	async mounted() {
		await this.load()
	},

	methods: {
		/**
		 * Load categories + billing lines. REQ-BCT-004.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/time-entry-core/spec.md#requirement-the-billing-time-entry-is-named-for-what-it-is-req-tec-030
		 */
		async load() {
			this.loading = true
			try {
				// Categories and lines do not depend on each other: read them side
				// by side, so the widget waits for one request wave, not two.
				await Promise.all([
					this.billingCategoryStore.fetchCategories(),
					initializeStores().then(({ objectStore }) =>
						this.loadTimeEntries(
							billingLineType(objectStore.objectTypeRegistry),
						),
					),
				])
			} catch (err) {
				console.error('BillingCategoryWidget load error:', err)
			} finally {
				this.loading = false
			}
		},

		/**
		 * Read up to 500 billing lines; a refused request keeps the
		 * entries there were.
		 *
		 * @param {{register: string, schema: string}} type The billing line type.
		 * @return {Promise<void>}
		 * @spec openspec/specs/time-entry-core/spec.md#requirement-the-billing-time-entry-is-named-for-what-it-is-req-tec-030
		 */
		async loadTimeEntries(type) {
			const response = await fetch(timeEntriesUrl(type), {
				headers: jsonRequestHeaders(),
			})
			if (response.ok) {
				const data = await response.json()
				this.timeEntries = data.results || data || []
			}
		},

		/**
		 * Navigate to the time entry list filtered by the clicked segment.
		 *
		 * REQ-BCT-004 scenario: "Widget segment click filters time entry list".
		 *
		 * @param {number} index The segment index.
		 */
		onSegmentClick(index) {
			const bucket = this.buckets[index]
			if (!bucket) return
			if (bucket.key === UNCATEGORIZED_KEY) {
				this.$router
					.push({
						path: '/time-entries',
						query: { billingCategory: 'null' },
					})
					.catch(() => {})
				return
			}
			this.$router
				.push({
					path: '/time-entries',
					query: { billingCategory: bucket.key },
				})
				.catch(() => {})
		},
	},
}
</script>
