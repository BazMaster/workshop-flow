import { defineConfig, devices } from '@playwright/test'

/** The project must be running: docker compose up --build --wait */
export default defineConfig({
  testDir: 'tests',
  // The scenarios share one database, and demo sign-in is limited per minute.
  workers: 1,
  forbidOnly: !!process.env.CI,
  reporter: 'list',
  use: {
    baseURL: process.env.WORKSHOP_URL ?? 'http://localhost:8150',
    ...devices['Desktop Chrome'],
    viewport: { width: 1440, height: 900 },
    trace: 'retain-on-failure',
    screenshot: 'only-on-failure',
  },
})
