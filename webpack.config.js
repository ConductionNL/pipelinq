// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
const MiniCssExtractPlugin = require('mini-css-extract-plugin')
const path = require('path')
const webpack = require('webpack')
const TerserPlugin = require('terser-webpack-plugin')
const webpackConfig = require('@nextcloud/webpack-vue-config')
const { VueLoaderPlugin } = require('vue-loader')
const {
	appVersionDefine,
	LibraryStylesheetCopy,
	withLeanBundles,
} = require('@conduction/nextcloud-vue/webpack')
const { readInfoXmlVersion } = require('./scripts/readInfoXmlVersion.js')

// ⚠️ `node-polyfill-webpack-plugin` and `terser-webpack-plugin` are BUILD-TIME
// requirements of `@nextcloud/webpack-vue-config@7` that this app must declare
// itself. The first is only a `peerDependency` of that package (and `.npmrc`
// sets `legacy-peer-deps=true`, so peers are not auto-installed); the second is
// `require()`d without being declared at all. Neither is referenced anywhere in
// `src/`, so both look like dead dependencies — dropping either fails the build
// immediately with `Cannot find module …` from inside node_modules.
const buildMode = process.env.NODE_ENV
const isDev = buildMode === 'development'
// Production builds disable source maps entirely. The full `source-map` devtool
// (and Terser's own source-map generation) added significant memory and time on
// top of compilation, and emitted ~77 MB of .map files into js/. Dropping them
// keeps the output minified while lowering peak memory. Dev keeps cheap, fast
// line-level maps.
webpackConfig.devtool = isDev ? 'cheap-source-map' : false

// The base @nextcloud/webpack-vue-config hardcodes
//   output.publicPath = '/apps/<appName>/js/'
// which is wrong when the app lives in `apps-extra/`. The entry scripts are
// injected by PHP (Util::addScript) with the correct `/custom_apps/pipelinq/js/`
// webroot, but webpack's runtime loader uses output.publicPath for dynamically
// imported chunks, so those resolve against `/apps/pipelinq/js/`.
//
// ⚠️ That wrong path does NOT 404 — Nextcloud's PHP router answers 200 with
// `text/html` (the SPA shell), so the browser reports a MIME refusal and a
// ChunkLoadError rather than a missing file. Vue 2 never surfaced this because
// it emitted no async chunks; the Vue 3 dependency set splits @nextcloud/dialogs,
// @nextcloud/files, @nextcloud/paths and @mdi/js into dozens.
//
// 'auto' makes webpack derive the public path from the URL of the executing
// entry script at runtime, so lazy chunks load from wherever the app is
// actually mounted.
webpackConfig.output = {
	...webpackConfig.output,
	publicPath: 'auto',
}

webpackConfig.stats = {
	colors: true,
	modules: false,
}

const appId = 'pipelinq'
webpackConfig.entry = {
	main: {
		import: path.join(__dirname, 'src', 'main.js'),
		filename: appId + '-main.js',
	},
	adminSettings: {
		import: path.join(__dirname, 'src', 'settings.js'),
		filename: appId + '-settings.js',
	},
	// The nine widget registrars: "l10n" in the file name makes Nextcloud add no
	// catalogue with them (src/mountDashboardWidget.js loads it when a widget is drawn).
	dealsOverviewWidget: {
		import: path.join(__dirname, 'src', 'dealsOverviewWidget.js'),
		filename: appId + '-dealsOverviewWidget-l10nOnDemand.js',
	},
	myLeadsWidget: {
		import: path.join(__dirname, 'src', 'myLeadsWidget.js'),
		filename: appId + '-myLeadsWidget-l10nOnDemand.js',
	},
	recentActivitiesWidget: {
		import: path.join(__dirname, 'src', 'recentActivitiesWidget.js'),
		filename: appId + '-recentActivitiesWidget-l10nOnDemand.js',
	},
	findClientWidget: {
		import: path.join(__dirname, 'src', 'findClientWidget.js'),
		filename: appId + '-findClientWidget-l10nOnDemand.js',
	},
	startRequestWidget: {
		import: path.join(__dirname, 'src', 'startRequestWidget.js'),
		filename: appId + '-startRequestWidget-l10nOnDemand.js',
	},
	createLeadWidget: {
		import: path.join(__dirname, 'src', 'createLeadWidget.js'),
		filename: appId + '-createLeadWidget-l10nOnDemand.js',
	},
	myRequestsWidget: {
		import: path.join(__dirname, 'src', 'myRequestsWidget.js'),
		filename: appId + '-myRequestsWidget-l10nOnDemand.js',
	},
	openTasksWidget: {
		import: path.join(__dirname, 'src', 'openTasksWidget.js'),
		filename: appId + '-openTasksWidget-l10nOnDemand.js',
	},
	crmFiguresWidget: {
		import: path.join(__dirname, 'src', 'crmFiguresWidget.js'),
		filename: appId + '-crmFiguresWidget-l10nOnDemand.js',
	},
	portal: {
		import: path.join(__dirname, 'src', 'portal.js'),
		filename: appId + '-portal.js',
	},
	// requests-web-chat-and-bot: the line a website pastes, and the chat window
	// it frames. Both stand alone (no shared chunks, see splitChunks below): the
	// embed runs on somebody else's page, the window in a frame of it.
	webChat: {
		import: path.join(__dirname, 'src', 'webChat', 'embed.js'),
		filename: appId + '-web-chat.js',
	},
	webChatWindow: {
		import: path.join(__dirname, 'src', 'webChat', 'window.js'),
		filename: appId + '-web-chat-window.js',
	},
	// The Outlook add-in's task pane (contact-moments-mail-add-in). Plain DOM,
	// no Vue: it runs inside Outlook, outside the Nextcloud shell.
	mailAddIn: {
		import: path.join(__dirname, 'src', 'mailAddIn.js'),
		filename: appId + '-mailAddIn.js',
	},
	// On Mail's page: offers pipelinq's New ticket / New lead dialogs to
	// OpenRegister's Mail panel (mail-new-ticket-or-lead). Tiny on purpose;
	// the dialog itself is an on-demand chunk.
	mailCreateDialog: {
		import: path.join(__dirname, 'src', 'mail-create-dialog.js'),
		// "l10n" in the name: Nextcloud adds no pipelinq catalogue to Mail's page
		// with it; a dialog loads it when it opens.
		filename: appId + '-mail-create-dialog-l10nOnDemand.js',
	},
}

// @conduction/nextcloud-vue resolves normally from node_modules. To build
// against a local checkout instead, `npm i ../nextcloud-vue/` (npm symlinks
// it in) and run its own build there.
//
// This deliberately departs from company ADR-090 decisions 3–4 (an opt-in
// `USE_LOCAL_LIB` with a version guard here). Which library you build against
// is decided by the dependency itself, the pinned version or the local install,
// which is visible in package.json and the lockfile. A shell variable is not,
// does not work the same in every shell, and needed a version check only
// because webpack was picking the source instead of npm. That check was itself
// the bigger problem: a local checkout ahead of the release often still carries
// the released version number, so the check refused it and had to be patched
// out for every session of local library work.
webpackConfig.resolve = {
	extensions: ['.vue', '.js', '.mjs'],
	// Resolve a symlinked local checkout from its place INSIDE this app's
	// node_modules, not its real path, so its bare imports fall back to this
	// app's installed packages instead of walking up from `../nextcloud-vue/`.
	// No effect when nothing is symlinked.
	symlinks: false,
	alias: {
		'@': path.resolve(__dirname, 'src'),
		// The package's main entry is dist/, but src/main.js imports the
		// integration-registry helpers from their 0-hop definition modules
		// (`@conduction/nextcloud-vue/integrations/...`) rather than the barrel —
		// the barrel's multi-hop re-exports of these functions resolve to
		// `undefined` across pipelinq's split shared-nc-vue chunk. Those subpaths
		// exist only under the package's published `src/` tree, so map the
		// `integrations` subpath there. The registry installs onto the
		// `window.OCA.OpenRegister.integrations` global, so resolving these from
		// src/ shares the same singleton as the dist components (no dual instance).
		'@conduction/nextcloud-vue/integrations': path.resolve(
			__dirname,
			'node_modules/@conduction/nextcloud-vue/src/integrations',
		),
		// Deduplicate shared packages so a symlinked local nextcloud-vue checkout
		// uses the same instances as the app (prevents dual-Pinia / dual-Vue /
		// dual-router bugs).
		//
		// ⚠️ An alias that resolves to a package DIRECTORY makes webpack fall back
		// to `main`/`mainFields` and skip the package's `exports` map entirely.
		// `@nextcloud/vue@9`, `@nextcloud/dialogs@7` and `vue-router@5` ship NO
		// `main` and NO `module` — they are reachable only through their exports
		// map — so a directory alias for those resolves to NOTHING and produces one
		// `Can't resolve '<pkg>'` error per importing module (234 on petstore).
		// Point singleton aliases at a concrete entry FILE. (`vue` still
		// declares `main`, so a directory alias resolves for it; pinia 4 ships
		// only an exports map, so it gets its entry file.)
		vue$: path.resolve(__dirname, 'node_modules/vue'),
		pinia$: path.resolve(__dirname, 'node_modules/pinia/dist/pinia.js'),
		'@nextcloud/vue$': path.resolve(
			__dirname,
			'node_modules/@nextcloud/vue/dist/index.mjs',
		),
		// @nextcloud/vue@9 hard-depends on vue-router ^5.1.0 while the app is on
		// vue-router 4, so a DUAL COPY is inevitable and the router injection keys
		// (module-local Symbols) would not match across it — `useRoute()` inside
		// library components would return undefined. Force one copy.
		'vue-router$': path.resolve(
			__dirname,
			'node_modules/vue-router/dist/vue-router.mjs',
		),
	},
}

// Keep the base module rules from @nextcloud/webpack-vue-config (VUE, CSS, SCSS, JS, ASSETS).
// Only replace plugins to avoid duplicate VueLoaderPlugin (base config also registers one).
webpackConfig.plugins = [
	new VueLoaderPlugin(),
	new webpack.DefinePlugin({ appName: JSON.stringify(appId) }),
	new webpack.DefinePlugin({
		// The installed version, read in the browser from the `version` initial
		// state; the info.xml version on a page without it. `package.json`
		// says 0.1.0 and the release workflow bumps info.xml after this build,
		// so neither can be pasted in as a literal (`appVersionDefine` in
		// @conduction/nextcloud-vue/webpack).
		appVersion: appVersionDefine(appId, readInfoXmlVersion()),
		// Replacing `plugins` also drops the base config's DefinePlugin, which is
		// the only place these are set — without them Vue logs a feature-flag
		// warning at startup and cannot tree-shake those branches.
		__VUE_OPTIONS_API__: JSON.parse(process.env.__VUE_OPTIONS_API__ ?? 'true'),
		__VUE_PROD_DEVTOOLS__: JSON.parse(
			process.env.__VUE_PROD_DEVTOOLS__ ?? 'false',
		),
		__VUE_PROD_HYDRATION_MISMATCH_DETAILS__: JSON.parse(
			process.env.__VUE_PROD_HYDRATION_MISMATCH_DETAILS__ ?? 'false',
		),
	}),
]

// The former `@nextcloud/dialogs` + `@nextcloud/dialogs/style.css` directory
// aliases are GONE.
//
// They existed to stop "the nextcloud-vue submodule's nested deps (Vue 3)"
// leaking into a Vue 2 app — a rationale this migration inverts. Worse, they
// were the same landmine as the `@nextcloud/vue` alias above: dialogs v7 ships
// NO `main`, only `exports`, so aliasing the bare specifier to the package
// DIRECTORY makes every `import … from '@nextcloud/dialogs'` unresolvable. The
// companion `style.css$` alias is likewise unnecessary — v7's exports map
// publishes `./style.css` directly.

// The former `@nextcloud/axios$` shim (build/nextcloud-axios-default.cjs) is
// GONE. It existed because @nextcloud/vue@8's CJS bundle did
// `require('@nextcloud/axios')`, which failed webpack 5's exports check, and
// then double-wrapped the ESM namespace so `.interceptors` came back undefined.
// @nextcloud/vue@9 is ESM-only, so the bare `import` condition resolves
// normally and no shim is needed.

// The former `vue-demi$` pin to `lib/v2.7/index.mjs` is GONE — that variant is
// the Vue 2 shim by construction. vue-demi picks its shim in a `postinstall`,
// which npm does NOT re-run for an already-present version, so the switch is
// verified explicitly in CI/locally rather than pinned here (see the check in
// the migration notes: node_modules/vue-demi/lib/index.mjs must contain
// `import * as Vue` and `isVue2 = false`).

// nc-vue pulls ESM-only @nextcloud packages that declare only the `import`
// export condition; alias to the ESM entry so a CJS `require()` inside a
// transitive dependency still resolves.
webpackConfig.resolve.alias['@nextcloud/paths$'] = path.resolve(
	__dirname,
	'node_modules/@nextcloud/paths/dist/index.mjs',
)

// @nextcloud/files (pulled transitively via @nextcloud/axios → @nextcloud/auth)
// references the Node core `stream` module, which webpack 5 does not polyfill for
// the browser. It is on a code path the app never hits, so provide an empty module.
// Same story for `path`: @nextcloud/dialogs v7 drags in a FilePicker chunk that
// imports it, and the app only uses the toast APIs (showError/showSuccess/
// showWarning), so the FilePicker code path never executes.
webpackConfig.resolve.fallback = {
	...(webpackConfig.resolve.fallback || {}),
	stream: false,
	path: false,
}

// Share Vue + @nextcloud/vue + pinia + icons + @conduction/nextcloud-vue
// across every entry-point so each widget bundle no longer inlines its own
// ~5 MB framework copy. Stable filenames (no contenthash in the JS name)
// mean each widget's `Util::addScript` PHP call can reference the chunk
// directly without a manifest. The vendor chunk is loaded once and cached
// across every widget/page in the app.
// Entries whose pages load no shared chunk: the web chat embed runs on somebody
// else's page and its window in a frame of it; the Outlook add-in's task pane
// (templates/mail-add-in.php) loads its own bundle only; on Nextcloud Mail's
// page only the mailCreateDialog entry is loaded (its @nextcloud/l10n import
// resolves to nextcloud-vue's lean module, which -shared-nc-vue would take).
const STANDALONE_ENTRIES = [
	'webChat',
	'webChatWindow',
	'mailAddIn',
	'mailCreateDialog',
]

webpackConfig.optimization = {
	...(webpackConfig.optimization || {}),
	splitChunks: {
		...(webpackConfig.optimization?.splitChunks || {}),
		// The web chat entries and the Outlook add-in stand alone: their pages
		// load no shared chunk.
		chunks: (chunk) => !STANDALONE_ENTRIES.includes(chunk.name),
		cacheGroups: {
			default: false,
			defaultVendors: false,
			ncVue: {
				name: appId + '-shared-nc-vue',
				// Initial chunks ONLY. The outer `chunks: 'all'` would also match
				// modules the library imports dynamically, hoisting them into this
				// eager chunk and destroying the code-splitting they exist for —
				// nc-vue's RVO icon set (~1.9 MB) landed here in full, loaded on
				// every page, instead of being fetched when its picker tab is
				// opened. Initial chunks leave async imports in their own chunks;
				// withLeanBundles (below) narrows this function to initial chunks.
				// A string 'initial' here would also take the standalone entries:
				// the add-in's bundle then waited for -shared-nc-vue, which its
				// task pane never loads, and the pane stayed on "Loading…".
				chunks: (chunk) => !STANDALONE_ENTRIES.includes(chunk.name),
				test: /[\\/]node_modules[\\/](@nextcloud[\\/]vue|@conduction[\\/]nextcloud-vue)[\\/]/,
				priority: 30,
				reuseExistingChunk: true,
				enforce: true,
				filename: appId + '-shared-nc-vue.js',
			},
			vendor: {
				name: appId + '-shared-vendor',
				test: /[\\/]node_modules[\\/](vue|vue-router|vue-i18n|pinia|vue-material-design-icons|@vueuse|core-js|axios)[\\/]/,
				priority: 20,
				reuseExistingChunk: true,
				enforce: true,
				filename: appId + '-shared-vendor.js',
			},
		},
	},
}

if (!isDev) {
	// Minify with swc in production. Terser parsed every chunk in JavaScript and
	// cost minutes and gigabytes here; esbuild (used until 25 Nov 2026) is fast
	// but its transform API never removes unused declarations, so webpack's
	// unused-export marking was thrown away and every library shipped whole:
	// all 7,447 @mdi/js icons sat in the main chunk and in each dashboard-widget
	// entry because @nextcloud/dialogs imports a handful of them by name. swc
	// minifies in native code AND drops what webpack marked unused (main
	// 7.2 MB -> 4.4 MB, a widget entry 4.7 MB -> 1.9 MB, all js 67 -> 43 MB;
	// PERF-HANDOFF pipelinq main bundle). Legal comments (/*! ..., @license,
	// @preserve) stay in the bundle, as before, so the MIT/AGPL attribution
	// our dependencies require ships with the code.
	webpackConfig.optimization.minimizer = [
		new TerserPlugin({
			minify: TerserPlugin.swcMinify,
			// swc parallelizes internally; terser-webpack-plugin's worker
			// processes would only add memory.
			parallel: false,
			extractComments: false,
			terserOptions: {
				compress: true,
				mangle: true,
				format: {
					comments: 'some',
				},
			},
		}),
	]

	// The base config keeps an in-memory cache (`cache: true`) in production.
	// A one-shot build never reuses it, so it only inflates the webpack main
	// process — the dominant memory consumer here. Disable it for the build.
	webpackConfig.cache = false
}

// nextcloud-vue's stylesheet goes to css/nextcloud-vue.css, which every page
// loading the -shared-nc-vue chunk links (templates/index.php, portal.php,
// settings/admin.php, AbstractPipelinqWidget::load()) instead of the bundles
// inserting ~1.1 MB of CSS text: a linked sheet stays parsed between page
// loads. The library's plugin copies the file '@conduction/nextcloud-vue/css/index.css'
// @imports, the same file the copy that lived here wrote.
webpackConfig.plugins.push(new LibraryStylesheetCopy())

// Component styles go to stylesheets instead of the <style> tags that
// style-loader inserted on every page load (pipelinq-main plus the shared
// chunk: ~180 KB of css carried as JS strings): a linked sheet stays parsed
// between loads. The initial chunks' sheets land in css/ as pipelinq-<entry>.css
// and pipelinq-shared-nc-vue.css, which the templates link after
// nextcloud-vue; an on-demand chunk's sheet loads with the chunk. The order
// notes are between independent, scoped component sheets lazy chunks share.
for (const rule of webpackConfig.module.rules) {
	if (Array.isArray(rule.use)) {
		rule.use = rule.use.map((loader) =>
			loader === 'style-loader' || loader?.loader === 'style-loader'
				? MiniCssExtractPlugin.loader
				: loader,
		)
	}
}
webpackConfig.plugins.push(
	new MiniCssExtractPlugin({
		filename: ({ chunk }) =>
			'../css/'
			+ (chunk.name.startsWith(appId + '-')
				? chunk.name
				: appId + '-' + chunk.name)
			+ '.css',
		chunkFilename: appId + '-[name].css?v=[contenthash]',
		ignoreOrder: true,
	}),
)

// The sheets the templates link (index, settings/admin, portal, mail-add-in):
// a build that would leave a page linking a missing file fails here instead.
const LINKED_STYLES = [
	'main',
	'adminSettings',
	'portal',
	'mailAddIn',
	'shared-nc-vue',
].map((name) => '../css/' + appId + '-' + name + '.css')
webpackConfig.plugins.push({
	apply(compiler) {
		compiler.hooks.afterEmit.tap('LinkedStylesEmitted', (compilation) => {
			for (const file of LINKED_STYLES) {
				if (!compilation.getAsset(file)) {
					compilation.errors.push(
						new Error(
							file + ' was not emitted, but a page template links it.',
						),
					)
				}
			}
		})
	},
})

// Applied last, after the rules and splitChunks above (PERF-HANDOFF pipelinq
// main bundle). It narrows every cache group that would also take async chunks
// to initial chunks: the `vendor` group inherited the "every entry but the web
// chat" function above, so modules only an import() needs could land in the
// chunk every page loads. It also marks @nextcloud/vue's index free of side
// effects (one named import no longer keeps every component it lists), reads
// the body style tokens once per page in NcSelect / NcSelectUsers /
// NcProgressBar, and turns css-loader's source maps off.
module.exports = withLeanBundles(webpackConfig)
