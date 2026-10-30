import { http, HttpResponse } from "msw";
import { z } from "zod";

import type { CurrentUser } from "@/features/identity/api";
import { server } from "@/test/msw-server";

export const testUser: CurrentUser = {
  id: 1,
  username: "anna",
  email: "anna@example.com",
  email_verified_at: null,
  avatar_url: null,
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
  two_factor?: "totp" | "email" | null;
}

/** Stateful `GET`/`PATCH /api/v1/settings`, like the server. Returns the live state. */
export function mockSettings(
  initial: MockSettings = { locale: "de", paypal_me_name: null },
): MockSettings {
  const state = { two_factor: null, ...initial };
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

export const TWO_FACTOR_PASSWORD = "correct-password";
export const TWO_FACTOR_SECRET = "JBSWY3DPEHPK3PXP";
export const TWO_FACTOR_CODE = "123456";

const passwordBodySchema = z.object({ password: z.string() });
const codeBodySchema = z.object({ code: z.string() });

function invalid(field: string): Response {
  return HttpResponse.json(
    { message: "x", errors: { [field]: ["Ungültig."] } },
    { status: 422 },
  );
}

/** Stateful `/api/v1/two-factor/*` endpoints that update the `two_factor` field of `state`. */
export function mockTwoFactor(state: MockSettings): void {
  const setMethod = (method: MockSettings["two_factor"]): void => {
    Object.assign(state, { two_factor: method });
  };
  const noContent = (): Response => new HttpResponse(null, { status: 204 });
  server.use(
    http.post("/api/v1/two-factor/totp", async ({ request }) =>
      passwordBodySchema.parse(await request.json()).password ===
      TWO_FACTOR_PASSWORD
        ? HttpResponse.json({
            secret: TWO_FACTOR_SECRET,
            otpauth_url: `otpauth://totp/Geldos:anna@example.com?secret=${TWO_FACTOR_SECRET}&issuer=Geldos`,
          })
        : invalid("password"),
    ),
    http.post("/api/v1/two-factor/totp/confirm", async ({ request }) => {
      if (codeBodySchema.parse(await request.json()).code !== TWO_FACTOR_CODE) {
        return invalid("code");
      }
      setMethod("totp");

      return noContent();
    }),
    http.post("/api/v1/two-factor/email", async ({ request }) => {
      if (
        passwordBodySchema.parse(await request.json()).password !==
        TWO_FACTOR_PASSWORD
      ) {
        return invalid("password");
      }
      setMethod("email");

      return noContent();
    }),
    http.delete("/api/v1/two-factor", async ({ request }) => {
      if (
        passwordBodySchema.parse(await request.json()).password !==
        TWO_FACTOR_PASSWORD
      ) {
        return invalid("password");
      }
      setMethod(null);

      return noContent();
    }),
  );
}

export function locationOf(router: {
  state: { location: { pathname: string; search: string } };
}): string {
  return `${router.state.location.pathname}${router.state.location.search}`;
}
