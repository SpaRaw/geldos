import { screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { http, HttpResponse } from "msw";

import { main, mockList } from "@/test/accounts";
import { server } from "@/test/msw-server";
import { renderRoute } from "@/test/render";
import { csrfOk, locationOf, mockSession, testUser } from "@/test/session";

describe("verification banner", () => {
  it("shows for an unverified user and resends", async () => {
    mockSession();
    let calls = 0;
    server.use(
      http.post("/api/v1/auth/verification-notification", () => {
        calls += 1;

        return new HttpResponse(null, { status: 202 });
      }),
    );
    renderRoute("/accounts");

    await userEvent.click(
      await screen.findByRole("button", { name: "Link erneut senden" }),
    );

    expect(await screen.findByText("Bestätigungslink gesendet.")).toBeVisible();
    expect(calls).toBe(1);
  });

  it("shows a wait message on 429", async () => {
    mockSession();
    // The dashboard at "/" loads the accounts; an unmocked load would add a second alert.
    mockList([main]);
    server.use(
      http.get("/api/v1/savings-goals", () => HttpResponse.json({ data: [] })),
      http.post(
        "/api/v1/auth/verification-notification",
        () =>
          new HttpResponse(null, {
            status: 429,
            headers: { "Retry-After": "42" },
          }),
      ),
    );
    renderRoute("/");

    await userEvent.click(
      await screen.findByRole("button", { name: "Link erneut senden" }),
    );

    expect(await screen.findByRole("alert")).toHaveTextContent("42 Sekunden");
  });

  it("is hidden for a verified user", async () => {
    mockSession({ ...testUser, email_verified_at: "2026-01-01T00:00:00Z" });
    renderRoute("/");

    await screen.findByRole("heading", { level: 1, name: "Übersicht" });

    expect(
      screen.queryByRole("button", { name: "Link erneut senden" }),
    ).not.toBeInTheDocument();
  });

  it("toasts once for ?verified=1 and drops the parameter", async () => {
    mockSession({ ...testUser, email_verified_at: "2026-01-01T00:00:00Z" });
    const { router } = renderRoute("/?verified=1");

    expect(await screen.findByText("E-Mail-Adresse bestätigt.")).toBeVisible();
    expect(screen.getAllByText("E-Mail-Adresse bestätigt.")).toHaveLength(1);
    expect(locationOf(router)).toBe("/");
  });
});

describe("forgot password page", () => {
  it("shows the same message and links from login", async () => {
    mockSession(null);
    csrfOk();
    let body: unknown = null;
    server.use(
      http.post("/api/v1/auth/forgot-password", async ({ request }) => {
        body = await request.json();

        return HttpResponse.json({ message: "x" }, { status: 202 });
      }),
    );
    renderRoute("/login");

    await userEvent.click(
      await screen.findByRole("link", { name: "Passwort vergessen?" }),
    );
    await userEvent.type(
      await screen.findByLabelText("E-Mail-Adresse"),
      "nobody@example.com",
    );
    await userEvent.click(screen.getByRole("button", { name: "Link senden" }));

    expect(await screen.findByRole("status")).toHaveTextContent(
      "Falls ein Konto mit dieser E-Mail-Adresse existiert",
    );
    expect(body).toStrictEqual({ email: "nobody@example.com" });
  });

  it("validates the email client-side", async () => {
    mockSession(null);
    renderRoute("/forgot-password");

    await userEvent.click(
      await screen.findByRole("button", { name: "Link senden" }),
    );

    expect(
      await screen.findByText("Bitte eine E-Mail-Adresse eingeben."),
    ).toBeVisible();
  });
});

describe("reset password page", () => {
  async function fill(): Promise<void> {
    await userEvent.type(
      await screen.findByLabelText("Passwort"),
      "new-password-1",
    );
    await userEvent.type(
      screen.getByLabelText("Passwort wiederholen"),
      "new-password-1",
    );
    await userEvent.click(
      screen.getByRole("button", { name: "Passwort speichern" }),
    );
  }

  it("resets and goes to /login with a toast", async () => {
    mockSession(null);
    csrfOk();
    let body: unknown = null;
    server.use(
      http.post("/api/v1/auth/reset-password", async ({ request }) => {
        body = await request.json();

        return new HttpResponse(null, { status: 204 });
      }),
    );
    const { router } = renderRoute("/reset-password?token=abc&email=a@b.de");

    await fill();

    expect(
      await screen.findByText("Passwort geändert. Bitte melde dich an."),
    ).toBeVisible();
    expect(locationOf(router)).toBe("/login");
    expect(body).toStrictEqual({
      token: "abc",
      email: "a@b.de",
      password: "new-password-1",
      password_confirmation: "new-password-1",
    });
  });

  it("shows server field errors on 422", async () => {
    mockSession(null);
    csrfOk();
    server.use(
      http.post("/api/v1/auth/reset-password", () =>
        HttpResponse.json(
          { message: "x", errors: { password: ["Zu schwach."] } },
          { status: 422 },
        ),
      ),
    );
    const { router } = renderRoute("/reset-password?token=abc&email=a@b.de");

    await fill();

    expect(await screen.findByText("Zu schwach.")).toBeVisible();
    expect(locationOf(router)).toContain("/reset-password");
  });

  it("explains a link without token", async () => {
    mockSession(null);
    renderRoute("/reset-password");

    expect(
      await screen.findByText("Dieser Link ist ungültig oder unvollständig."),
    ).toBeVisible();
    expect(
      screen.getByRole("link", { name: "Neuen Link anfordern" }),
    ).toHaveAttribute("href", "/forgot-password");
  });
});
