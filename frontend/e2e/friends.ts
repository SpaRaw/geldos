import type { PlaywrightWorkerArgs } from "@playwright/test";
import { z } from "zod";

import { csrfHeaders, signIn, type Credentials } from "./session.ts";
import { api } from "./origins.ts";

const linkSchema = z.object({ token: z.string() });
const sentSchema = z.object({ data: z.object({ id: z.number() }) });

/** Where the app under test runs: Playwright's worker handle plus the base URL. */
export interface Server {
  readonly playwright: PlaywrightWorkerArgs["playwright"];
  readonly origin: string;
}

/**
 * Makes two seeded users friends through the API only: `b` sends a request with `a`'s friend link,
 * `a` accepts it. Each side uses its own request context, so no browser session is touched.
 */
export async function makeFriends(
  { playwright, origin }: Server,
  a: Credentials,
  b: Credentials,
): Promise<void> {
  const owner = await playwright.request.newContext({ baseURL: origin });
  const visitor = await playwright.request.newContext({ baseURL: origin });

  try {
    await signIn(owner, origin, a);
    await signIn(visitor, origin, b);

    const link = await owner.get(api("/api/v1/friend-link"), {
      headers: await csrfHeaders(owner, origin),
    });
    if (!link.ok()) {
      throw new Error(`Friend link failed: ${String(link.status())}`);
    }
    const { token } = linkSchema.parse(await link.json());

    const sent = await visitor.post(api("/api/v1/friend-requests"), {
      headers: await csrfHeaders(visitor, origin),
      data: { token },
    });
    if (!sent.ok()) {
      throw new Error(`Friend request failed: ${String(sent.status())}`);
    }
    const { data } = sentSchema.parse(await sent.json());

    const accepted = await owner.post(
      api(`/api/v1/friend-requests/${String(data.id)}/accept`),
      { headers: await csrfHeaders(owner, origin) },
    );
    if (!accepted.ok()) {
      throw new Error(`Friend accept failed: ${String(accepted.status())}`);
    }
  } finally {
    await owner.dispose();
    await visitor.dispose();
  }
}
