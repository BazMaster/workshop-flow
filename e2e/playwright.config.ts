import { defineConfig, devices } from '@playwright/test'

const viewport = { width: 1440, height: 900 }

/** The project must be running: docker compose up --build --wait */
export default defineConfig({
  testDir: 'tests',
  // The scenarios share one database, and demo sign-in is limited per minute.
  workers: 1,
  forbidOnly: !!process.env.CI,
  reporter: 'list',
  use: {
    baseURL: process.env.WORKSHOP_URL ?? 'http://localhost:8150',
    // Recording makes WebKit on Windows so slow that scenarios time out. Add --trace=on to get one locally.
    trace: process.env.CI ? 'retain-on-failure' : 'off',
    screenshot: 'only-on-failure',
  },
  projects: [
    { name: 'chromium', use: { ...devices['Desktop Chrome'], viewport } },
    { name: 'firefox', use: { ...devices['Desktop Firefox'], viewport } },
    { name: 'webkit', use: { ...devices['Desktop Safari'], viewport } },
  ],
})
