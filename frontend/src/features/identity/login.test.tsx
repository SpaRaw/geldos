import { screen, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { delay, http, HttpResponse } from "msw";

import { server } from "@/test/msw-server";
import { renderRoute } from "@/test/render";
import {
  csrfOk,
  guestUntilSignedIn,
  locationOf,
  mockSession,
} from "@/test/session";

describe("login page", () => {
  async function fillAndSubmit(): Promise<void> {
    await userEvent.type(
      await screen.findByLabelText("E-Mail-Adresse"),
      "anna@example.com",
    );
    await userEvent.type(screen.getByLabelText("Passwort"), "secret-password");
    await userEvent.click(screen.getByRole("button", { name: "Anmelden" }));
  }

  it("logs in and lands on /", async () => {
    const session = guestUntilSignedIn();
    csrfOk();
    let body: unknown = null;
    server.use(
      http.post("/api/v1/auth/login", async ({ request }) => {
        body = await request.json();
        session.signIn();

        return new HttpResponse(null, { status: 204 });
      }),
    );
    const { router } = renderRoute("/login");

    await fillAndSubmit();

    expect(
      await screen.findByRole("heading", { level: 1, name: "Übersicht" }),
    ).toBeInTheDocument();
    expect(locationOf(router)).toBe("/");
    expect(body).toStrictEqual({
      email: "anna@example.com",
      password: "secret-password",
      remember: false,
    });
  });

  it("sends remember when the box is ticked", async () => {
    const session = guestUntilSignedIn();
    csrfOk();
    let body: unknown = null;
    server.use(
      http.post("/api/v1/auth/login", async ({ request }) => {
        body = await request.json();
        session.signIn();

        return new HttpResponse(null, { status: 204 });
      }),
    );
    renderRoute("/login");

    await userEvent.click(await screen.findByLabelText("Angemeldet bleiben"));
    await fillAndSubmit();
    await screen.findByRole("heading", { level: 1, name: "Übersicht" });

    expect(body).toMatchObject({ remember: true });
  });

  it("goes to next after login when it is a same-origin path", async () => {
    const session = guestUntilSignedIn();
    csrfOk();
    server.use(
      http.post("/api/v1/auth/login", () => {
        session.signIn();

        return new HttpResponse(null, { status: 204 });
      }),
    );
    const { router } = renderRoute("/login?next=%2Faccounts");

    await fillAndSubmit();

    expect(
      await screen.findByRole("heading", { level: 1, name: "Konten" }),
    ).toBeInTheDocument();
    expect(locationOf(router)).toBe("/accounts");
  });

  it.each(["//evil.com", "https://evil.com", "/\\evil.com"])(
    "ignores the open redirect target %s after login",
    async (evil) => {
      const session = guestUntilSignedIn();
      csrfOk();
      server.use(
        http.post("/api/v1/auth/login", () => {
          session.signIn();

          return new HttpResponse(null, { status: 204 });
        }),
      );
      const { router } = renderRoute(`/login?next=${encodeURIComponent(evil)}`);

      await fillAndSubmit();

      expect(
        await screen.findByRole("heading", { level: 1, name: "Übersicht" }),
      ).toBeInTheDocument();
      expect(locationOf(router)).toBe("/");
    },
  );

  it("shows a spinner on the submit button while logging in", async () => {
    mockSession(null);
    csrfOk();
    server.use(
      http.post("/api/v1/auth/login", async () => {
        await delay("infinite");
      }),
    );
    renderRoute("/login");

    await fillAndSubmit();

    const submit = screen.getByRole("button", { name: "Anmelden" });

    expect(submit).toHaveAttribute("aria-busy", "true");
    expect(within(submit).getByTestId("button-spinner")).toBeInTheDocument();
  });

  it("shows client validation messages without calling the server", async () => {
    mockSession(null);
    renderRoute("/login");

    await userEvent.click(
      await screen.findByRole("button", { name: "Anmelden" }),
    );

    expect(
      await screen.findByText("Bitte eine E-Mail-Adresse eingeben."),
    ).toBeInTheDocument();
    expect(
      screen.getByText("Bitte ein Passwort eingeben."),
    ).toBeInTheDocument();
  });

  it("shows server field errors from a 422", async () => {
    mockSession(null);
    csrfOk();
    server.use(
      http.post("/api/v1/auth/login", () =>
        HttpResponse.json(
          {
            message: "x",
            errors: { email: ["Diese Zugangsdaten sind ungültig."] },
          },
          { status: 422 },
        ),
      ),
    );
    renderRoute("/login");

    await fillAndSubmit();

    expect(
      await screen.findByText("Diese Zugangsdaten sind ungültig."),
    ).toBeInTheDocument();
    expect(screen.getByLabelText("E-Mail-Adresse")).toHaveAttribute(
      "aria-invalid",
      "true",
    );
  });

  it("tells the user how long to wait after a 429", async () => {
    mockSession(null);
    csrfOk();
    server.use(
      http.post("/api/v1/auth/login", () =>
        HttpResponse.json(
          { message: "Too Many Attempts." },
          { status: 429, headers: { "Retry-After": "42" } },
        ),
      ),
    );
    renderRoute("/login");

    await fillAndSubmit();

    expect(
      await screen.findByText(
        "Zu viele Versuche. Bitte in 42 Sekunden erneut versuchen.",
      ),
    ).toBeInTheDocument();
  });

  it("shows a generic wait message when a 429 has no Retry-After", async () => {
    mockSession(null);
    csrfOk();
    server.use(
      http.post("/api/v1/auth/login", () =>
        HttpResponse.json({ message: "Too Many Attempts." }, { status: 429 }),
      ),
    );
    renderRoute("/login");

    await fillAndSubmit();

    expect(
      await screen.findByText(
        "Zu viele Versuche. Bitte kurz warten und erneut versuchen.",
      ),
    ).toBeInTheDocument();
  });

  it("tells the user two-factor login is not available yet and stays on the page", async () => {
    mockSession(null);
    csrfOk();
    server.use(
      http.post("/api/v1/auth/login", () =>
        HttpResponse.json({ two_factor: "totp" }),
      ),
    );
    const { router } = renderRoute("/login");

    await fillAndSubmit();

    expect(
      await screen.findByText(
        "Die Zwei-Faktor-Anmeldung wird hier noch nicht unterstützt.",
      ),
    ).toBeInTheDocument();
    expect(locationOf(router)).toBe("/login");
  });

  it("is translated to English", async () => {
    mockSession(null);
    const { i18n } = await import("@/i18n");
    await i18n.changeLanguage("en");
    renderRoute("/login");

    expect(
      await screen.findByRole("heading", { level: 1, name: "Log in" }),
    ).toBeInTheDocument();
    expect(screen.getByLabelText("Email address")).toBeInTheDocument();
  });

  it("links to the register page and keeps next", async () => {
    mockSession(null);
    renderRoute("/login?next=%2Faccounts");

    expect(
      await screen.findByRole("link", {
        name: "Noch kein Konto? Registrieren",
      }),
    ).toHaveAttribute("href", "/register?next=%2Faccounts");
  });
});
