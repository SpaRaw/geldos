import { screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { http, HttpResponse } from "msw";

import { settingsKey } from "@/features/settings/queries";
import { i18n } from "@/i18n";
import { server } from "@/test/msw-server";
import { renderRoute } from "@/test/render";
import {
  csrfOk,
  guestUntilSignedIn,
  locationOf,
  mockSession,
  mockSettings,
} from "@/test/session";

async function openProfile(): Promise<void> {
  await userEvent.click(
    await screen.findByRole("button", { name: "Profil öffnen" }),
  );
  await screen.findByRole("dialog", { name: "Profil" });
}

function recordPatches(): unknown[] {
  const bodies: unknown[] = [];
  server.use(
    http.patch("/api/v1/settings", async ({ request }) => {
      const body: unknown = await request.json();
      bodies.push(body);

      return HttpResponse.json({
        locale: "en",
        paypal_me_name: null,
        two_factor: null,
      });
    }),
  );

  return bodies;
}

describe("profile sheet settings", () => {
  it("saves the language, switches the UI at once and stores it on the server", async () => {
    const state = mockSettings();
    renderRoute("/");
    await openProfile();

    await userEvent.click(screen.getByRole("button", { name: "English" }));

    expect(
      await screen.findByRole("dialog", { name: "Profile" }),
    ).toBeInTheDocument();
    expect(i18n.language).toBe("en");

    await waitFor(() => {
      expect(state.locale).toBe("en");
    });
  });

  it("saves the PayPal.me name and previews the link", async () => {
    const state = mockSettings();
    renderRoute("/");
    await openProfile();

    await userEvent.type(
      await screen.findByLabelText("PayPal.me-Name"),
      "anna99",
    );

    expect(screen.getByText("Link: paypal.me/anna99")).toBeInTheDocument();

    await userEvent.click(screen.getByRole("button", { name: "Speichern" }));

    expect(
      await screen.findByText("Einstellungen gespeichert."),
    ).toBeInTheDocument();
    expect(state.paypal_me_name).toBe("anna99");
  });

  it("shows the stored name and clears it when the field is emptied", async () => {
    const state = mockSettings({ locale: "de", paypal_me_name: "anna99" });
    renderRoute("/");
    await openProfile();

    const field = await screen.findByLabelText("PayPal.me-Name");

    expect(field).toHaveValue("anna99");

    await userEvent.clear(field);

    expect(screen.queryByText(/paypal\.me\//u)).not.toBeInTheDocument();

    await userEvent.click(screen.getByRole("button", { name: "Speichern" }));

    await screen.findByText("Einstellungen gespeichert.");

    expect(state.paypal_me_name).toBeNull();
  });

  it("rejects an invalid name in the form without calling the server", async () => {
    const bodies = recordPatches();
    renderRoute("/");
    await openProfile();

    await userEvent.type(
      await screen.findByLabelText("PayPal.me-Name"),
      "no/way",
    );
    await userEvent.click(screen.getByRole("button", { name: "Speichern" }));

    expect(
      await screen.findByText("1 bis 20 Buchstaben oder Ziffern verwenden."),
    ).toBeInTheDocument();
    expect(screen.queryByText(/paypal\.me\//u)).not.toBeInTheDocument();
    expect(bodies).toHaveLength(0);
  });

  it("shows a server 422 on the field and keeps the input", async () => {
    server.use(
      http.patch("/api/v1/settings", () =>
        HttpResponse.json(
          { message: "x", errors: { paypal_me_name: ["Name vergeben."] } },
          { status: 422 },
        ),
      ),
    );
    renderRoute("/");
    await openProfile();

    await userEvent.type(
      await screen.findByLabelText("PayPal.me-Name"),
      "taken",
    );
    await userEvent.click(screen.getByRole("button", { name: "Speichern" }));

    expect(await screen.findByText("Name vergeben.")).toBeInTheDocument();
    expect(screen.getByLabelText("PayPal.me-Name")).toHaveValue("taken");
  });

  it("shows a toast and keeps the input when saving the name fails", async () => {
    server.use(
      http.patch(
        "/api/v1/settings",
        () => new HttpResponse(null, { status: 500 }),
      ),
    );
    renderRoute("/");
    await openProfile();

    await userEvent.type(
      await screen.findByLabelText("PayPal.me-Name"),
      "anna",
    );
    await userEvent.click(screen.getByRole("button", { name: "Speichern" }));

    expect(
      await screen.findByText(
        "Etwas ist schiefgelaufen. Bitte später erneut versuchen.",
      ),
    ).toBeInTheDocument();
    expect(screen.getByLabelText("PayPal.me-Name")).toHaveValue("anna");
  });

  it("offers a retry when the settings fail to load", async () => {
    server.use(
      http.get(
        "/api/v1/settings",
        () => new HttpResponse(null, { status: 500 }),
      ),
    );
    renderRoute("/");
    await openProfile();

    expect(
      (
        await screen.findAllByText(
          "Einstellungen konnten nicht geladen werden.",
        )
      ).length,
    ).toBeGreaterThan(0);

    mockSettings();
    for (const retry of screen.getAllByRole("button", {
      name: "Erneut versuchen",
    })) {
      await userEvent.click(retry);
    }

    expect(await screen.findByLabelText("PayPal.me-Name")).toBeInTheDocument();
  });

  it("logs out from the settings page", async () => {
    server.use(
      http.post("/api/v1/auth/logout", () => {
        mockSession(null);

        return new HttpResponse(null, { status: 204 });
      }),
    );
    const { router } = renderRoute("/");
    await openProfile();

    await screen.findByLabelText("PayPal.me-Name");
    await userEvent.click(
      within(screen.getByRole("dialog")).getByRole("button", {
        name: "Abmelden",
      }),
    );

    await waitFor(() => {
      expect(locationOf(router)).toMatch(/^\/login/u);
    });
  });
});

describe("server locale", () => {
  it("applies the stored locale after login", async () => {
    const session = guestUntilSignedIn();
    csrfOk();
    mockSettings({ locale: "en", paypal_me_name: null });
    server.use(
      http.post("/api/v1/auth/login", () => {
        session.signIn();

        return new HttpResponse(null, { status: 204 });
      }),
    );
    renderRoute("/login");

    await userEvent.type(
      await screen.findByLabelText("E-Mail-Adresse"),
      "anna@example.com",
    );
    await userEvent.type(screen.getByLabelText("Passwort"), "secret-password");
    await userEvent.click(screen.getByRole("button", { name: "Anmelden" }));

    expect(
      await screen.findByRole("heading", { level: 1, name: "Overview" }),
    ).toBeInTheDocument();
    expect(i18n.language).toBe("en");
  });

  it("stores a switch made with the profile sheet switcher", async () => {
    const bodies = recordPatches();
    renderRoute("/");
    await openProfile();

    await userEvent.click(
      await screen.findByRole("button", { name: "English" }),
    );

    await waitFor(() => {
      expect(bodies).toStrictEqual([{ locale: "en" }]);
    });
  });

  it("does not call the server when a guest switches the language", async () => {
    mockSession(null);
    const bodies = recordPatches();
    renderRoute("/login");

    await screen.findByRole("heading", { level: 1, name: "Anmelden" });
    await userEvent.click(screen.getByRole("button", { name: "English" }));

    await waitFor(() => {
      expect(i18n.language).toBe("en");
    });

    expect(bodies).toHaveLength(0);
  });

  it("keeps the new language and shows a toast when saving fails", async () => {
    server.use(
      http.patch(
        "/api/v1/settings",
        () => new HttpResponse(null, { status: 500 }),
      ),
    );
    const { queryClient } = renderRoute("/");

    // Let the stored locale arrive first, or it would overwrite the click.
    await waitFor(() => {
      expect(queryClient.getQueryData(settingsKey)).toBeDefined();
    });
    await openProfile();
    await userEvent.click(
      await screen.findByRole("button", { name: "English" }),
    );

    expect(
      await screen.findByText("Could not save the settings. Please try again."),
    ).toBeInTheDocument();
    expect(i18n.language).toBe("en");
  });
});
