// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

import {
	buildManifest,
	buildManifestRoutes,
	CnPageRenderer,
	createLeanWebHistory,
	defaultPageTypes,
	registerBuiltinDashboardWidgets,
	registerIcons,
	registerTranslations,
	useObjectStore as useLibraryObjectStore,
} from '@conduction/nextcloud-vue'
// The `import/no-unresolved` disables on these subpath imports are gone: the
// flat config does not register that rule, so each comment was itself an
// error. Their note still holds — every `@conduction/nextcloud-vue/...`
// subpath below is resolved by a webpack alias, not by a Node resolver.
import { registerBuiltinIntegrations } from '@conduction/nextcloud-vue/integrations/builtin/index.js'
import { registerLeafIntegrations } from '@conduction/nextcloud-vue/integrations/builtin/leaves.js'
// Import the integration-registry functions from their DEFINITION modules
// (0 re-export hops) rather than the barrel: pipelinq splits the library into
// a separate `shared-nc-vue.js` chunk and its 9 entry points have no shared
// runtimeChunk, so the barrel's 3-hop re-exports of these functions resolve to
// `undefined` across the chunk boundary (components, used directly, are fine).
import { installIntegrationRegistry } from '@conduction/nextcloud-vue/integrations/registry.js'
import { getCapabilities } from '@nextcloud/capabilities'
import { loadState } from '@nextcloud/initial-state'
import {
	loadTranslations,
	translatePlural as n,
	translate as t,
} from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import { setActivePinia } from 'pinia'
import { createApp, h, markRaw } from 'vue'
import { createRouter, createWebHistory } from 'vue-router'
import App from './App.vue'
import appIcons from './icons.js'
import bundledManifest from './manifest.json'
import menuLayout from './menu-layout.json'
import simpleMenuLayout from './menu-layout.simple.json'
import pinia from './pinia.js'
import registry from './registry.js'
import { createLinkRedirect } from './services/createDeepLink.js'
import { applyInstanceDelta } from './services/instanceDelta.js'
import { installPageRefreshOnCreate } from './services/pageRefreshOnCreate.js'
import { loadPersistedOverrides } from './services/persistedOverrides.js'
import { oldArticleTarget, portaliqEnabled } from './services/portaliqArticles.js'
import { contactWriteBackPlugin } from './store/plugins/contactWriteBack.js'
import { initializeStores, registerObjectTypes } from './store/store.js'
import { translateIndexPageLabels } from './utils/indexPageLabels.js'
import {
	applyHomePage,
	applyMenuModules,
	holdUnreachableTours,
	MODULES_SETTING,
	resolveMenuModules,
} from './utils/menuModules.js'
import { menuRuntime, seedMenuRuntime } from './utils/menuRuntime.js'
import { pageAppConfig, seedPageAppConfig } from './utils/pageAppConfig.js'
import {
	buildProfiledManifest,
	navTheming,
	resolveStructureProfile,
	STRUCTURE_FULL,
	STRUCTURE_SETTING,
} from './utils/structureProfile.js'
import { seedVatClassLabels } from './utils/vatClassLabels.js'
import { whenLibraryTranslated } from './utils/whenLibraryTranslated.js'

// Library CSS is not imported here: the build copies it to css/nextcloud-vue.css
// and each page that loads the -shared-nc-vue chunk links it, so the browser
// keeps it parsed between loads instead of the bundle inserting ~1.1 MB of text.
// gridstack is a REQUIRED peer of @conduction/nextcloud-vue that no consumer
// declares, and the stylesheet is the silent half of it. Pipelinq ships
// `type: "dashboard"` manifest pages, and gridstack v12 sizes every grid item
// with `width: var(--gs-column-width)` — a custom property that only this
// stylesheet defines. Without it every dashboard item renders 0 px wide with
// NO console error: heights still look correct (those come from JS) while the
// widths silently collapse. nc-vue's own `css/index.css` does not bundle it.
import 'gridstack/dist/gridstack.min.css'
import './assets/app.css'

// Register the app's schema icons + lib translations once at bootstrap.
// Without this every schema `icon` name fails the CnIcon registry lookup
// and falls back to a help-circle (page headers, empty states).
registerIcons(appIcons)

// Register the library's built-in dashboard widgets (`stat`, `object-table`).
// nc-vue declares `sideEffects: ["**/*.css"]`, which lets webpack drop the
// library's own bare side-effect imports that perform this registration — so
// without this explicit call the manifest's 26 `stat` and 3 `object-table`
// widgets render "Widget not available". (`chart` survives regardless because
// it is registered inline; that asymmetry is exactly how this was identified
// on larpingapp.) Idempotent.
registerBuiltinDashboardWidgets()

// Pluggable integration registry (ADR-019 / Phase 7). Install the registry +
// register the built-in core/leaf integrations (xwiki / calendar / files /
// notes / …) so manifest `type: 'integration'` widgets resolve from the
// registry. Imported from the definition modules above (not the barrel) so the
// bindings resolve across pipelinq's split-out `shared-nc-vue.js` chunk.
installIntegrationRegistry()
registerBuiltinIntegrations()
registerLeafIntegrations()

// With the app id, a library that reads its strings from pipelinq's own
// l10n/<lang>.js (or fetches only the reader's catalogue) can do so; the
// mount waits for a returned promise, because t() is not reactive.
let libraryTranslationsReady = null
try {
	libraryTranslationsReady = registerTranslations({ appId: 'pipelinq' })
} catch (e) {
	// Non-fatal — lib translations fall back to English source.
	console.warn(
		'[pipelinq] registerTranslations failed; falling back to English',
		e,
	)
}

// Fire-and-forget translation load. Some Nextcloud installs (including
// this repo's standard dev container) only allow the JS/CSS allowlist
// through Apache and rewrite everything else to index.php — there's no
// route for /custom_apps/<app>/l10n/<locale>.json so the request 404s.
// `loadTranslations` rejects on 404, so wrapping the Vue mount inside
// its callback meant boot silently failed when translations couldn't
// load. Strings just fall back to their English source on miss; boot
// MUST not depend on this resolving.
/**
 *
 */
function tryLoadTranslations() {
	try {
		const result = loadTranslations('pipelinq', () => {})
		if (result && typeof result.then === 'function') {
			result.then(
				() => {},
				() => {},
			)
		}
	} catch {
		// no-op
	}
}

// Shallow-clone CnPageRenderer because the lib's barrel exports are
// non-extensible (webpack ESM module records), and `markRaw` writes a
// `__v_skip` marker through `Object.defineProperty`, which throws against a
// frozen object. Cloning gives vue-router an extensible component-options
// object without altering the lib's internals; `markRaw` then keeps Vue 3 from
// making the component definition itself reactive inside the route record.
const RoutePageRenderer = markRaw({ ...CnPageRenderer })

// `require.context` is a WEBPACK build-time API, not CommonJS `require`: the
// bundler rewrites this call at compile time and no `require` exists at
// runtime. eslint's browser globals therefore report `no-undef` correctly —
// the code is right and the linter is right. Scoped to this one identifier so
// a genuinely undefined name elsewhere in the file still fails.
/* global require */
const fragmentCtx = require.context('./manifest.d/', false, /\.json$/)
const fragments = fragmentCtx
	.keys()
	.sort()
	.map((key) => fragmentCtx(key))

// The structure profile (openspec/changes/simple-structure-profile). The page
// controller provides `menu_structure` and `menu_modules` as initial state, so
// the choice is known before anything is built and the first render is right.
// `full` is the layout file as it always was. Anything else is the simple
// profile, with the modules an administrator switched on.
const structureProfile = resolveStructureProfile(
	loadState('pipelinq', STRUCTURE_SETTING, ''),
)
const enabledModules = resolveMenuModules(
	loadState('pipelinq', MODULES_SETTING, ''),
	simpleMenuLayout,
)
const profileFile =
	structureProfile === STRUCTURE_FULL
		? menuLayout
		: applyMenuModules(simpleMenuLayout, enabledModules)
const { manifest: profiledManifest, homePage } = applyHomePage(
	buildProfiledManifest(buildManifest, bundledManifest, fragments, profileFile, {
		theming: navTheming(getCapabilities()),
	}),
	profileFile.home,
)
// The getting-started tour sends the reader to menu entries the simple menu
// does not have, so it is held back there. The full structure keeps it.
// Dashboard and detail pages read `@config.<key>` tokens (the reporting
// currency, the pipeline target) from the `config` initial state, and where
// the installed case app keeps its cases from `case_target`; the VAT class
// labels follow the rates set on the admin page.
// An object-list widget's Add button text stays English source text in the
// manifest: CnObjectListWidget translates it through the app's translate.
const mergedManifest = seedVatClassLabels(
	seedPageAppConfig(
		structureProfile === STRUCTURE_FULL
			? profiledManifest
			: holdUnreachableTours(profiledManifest),
		pageAppConfig(
			loadState('pipelinq', 'config', {}),
			loadState('pipelinq', 'case_target', {}),
		),
	),
	loadState('pipelinq', 'config', {}).vat_rates,
	(text) => t('pipelinq', text),
)
// The index pages' chips, count line and header buttons, in the same way.
translateIndexPageLabels(mergedManifest, (text) => t('pipelinq', text))
// The Advanced page's status pills and menu structure panel read the menu as
// it is set from `runtime.menu`.
seedMenuRuntime(
	mergedManifest,
	menuRuntime({
		profile: structureProfile,
		profileFile: simpleMenuLayout,
		enabled: enabledModules,
		manifest: mergedManifest,
		translate: (text) => t('pipelinq', text),
	}),
)

/**
 * Send an old pipelinq article address to the article in portaliq.
 *
 * A full page load, since portaliq is another app; without portaliq the
 * visitor stays on pipelinq's dashboard.
 *
 * @param {object} to The route entered.
 * @return {string} Where pipelinq's own router goes meanwhile.
 * @spec openspec/changes/archive/2026-12-07-marketing-articles-move-to-portaliq/specs/marketing-ui/spec.md#scenario-an-old-article-link-opens-the-article-in-portaliq
 */
function redirectOldArticle(to) {
	const target = oldArticleTarget(to, portaliqEnabled())
	if (target !== null) {
		window.location.assign(target)
	}
	return '/'
}

/**
 * Build the vue-router config from the manifest. Each manifest page
 * becomes one route; the route's `name` IS `page.id` (per the lib's
 * manifest contract). Routes whose path declares a `:` parameter pass
 * `props: true` so the renderer receives params as props — generic,
 * schema-agnostic.
 *
 * @param {object} manifest The bundled manifest (with `pages[]`).
 * @return {Array<object>} vue-router 3 routes config.
 *
 * @spec openspec/specs/navigation-ia/spec.md#REQ-NIA-105
 */
function routesFromManifest(manifest) {
	const routes = manifest.pages.map((page) => ({
		name: page.id,
		path: page.route,
		component: RoutePageRenderer,
		props: page.route.includes(':'),
	}))
	// An index page declaring `splitView` opens a row beside the list at a
	// second address (`<route>/split/:id`); the library builds that record.
	routes.push(
		...buildManifestRoutes(manifest, {
			component: RoutePageRenderer,
			props: true,
		}).filter((record) => record.meta?.cnSplitOf),
	)
	// vue-router matches in declaration order, so a param route like `/pos/:id`
	// would otherwise swallow a static sibling like `/pos/tender-types` on a
	// direct (non-SPA) load. Manifest page order isn't guaranteed — manifest.d
	// fragments are appended last — so order routes by parameter count ascending
	// (static before parameterised). Array.sort is stable, so each group keeps
	// its original relative order.
	const paramCount = (path) => (path.match(/:/g) || []).length
	routes.sort((a, b) => paramCount(a.path) - paramCount(b.path))
	// The simple profile opens on its own start page: `applyHomePage` moved the
	// page that owned `/` to an address of its own, so `/` is free to redirect.
	// Skipped when a persisted override took the start page away.
	if (homePage && manifest.pages.some((page) => page.id === homePage)) {
		routes.push({ path: '/', redirect: { name: homePage } })
	}
	// The Pipeline board is the Leads list in its board view (ADR-097, one index page per schema); links by route name still land.
	routes.push({ name: 'Pipeline', path: '/pipeline', redirect: { name: 'Leads', query: { _view: 'board' } } })
	// The Keywords page is a section of Search insight (declarative-pages-g1); old links still land.
	routes.push({ path: '/marketing/keywords', redirect: '/marketing/search-queries' })
	// The cash register audit log moved from /kassakoppeling/audit; old links still land.
	routes.push({ path: '/kassakoppeling/audit', redirect: '/cash-register-audit' })
	routes.push({
		path: '/kassakoppeling/audit/:id',
		redirect: (to) => `/cash-register-audit/${encodeURIComponent(to.params.id)}`,
	})
	// Marketing articles moved to portaliq (marketing-articles-move-to-portaliq):
	// an old article address opens the article there when portaliq is enabled,
	// and the dashboard otherwise.
	routes.push({ path: '/articles/:id?', redirect: (to) => redirectOldArticle(to) })
	// Catch-all redirect to dashboard, preserving prior router behaviour.
	//
	// vue-router 4 REMOVED the bare `path: '*'` wildcard. It does not error —
	// it simply matches nothing, so every unmatched route would render the app
	// shell with an empty <main> and no console output. `/:pathMatch(.*)*` is
	// its v4 replacement.
	routes.push({ path: '/:pathMatch(.*)*', redirect: '/' })
	return routes
}

tryLoadTranslations()

// Pass shallow copies of the registry maps to CnAppRoot. The lib exports
// `defaultPageTypes` and `registry` as frozen module objects in some bundle
// shapes — Vue 2's `Vue.extend()` mutates component definitions to attach an
// internal `_Ctor` cache, which throws "Cannot add property _Ctor, object is
// not extensible" against a frozen source map. Cloning here yields extensible
// objects without changing the values the lib resolves at render time.
// Shipped lib-side as part of @conduction/nextcloud-vue@1.0.0-beta.12;
// defence-in-depth here.
const pageTypesProp = { ...defaultPageTypes }
const registryProp = { ...registry }

// Register object types synchronously before mount, so the store registry is
// populated before any view's onMounted fetchSchema() runs. setActivePinia lets
// the store be used before the Vue instance exists.
setActivePinia(pinia)
registerObjectTypes()
// Manifest detail pages save through the library's default object store, not
// pipelinq's own, so the contact write-back listens there too: a client's
// name, email or phone edited in its Edit dialog reaches the Nextcloud Contact
// (round3-review-points).
if (typeof useLibraryObjectStore === 'function') {
	contactWriteBackPlugin().setup(useLibraryObjectStore())
}

/**
 * The router base for THIS page load.
 *
 * ⚠️ `generateUrl('/apps/pipelinq')` alone is not enough. Nextcloud serves the
 * app under BOTH `/apps/pipelinq/...` and `/index.php/apps/pipelinq/...`, but
 * `generateUrl()` returns only the form the instance is configured for. A
 * visitor arriving on the other form — a bookmark, an emailed deep link, an
 * integration that hardcodes `/index.php` — falls outside the router base,
 * vue-router cannot resolve the path, and the catch-all redirects to `/`. They
 * land on the dashboard with no error: the deep link is silently swallowed.
 *
 * Hash routing never had this, because the route travelled in the fragment and
 * the path prefix was irrelevant. This app's e2e suite pins the `/index.php`
 * form (`const APP = '/index.php/apps/pipelinq'` in several specs), so without
 * this every deep link the suite makes would break.
 *
 * @return {string} The base path vue-router should strip from the URL.
 */
function routerBase() {
	const match = window.location.pathname.match(/^(.*\/apps\/pipelinq)(?:\/|$)/)
	return match ? match[1] : generateUrl('/apps/pipelinq')
}

/**
 * Mount the Vue instance onto #content. The router is built here — not at
 * module scope — because persisted overrides can add or remove pages, and
 * routes must reflect the final manifest.
 *
 * @param {object} manifest The final manifest (overrides applied).
 */
function mountApp(manifest) {
	const router = createRouter({
		// vue-router 4 replaces `mode: 'hash'` + `base` with a history object.
		// The lean history saves the scroll position without a forced layout when the page is left.
		history: createLeanWebHistory(createWebHistory, routerBase()),
		routes: routesFromManifest(manifest),
	})
	// /tickets?new=1 (and any manifest index page with a createModal) opens its
	// create dialog through the library's `?action=create` (create-deep-links).
	const pagesById = new Map((manifest.pages || []).map((page) => [page.id, page]))
	router.beforeEach((to) => createLinkRedirect(to, pagesById.get(to.name)) ?? true)
	// A new deal line item refreshes the page, so the Line items count follows
	// (round3-review-points).
	installPageRefreshOnCreate(window)
	// Vue 3: `createApp(...).mount()` replaces `new Vue(...).$mount()`, and
	// `h()` takes props as a FLAT second argument — the Vue 2 `{ props: { … } }`
	// nesting is silently ignored, which would leave CnAppRoot with no manifest
	// at all (blank shell, no error).
	const app = createApp({
		render: () =>
			h(App, {
				manifest,
				registry: registryProp,
				pageTypes: pageTypesProp,
			}),
	})
	// Vue 3 has no global `Vue.mixin` / `Vue.use`; both are per-app-instance.
	// Pinia is a normal plugin now — `PiniaVuePlugin` was Vue-2 only.
	app.mixin({ methods: { t, n } })
	app.use(pinia)
	app.use(router)
	// Mount on the app's OWN host element (templates/index.php), never
	// `#content`: Nextcloud core's layout.user.php already owns a
	// `<div id="content">` that this template renders inside, and Vue 3
	// `mount()` renders INSIDE the match (Vue 2 `$mount()` REPLACED it).
	whenLibraryTranslated(libraryTranslationsReady, () => app.mount('#pipelinq-app'))
}

// Gate the mount on initializeStores() (types registered and settings loaded
// before the first view fetches; a settings failure still mounts the shell —
// views then degrade to their own empty/retry state) and on the persisted
// override load (both fail-soft, so the slower of the two bounds boot time).
Promise.all([
	initializeStores().catch(() => {}),
	// The install's own delta (app setting `manifest_delta`) first, then Buildiq's.
	loadPersistedOverrides(
		applyInstanceDelta(
			mergedManifest,
			loadState('pipelinq', 'manifest_delta', {}),
		),
	),
]).then(([, manifest]) => {
	mountApp(manifest)
})
