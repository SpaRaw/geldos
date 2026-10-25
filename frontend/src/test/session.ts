import { http, HttpResponse } from "msw";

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

export function locationOf(router: {
  state: { location: { pathname: string; search: string } };
}): string {
  return `${router.state.location.pathname}${router.state.location.search}`;
}
