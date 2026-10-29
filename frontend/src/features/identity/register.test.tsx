import { screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { delay, http, HttpResponse } from "msw";

import { currentUserKey } from "@/features/identity/queries";
import { server } from "@/test/msw-server";
import { renderRoute } from "@/test/render";
import {
  csrfOk,
  guestUntilSignedIn,
  locationOf,
  mockSession,
  testUser,
} from "@/test/session";

describe("register page", () => {
  async function fillAndSubmit(
    overrides: { confirmation?: string; password?: string } = {},
  ): Promise<void> {
    await userEvent.type(await screen.findByLabelText("Benutzername"), "anna");
    await userEvent.type(
      screen.getByLabelText("E-Mail-Adresse"),
      "anna@example.com",
    );
    await userEvent.type(
      screen.getByLabelText("Passwort", { exact: true }),
      overrides.password ?? "secret-password",
    );
    await userEvent.type(
      screen.getByLabelText("Passwort wiederholen"),
      overrides.confirmation ?? "secret-password",
    );
    await userEvent.click(screen.getByRole("button", { name: "Registrieren" }));
  }

  it("registers and lands on /", async () => {
    const session = guestUntilSignedIn();
    csrfOk();
    let body: unknown = null;
    server.use(
      http.post("/api/v1/auth/register", async ({ request }) => {
        body = await request.json();
        session.signIn();

        return HttpResponse.json(testUser, { status: 201 });
      }),
    );
    const { router } = renderRoute("/register");

    await fillAndSubmit();

    expect(
      await screen.findByRole("heading", { level: 1, name: "Übersicht" }),
    ).toBeInTheDocument();
    expect(locationOf(router)).toBe("/");
    expect(body).toStrictEqual({
      username: "anna",
      email: "anna@example.com",
      password: "secret-password",
      password_confirmation: "secret-password",
    });
  });

  it("validates like the backend before sending", async () => {
    mockSession(null);
    renderRoute("/register");

    await userEvent.type(await screen.findByLabelText("Benutzername"), "a b");
    await userEvent.type(screen.getByLabelText("E-Mail-Adresse"), "nope");
    await userEvent.type(
      screen.getByLabelText("Passwort", { exact: true }),
      "short",
    );
    await userEvent.type(
      screen.getByLabelText("Passwort wiederholen"),
      "other",
    );
    await userEvent.click(screen.getByRole("button", { name: "Registrieren" }));

    expect(
      await screen.findByText(
        "Erlaubt sind Buchstaben, Ziffern, Punkt, Unterstrich und Bindestrich.",
      ),
    ).toBeInTheDocument();
    expect(
      screen.getByText("Bitte eine gültige E-Mail-Adresse eingeben."),
    ).toBeInTheDocument();
    expect(
      screen.getByText("Das Passwort braucht mindestens 10 Zeichen."),
    ).toBeInTheDocument();
    expect(
      screen.getByText("Die Passwörter stimmen nicht überein."),
    ).toBeInTheDocument();
  });

  it("accepts a unicode email address", async () => {
    const session = guestUntilSignedIn();
    csrfOk();
    server.use(
      http.post("/api/v1/auth/register", () => {
        session.signIn();

        return HttpResponse.json(testUser, { status: 201 });
      }),
    );
    renderRoute("/register");

    await userEvent.type(await screen.findByLabelText("Benutzername"), "anna");
    await userEvent.type(
      screen.getByLabelText("E-Mail-Adresse"),
      "jörg@beispiel.de",
    );
    await userEvent.type(
      screen.getByLabelText("Passwort", { exact: true }),
      "secret-password",
    );
    await userEvent.type(
      screen.getByLabelText("Passwort wiederholen"),
      "secret-password",
    );
    await userEvent.click(screen.getByRole("button", { name: "Registrieren" }));

    expect(
      await screen.findByRole("heading", { level: 1, name: "Übersicht" }),
    ).toBeInTheDocument();
  });

  it("shows server field errors from a 422", async () => {
    mockSession(null);
    csrfOk();
    server.use(
      http.post("/api/v1/auth/register", () =>
        HttpResponse.json(
          {
            message: "x",
            errors: {
              username: ["Benutzername ist vergeben."],
              email: ["E-Mail ist vergeben."],
            },
          },
          { status: 422 },
        ),
      ),
    );
    renderRoute("/register");

    await fillAndSubmit();

    expect(
      await screen.findByText("Benutzername ist vergeben."),
    ).toBeInTheDocument();
    expect(screen.getByText("E-Mail ist vergeben.")).toBeInTheDocument();
  });

  it("marks the username and email fields invalid with the 'already taken' text of the server", async () => {
    mockSession(null);
    csrfOk();
    server.use(
      http.post("/api/v1/auth/register", () =>
        HttpResponse.json(
          {
            message: "Benutzername ist bereits vergeben.",
            errors: {
              username: ["Benutzername ist bereits vergeben."],
              email: ["E-Mail-Adresse ist bereits vergeben."],
            },
          },
          { status: 422 },
        ),
      ),
    );
    renderRoute("/register");

    await fillAndSubmit();

    const username = await screen.findByLabelText("Benutzername");
    const email = screen.getByLabelText("E-Mail-Adresse");

    await waitFor(() => {
      expect(username).toBeInvalid();
    });

    expect(username).toHaveAccessibleDescription(
      "Benutzername ist bereits vergeben.",
    );
    expect(email).toBeInvalid();
    expect(email).toHaveAccessibleDescription(
      "E-Mail-Adresse ist bereits vergeben.",
    );
  });

  it("tells the user to wait after a 429", async () => {
    mockSession(null);
    csrfOk();
    server.use(
      http.post("/api/v1/auth/register", () =>
        HttpResponse.json(
          { message: "Too Many Attempts." },
          { status: 429, headers: { "Retry-After": "30" } },
        ),
      ),
    );
    renderRoute("/register");

    await fillAndSubmit();

    expect(
      await screen.findByText(
        "Zu viele Versuche. Bitte in 30 Sekunden erneut versuchen.",
      ),
    ).toBeInTheDocument();
  });

  it("shows a toast for other failures", async () => {
    mockSession(null);
    csrfOk();
    server.use(
      http.post(
        "/api/v1/auth/register",
        () => new HttpResponse(null, { status: 500 }),
      ),
    );
    renderRoute("/register");

    await fillAndSubmit();

    expect(
      await screen.findByText(
        "Etwas ist schiefgelaufen. Bitte später erneut versuchen.",
      ),
    ).toBeInTheDocument();
  });

  it("links to the login page", async () => {
    mockSession(null);
    renderRoute("/register");

    expect(
      await screen.findByRole("link", { name: "Schon ein Konto? Anmelden" }),
    ).toHaveAttribute("href", "/login");
  });

  it("shows a spinner on the submit button while registering", async () => {
    mockSession(null);
    csrfOk();
    server.use(
      http.post("/api/v1/auth/register", async () => {
        await delay("infinite");
      }),
    );
    renderRoute("/register");

    await fillAndSubmit();

    const submit = screen.getByRole("button", { name: "Registrieren" });

    expect(submit).toHaveAttribute("aria-busy", "true");
    expect(within(submit).getByTestId("button-spinner")).toBeInTheDocument();
  });
});

/** Opens the profile sheet and returns its logout button. */
async function openProfileLogout(): Promise<HTMLElement> {
  await userEvent.click(
    await screen.findByRole("button", { name: "Profil öffnen" }),
  );

  return within(await screen.findByRole("dialog")).getByRole("button", {
    name: "Abmelden",
  });
}

describe("logout", () => {
  it("posts logout, clears the query cache and goes to /login", async () => {
    let loggedOut = false;
    server.use(
      http.get("/api/v1/user", () =>
        loggedOut
          ? HttpResponse.json({ message: "Unauthenticated." }, { status: 401 })
          : HttpResponse.json(testUser),
      ),
      http.post("/api/v1/auth/logout", () => {
        loggedOut = true;

        return new HttpResponse(null, { status: 204 });
      }),
    );
    const { router, queryClient } = renderRoute("/");
    await screen.findByRole("heading", { level: 1, name: "Übersicht" });
    queryClient.setQueryData(["accounts"], [{ id: 1 }]);

    await userEvent.click(await openProfileLogout());

    expect(
      await screen.findByRole("heading", { level: 1, name: "Anmelden" }),
    ).toBeInTheDocument();
    expect(locationOf(router)).toBe("/login");
    expect(queryClient.getQueryData(["accounts"])).toBeUndefined();

    await waitFor(() => {
      expect(queryClient.getQueryData(currentUserKey)).toBeNull();
    });
  });

  it("shows a spinner on the logout button while logging out", async () => {
    server.use(
      http.post("/api/v1/auth/logout", async () => {
        await delay("infinite");
      }),
    );
    renderRoute("/");
    await screen.findByRole("heading", { level: 1, name: "Übersicht" });
    const logout = await openProfileLogout();

    await userEvent.click(logout);

    expect(logout).toHaveAttribute("aria-busy", "true");
    expect(within(logout).getByTestId("button-spinner")).toBeInTheDocument();
  });

  it("keeps the session and shows a toast when logout fails", async () => {
    server.use(
      http.post(
        "/api/v1/auth/logout",
        () => new HttpResponse(null, { status: 500 }),
      ),
    );
    const { router } = renderRoute("/");
    await screen.findByRole("heading", { level: 1, name: "Übersicht" });

    await userEvent.click(await openProfileLogout());

    expect(
      await screen.findByText(
        "Etwas ist schiefgelaufen. Bitte später erneut versuchen.",
      ),
    ).toBeInTheDocument();
    expect(locationOf(router)).toBe("/");
  });
});
