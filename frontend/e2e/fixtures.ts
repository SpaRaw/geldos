import { test as base, type APIRequestContext } from "@playwright/test";

import { linkIn, waitForMailText } from "./mailpit.ts";
import { newCredentials, password, type Credentials } from "./session.ts";

/** Sanctum SPA auth: prime the XSRF cookie, then echo it as header on state-changing calls. */
async function csrfHeaders(
  request: APIRequestContext,
  origin: string,
): Promise<Record<string, string>> {
  await request.get("/sanctum/csrf-cookie");
  const { cookies } = await request.storageState();
  const token = cookies.find((cookie) => cookie.name === "XSRF-TOKEN")?.value;

  return {
    Accept: "application/json",
    Origin: origin,
    Referer: `${origin}/`,
    "X-XSRF-TOKEN": decodeURIComponent(token ?? ""),
  };
}

interface Fixtures {
  /** Creates a verified user through the API only (register, mail from Mailpit, open link). */
  readonly seedUser: () => Promise<Credentials>;
  /** Signs the page's browser context in as `user` through the API. Without argument it seeds a fresh verified user. */
  readonly loginAs: (user?: Credentials) => Promise<Credentials>;
}

export const test = base.extend<Fixtures>({
  seedUser: async ({ playwright, baseURL }, provide) => {
    const origin = baseURL ?? "";
    // Own context: the seeded user's session cookies must not leak into the test's browser.
    const seeder = await playwright.request.newContext({ baseURL: origin });

    await provide(async () => {
      const user = newCredentials();
      const headers = await csrfHeaders(seeder, origin);
      const registered = await seeder.post("/api/v1/auth/register", {
        headers,
        data: {
          username: user.username,
          email: user.email,
          password,
          password_confirmation: password,
        },
      });
      if (!registered.ok()) {
        throw new Error(`Seeding failed: ${String(registered.status())}`);
      }

      const text = await waitForMailText(seeder, user.email);
      await seeder.get(linkIn(text, "verify-email"));

      return user;
    });

    await seeder.dispose();
  },

  loginAs: async ({ page, seedUser, baseURL }, provide) => {
    const origin = baseURL ?? "";

    await provide(async (user) => {
      const credentials = user ?? (await seedUser());
      const request = page.context().request;
      const headers = await csrfHeaders(request, origin);
      const response = await request.post("/api/v1/auth/login", {
        headers,
        data: { email: credentials.email, password },
      });
      if (!response.ok()) {
        throw new Error(`Login failed: ${String(response.status())}`);
      }

      return credentials;
    });
  },
});

export { expect } from "@playwright/test";
