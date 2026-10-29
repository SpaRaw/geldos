import { screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { delay, http, HttpResponse } from "msw";

import { server } from "@/test/msw-server";
import { renderRoute } from "@/test/render";
import { csrfOk, guestUntilSignedIn, mockSession } from "@/test/session";

async function loginUntilChallenge(method: "totp" | "email"): Promise<void> {
  server.use(
    http.post("/api/v1/auth/login", () =>
      HttpResponse.json({ two_factor: method }),
    ),
  );
  renderRoute("/login");
  await userEvent.type(
    await screen.findByLabelText("E-Mail-Adresse"),
    "anna@example.com",
  );
  await userEvent.type(screen.getByLabelText("Passwort"), "secret-password");
  await userEvent.click(screen.getByRole("button", { name: "Anmelden" }));
}

describe("two-factor login challenge", () => {
  it("shows a one-time-code field after a totp login and finishes the login", async () => {
    const session = guestUntilSignedIn();
    csrfOk();
    let body: unknown = null;
    server.use(
      http.post("/api/v1/auth/two-factor-challenge", async ({ request }) => {
        body = await request.json();
        session.signIn();

        return new HttpResponse(null, { status: 204 });
      }),
    );
    await loginUntilChallenge("totp");

    const field = await screen.findByLabelText("Bestätigungscode");

    expect(field).toHaveAttribute("inputmode", "numeric");
    expect(field).toHaveAttribute("autocomplete", "one-time-code");
    expect(
      screen.queryByRole("button", { name: "Code erneut senden" }),
    ).not.toBeInTheDocument();

    await userEvent.type(field, "123456");
    await userEvent.click(screen.getByRole("button", { name: "Bestätigen" }));

    expect(
      await screen.findByRole("heading", { level: 1, name: "Übersicht" }),
    ).toBeInTheDocument();
    expect(body).toStrictEqual({ code: "123456" });
  });

  it("offers a resend for the email method", async () => {
    csrfOk();
    mockSession(null);
    let resent = 0;
    server.use(
      http.post("/api/v1/auth/two-factor-challenge/resend", () => {
        resent += 1;

        return new HttpResponse(null, { status: 204 });
      }),
    );
    await loginUntilChallenge("email");

    await userEvent.click(
      await screen.findByRole("button", { name: "Code erneut senden" }),
    );

    await waitFor(() => {
      expect(resent).toBe(1);
    });

    expect(await screen.findByText("Neuer Code gesendet.")).toBeInTheDocument();
  });

  it("disables the resend while it is in flight", async () => {
    csrfOk();
    mockSession(null);
    let resent = 0;
    server.use(
      http.post("/api/v1/auth/two-factor-challenge/resend", async () => {
        resent += 1;
        await delay("infinite");
      }),
    );
    await loginUntilChallenge("email");

    const resend = await screen.findByRole("button", {
      name: "Code erneut senden",
    });
    await userEvent.click(resend);

    await waitFor(() => {
      expect(resend).toBeDisabled();
    });

    expect(resend).toHaveAttribute("aria-busy", "true");
    expect(within(resend).getByTestId("button-spinner")).toBeInTheDocument();

    await userEvent.click(resend);

    expect(resent).toBe(1);
  });

  it("shows a spinner on the submit button while verifying", async () => {
    csrfOk();
    mockSession(null);
    server.use(
      http.post("/api/v1/auth/two-factor-challenge", async () => {
        await delay("infinite");
      }),
    );
    await loginUntilChallenge("totp");

    await userEvent.type(
      await screen.findByLabelText("Bestätigungscode"),
      "123456",
    );
    await userEvent.click(screen.getByRole("button", { name: "Bestätigen" }));

    const submit = screen.getByRole("button", { name: "Bestätigen" });

    expect(submit).toHaveAttribute("aria-busy", "true");
    expect(within(submit).getByTestId("button-spinner")).toBeInTheDocument();
  });

  it("shows a wrong code on the field and keeps the input", async () => {
    csrfOk();
    mockSession(null);
    server.use(
      http.post("/api/v1/auth/two-factor-challenge", () =>
        HttpResponse.json(
          { message: "x", errors: { code: ["Code ungültig."] } },
          { status: 422 },
        ),
      ),
    );
    await loginUntilChallenge("totp");

    await userEvent.type(
      await screen.findByLabelText("Bestätigungscode"),
      "000000",
    );
    await userEvent.click(screen.getByRole("button", { name: "Bestätigen" }));

    expect(await screen.findByText("Code ungültig.")).toBeInTheDocument();
    expect(screen.getByLabelText("Bestätigungscode")).toHaveValue("000000");
  });

  it("rejects a malformed code without calling the server", async () => {
    csrfOk();
    mockSession(null);
    await loginUntilChallenge("totp");

    await userEvent.type(
      await screen.findByLabelText("Bestätigungscode"),
      "12",
    );
    await userEvent.click(screen.getByRole("button", { name: "Bestätigen" }));

    expect(
      await screen.findByText("Gib den 6-stelligen Code ein."),
    ).toBeInTheDocument();
  });

  it("tells the user to wait after a 429", async () => {
    csrfOk();
    mockSession(null);
    server.use(
      http.post("/api/v1/auth/two-factor-challenge", () =>
        HttpResponse.json(
          { message: "Too Many Attempts." },
          { status: 429, headers: { "Retry-After": "30" } },
        ),
      ),
    );
    await loginUntilChallenge("totp");

    await userEvent.type(
      await screen.findByLabelText("Bestätigungscode"),
      "123456",
    );
    await userEvent.click(screen.getByRole("button", { name: "Bestätigen" }));

    expect(await screen.findByRole("alert")).toHaveTextContent(/30/u);
  });

  it("goes back to the credentials form", async () => {
    csrfOk();
    mockSession(null);
    await loginUntilChallenge("totp");

    await userEvent.click(
      await screen.findByRole("button", { name: "Zurück zur Anmeldung" }),
    );

    expect(await screen.findByLabelText("Passwort")).toBeInTheDocument();
  });
});
