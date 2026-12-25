// The production build is a set of static files behind the same address as the API.
// In development Nuxt forwards the API and the WebSocket to the API container.
const apiTarget = process.env.NUXT_DEV_API_TARGET ?? 'http://localhost:8150'

export default defineNuxtConfig({
  modules: ['@nuxt/eslint'],
  ssr: false,
  // Components of a module are in a folder of their own, but have no prefix: <StageMaterials>, as all others.
  components: [{ path: '~/components', pathPrefix: false }],
  devtools: { enabled: false },
  app: {
    head: {
      title: 'Workshop Flow',
      htmlAttrs: { lang: 'en' },
      meta: [
        { name: 'viewport', content: 'width=device-width, initial-scale=1' },
        { name: 'description', content: 'Order and deadline tracking for small manufacturers.' },
        { name: 'color-scheme', content: 'light dark' },
      ],
      link: [{ rel: 'icon', type: 'image/svg+xml', href: '/favicon.svg' }],
    },
  },
  css: ['~/assets/css/main.css'],
  compatibilityDate: '2026-12-01',
  nitro: {
    devProxy: {
      '/api': { target: `${apiTarget}/api`, changeOrigin: true },
      '/app': { target: `${apiTarget}/app`, changeOrigin: true, ws: true },
    },
  },
  typescript: {
    strict: true,
    // Tests are checked too, so a wrong fixture is an error.
    tsConfig: { include: ['../tests/**/*'] },
  },
  telemetry: false,
  hooks: {
    // Only the fallback page is needed: every route is rendered in the browser.
    'prerender:routes'({ routes }) {
      routes.clear()
    },
  },
  eslint: { config: { stylistic: true } },
})
