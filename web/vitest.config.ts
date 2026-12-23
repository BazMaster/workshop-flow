import { fileURLToPath } from 'node:url'
import { defineVitestProject } from '@nuxt/test-utils/config'
import { defineConfig } from 'vitest/config'

const app = fileURLToPath(new URL('./app', import.meta.url))

export default defineConfig({
  test: {
    projects: [
      // Pure functions: no browser and no Nuxt, so they run in a moment.
      {
        resolve: { alias: { '~': app } },
        test: { name: 'unit', include: ['tests/unit/**/*.test.ts'], environment: 'node' },
      },
      // Components and composables inside a real Nuxt app.
      await defineVitestProject({
        test: {
          name: 'app',
          include: ['tests/nuxt/**/*.test.ts'],
          environment: 'nuxt',
          // Starting Nuxt takes long on a busy computer.
          hookTimeout: 120_000,
          testTimeout: 30_000,
          environmentOptions: { nuxt: { domEnvironment: 'happy-dom' } },
        },
      }),
    ],
  },
})
