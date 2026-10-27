import { http, HttpResponse } from "msw";
import { z } from "zod";

import type { CurrentUser } from "@/features/identity/api";
import { server } from "@/test/msw-server";

export const testUser: CurrentUser = {
  id: 1,
  username: "anna",
  email: "anna@example.com",
  email_verified_at: null,
};

/** Answers `GET /api/v1/user` as a signed-in user (default) or, with `null`, as a guest (401). */
export function mockSession(user: CurrentUser | null = testUser): void {
  server.use(
    http.get("/api/v1/user", () =>
      user === null
        ? HttpResponse.json({ message: "Unauthenticated." }, { status: 401 })
        : HttpResponse.json(user),
    ),
  );
}

export function csrfOk(): void {
  server.use(
    http.get(
      "/sanctum/csrf-cookie",
      () => new HttpResponse(null, { status: 204 }),
    ),
  );
}

/** The session starts as guest and becomes `anna` once `signIn()` is called (like the server cookie). */
export function guestUntilSignedIn(): { signIn: () => void } {
  let signedIn = false;
  server.use(
    http.get("/api/v1/user", () =>
      signedIn
        ? HttpResponse.json(testUser)
        : HttpResponse.json({ message: "Unauthenticated." }, { status: 401 }),
    ),
  );

  return {
    signIn: () => {
      signedIn = true;
    },
  };
}

const settingsChangesSchema = z.object({
  locale: z.enum(["de", "en"]).optional(),
  paypal_me_name: z.string().nullable().optional(),
});

export interface MockSettings {
  locale: "de" | "en";
  paypal_me_name: string | null;
}

/** Stateful `GET`/`PATCH /api/v1/settings`, like the server. Returns the live state. */
export function mockSettings(
  initial: MockSettings = { locale: "de", paypal_me_name: null },
): MockSettings {
  const state = { ...initial };
  server.use(
    http.get("/api/v1/settings", () => HttpResponse.json(state)),
    http.patch("/api/v1/settings", async ({ request }) => {
      const changes = settingsChangesSchema.parse(await request.json());
      state.locale = changes.locale ?? state.locale;
      if (changes.paypal_me_name !== undefined) {
        state.paypal_me_name =
          changes.paypal_me_name === "" ? null : changes.paypal_me_name;
      }

      return HttpResponse.json(state);
    }),
  );

  return state;
}

export function locationOf(router: {
  state: { location: { pathname: string; search: string } };
}): string {
  return `${router.state.location.pathname}${router.state.location.search}`;
}
