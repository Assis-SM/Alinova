import { defineConfig, devices } from "@playwright/test";

/**
 * Port 3100, not 3000: the harness may already be serving something else on
 * 3000, and a test that silently talks to a foreign app proves nothing.
 *
 * `reuseExistingServer` keeps a manually started server in play; otherwise
 * Playwright boots the production build itself.
 */
const PORT = Number(process.env.E2E_PORT ?? 3100);

export default defineConfig({
  testDir: "./e2e",
  fullyParallel: false,
  retries: 0,
  workers: 1,
  reporter: [["list"]],
  use: {
    baseURL: process.env.E2E_BASE_URL ?? `http://localhost:${PORT}`,
    trace: "retain-on-failure",
  },
  projects: [{ name: "chromium", use: { ...devices["Desktop Chrome"] } }],
  webServer: {
    command: "npm run start",
    url: `http://localhost:${PORT}/pt-BR/entrar`,
    reuseExistingServer: true,
    timeout: 120_000,
    env: { PORT: String(PORT) },
  },
});
