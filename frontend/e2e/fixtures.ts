import { test as base, type Page } from "@playwright/test";

import { makeFriends } from "./friends.ts";
import { linkIn, waitForMailText } from "./mailpit.ts";
import {
  csrfHeaders,
  newCredentials,
  password,
  signIn,
  type Credentials,
} from "./session.ts";
import { api } from "./origins.ts";

/** A second, isolated browser session: own cookies and storage, same device settings as the test's page. */
interface Session {
  readonly page: Page;
  readonly user: Credentials;
}

interface Fixtures {
  /** Creates a verified user through the API only (register, mail from Mailpit, open link). */
  readonly seedUser: () => Promise<Credentials>;
  /** Signs the page's browser context in as `user` through the API. Without argument it seeds a fresh verified user. */
  readonly loginAs: (user?: Credentials) => Promise<Credentials>;
  /** Opens another browser context (a second person) signed in as `user`. Without argument it seeds a fresh verified user. */
  readonly openSession: (user?: Credentials) => Promise<Session>;
  /** Makes two seeded users friends through the API only. */
  readonly makeFriends: (a: Credentials, b: Credentials) => Promise<void>;
}

export const test = base.extend<Fixtures>({
  seedUser: async ({ playwright, baseURL }, provide) => {
    const origin = baseURL ?? "";
    // Own context: the seeded user's session cookies must not leak into the test's browser.
    const seeder = await playwright.request.newContext({ baseURL: origin });

    await provide(async () => {
      const user = newCredentials();
      const headers = await csrfHeaders(seeder, origin);
      const registered = await seeder.post(api("/api/v1/auth/register"), {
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
      await signIn(page.context().request, origin, credentials);

      return credentials;
    });
  },

  openSession: async ({ browser, seedUser, baseURL }, provide) => {
    const origin = baseURL ?? "";
    const opened: Page[] = [];

    await provide(async (user) => {
      const credentials = user ?? (await seedUser());
      // The test runner applies the project's `use` options (device, locale) to this context as well.
      const context = await browser.newContext();
      await signIn(context.request, origin, credentials);
      const page = await context.newPage();
      opened.push(page);

      return { page, user: credentials };
    });

    for (const page of opened) {
      await page.context().close();
    }
  },

  makeFriends: async ({ playwright, baseURL }, provide) => {
    const origin = baseURL ?? "";

    await provide(async (a, b) => {
      await makeFriends({ playwright, origin }, a, b);
    });
  },
});

export { expect } from "@playwright/test";
