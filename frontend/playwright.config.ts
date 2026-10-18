import { defineConfig, devices } from "@playwright/test";

const port = Number(process.env["E2E_PORT"] ?? "8100");
const baseURL = `http://localhost:${String(port)}`;
const isCi = process.env["CI"] !== undefined;

/** E2E runs against the real Laravel app serving the production SPA build. Start via `./task e2e` (it runs the server). */
export default defineConfig({
  testDir: "./e2e",
  fullyParallel: true,
  forbidOnly: isCi,
  retries: 0,
  reporter: isCi ? [["github"], ["html", { open: "never" }]] : [["line"]],
  use: {
    baseURL,
    locale: "de-DE",
    trace: "retain-on-failure",
    screenshot: "only-on-failure",
  },
  projects: [
    { name: "mobile", use: { ...devices["Pixel 7"] } },
    { name: "desktop", use: { ...devices["Desktop Chrome"] } },
  ],
});
