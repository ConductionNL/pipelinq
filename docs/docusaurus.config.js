// @ts-check

/**
 * Pipelinq documentation site.
 *
 * Built on @conduction/docusaurus-preset for brand defaults (tokens,
 * theme swizzles for Navbar / Footer, four-locale i18n scaffolding,
 * KvK / BTW copyright). Site-specific overrides (locale, en only),
 * sidebar path, mermaid theme, custom prism themes, pipelinq-only
 * navbar items are passed through createConfig() opts.
 */

const { createConfig, baseFooterLinks } = require('@conduction/docusaurus-preset');

/* createConfig replaces themes wholesale when `themes:` is passed, so
   we re-include the brand theme plugin alongside @docusaurus/theme-mermaid.
   Without the brand theme entry the Navbar/Footer swizzles and
   brand.css auto-load would silently drop. */
const BRAND_THEME = require.resolve('@conduction/docusaurus-preset/theme');

const config = createConfig({
  title: 'Pipelinq',
  tagline: 'CRM and pipeline management for Nextcloud',
  url: 'https://pipelinq.conduction.nl',
  baseUrl: '/',

  organizationName: 'ConductionNL',
  projectName: 'pipelinq',

  /* English + Dutch. The stale i18n/nl/ metadata files that previously
     broke Dutch SSR (ADR-030) have been removed. The brand preset's
     default i18n block (nl/en/de/fr) is replaced wholesale here.
     If Dutch SSR fails at build time, revert locales to ['en'] and
     file a follow-up issue referencing #354. */
  i18n: {
    defaultLocale: 'en',
    locales: ['en', 'nl'],
    localeConfigs: {
      en: { label: 'English' },
      nl: { label: 'Nederlands' },
    },
  },

  /* The pipelinq docs source lives at the repo root of `docs/` rather
     than under a `docs/` subfolder, so we override the preset's default
     `presets:` block to point `docs.path` at './' and disable the blog
     plugin. customCss carries pipelinq-specific CSS only; brand tokens
     and the theme swizzles are auto-loaded by the brand theme entry in
     `themes:` below. */
  presets: [
    [
      'classic',
      {
        docs: {
          path: './',
          /* docs.path: './' makes plugin-content-docs scan every file
             in docs/, which collides with plugin-content-pages's own
             scan of docs/src/pages/. The same index.mdx then gets
             processed by both plugins; the docs side runs MDX-ESM
             over the JSX expression body and trips on it as a
             "FunctionDeclaration" because that parser only allows
             top-level import/export. Exclude src/ (pages live there)
             plus the standard node_modules bucket. */
          exclude: ['**/node_modules/**', 'src/**'],
          sidebarPath: require.resolve('./sidebars.js'),
          editUrl: 'https://github.com/ConductionNL/pipelinq/tree/main/docs/',
        },
        blog: false,
        theme: {
          customCss: require.resolve('./src/css/custom.css'),
        },
      },
    ],
    /* Redocusaurus preset renders the OpenAPI spec at /api.
       The placeholder shim at static/oas/pipelinq.json will be
       replaced with the real spec when the API is documented. */
    [
      'redocusaurus',
      {
        specs: [
          {
            spec: 'static/oas/pipelinq.json',
            route: '/api',
          },
        ],
      },
    ],
  ],

  themes: [BRAND_THEME, '@docusaurus/theme-mermaid'],

  /* Brand navbar provides locale dropdown + GitHub by default; we
     replace items[] with pipelinq's own (Documentation sidebar link,
     pipelinq GitHub link). Object.assign in createConfig is shallow,
     so items: replaces wholesale; re-include the locale dropdown
     and add the pipelinq GitHub repo link explicitly. */
  navbar: {
    items: [
      {
        type: 'docSidebar',
        sidebarId: 'tutorialSidebar',
        position: 'left',
        label: 'Documentation',
      },
      {
        to: '/api',
        label: 'API Documentation',
        position: 'left',
      },
      {
        to: '/compare',
        label: 'How pipelinq compares',
        position: 'left',
      },
      {
        href: 'https://github.com/ConductionNL/pipelinq',
        label: 'GitHub',
        position: 'right',
      },
      { type: 'localeDropdown', position: 'right' },
    ],
  },

  /* Per-property footer override (preset 1.2.0+): we pass `links` only,
     so the brand `style: 'dark'` and the brand KvK/BTW/IBAN/address
     copyright string both inherit unchanged. Conduction-only column
     here; site-specific Product / Support columns may be added later. */
  footer: {
    links: [
      ...baseFooterLinks().filter((column) => column.title === 'Conduction'),
    ],
  },

  /* Drop the canal-footer's boat-sinking + kade-cyclist mini-games
     on this product-page footer (preset 1.3.0+). The static skyline +
     canal decoration are kept; the interactive layer goes away. */
  minigames: false,

  /* themeConfig is shallow-merged into the preset's defaults
     (colorMode + navbar + footer). prism + mermaid land alongside. */
  themeConfig: {
    image: 'img/og-pipelinq.png',
    prism: {
      theme: require('prism-react-renderer/themes/github'),
      darkTheme: require('prism-react-renderer/themes/dracula'),
    },
    mermaid: {
      theme: { light: 'default', dark: 'dark' },
    },
  },
});

/* createConfig doesn't pass-through arbitrary top-level fields; assign
   markdown + onBrokenAnchors directly so they make it into the final
   Docusaurus config. trailingSlash is left at the preset's default
   (true) so /docs/intro/ resolves cleanly under GH Pages; the prior
   `false` override 404'd /-suffix URLs that visitors typed by hand. */
config.onBrokenAnchors = 'warn';
config.markdown = {
  mermaid: true,
  /* Tutorial pages reference screenshots populated by
     `tests/e2e/docs-screenshots.spec.ts`. The Playwright capture run
     is separate from the docs build, so the build needs to succeed
     even when a fresh checkout doesn't have every PNG yet. Warn
     instead of failing; the absence is visible at preview time and
     the capture spec brings everything back on demand. */
  hooks: {
    onBrokenMarkdownImages: 'warn',
  },
};

/* redocusaurus defines process.env.DEBUG for webpack, which turns the
   `process.env.DEBUG = …` in debug's Node build into an invalid
   assignment once React 19 pulls that build into the server bundle
   (via @redocly/openapi-core → https-proxy-agent). The browser build of
   debug has no such assignment. */
config.plugins = [
  ...(config.plugins || []),
  function debugBrowserBuild() {
    return {
      name: 'debug-browser-build',
      configureWebpack(_config, isServer) {
        return isServer
          ? { resolve: { alias: { debug$: require.resolve('debug/src/browser.js') } } }
          : {};
      },
    };
  },
];

module.exports = config;
