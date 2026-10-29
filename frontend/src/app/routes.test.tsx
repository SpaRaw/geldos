import { http, HttpResponse } from "msw";
import { act, screen, waitFor, within } from "@testing-library/react";

import { navItems } from "@/app/nav";
import { i18n } from "@/i18n";
import { server } from "@/test/msw-server";
import { landing, mockLists, mockPreview } from "@/test/friendship";
import { renderRoute } from "@/test/render";
import { mockSession, mockSettings } from "@/test/session";

describe("app routes", () => {
  beforeEach(() => {
    mockLists();
    // `/shared` loads its list from the API.
    server.use(
      http.get("/api/v1/shared-accounts", () =>
        HttpResponse.json({ data: [] }),
      ),
    );
  });

  it.each([
    { path: "/", heading: "Übersicht" },
    { path: "/accounts", heading: "Konten" },
    { path: "/shared", heading: "Gemeinsam" },
    { path: "/friends", heading: "Freunde" },
  ])(
    "renders the $heading page inside the app shell on $path",
    async ({ path, heading }) => {
      renderRoute(path);

      expect(
        await screen.findByRole("heading", { level: 1, name: heading }),
      ).toBeInTheDocument();
      expect(
        within(screen.getByRole("banner")).getByRole("heading", { level: 1 }),
      ).toHaveTextContent(heading);
    },
  );

  it.each(navItems)(
    "has a page for the $to nav destination so routes and nav cannot drift",
    async ({ to, labelKey }) => {
      renderRoute(to);

      expect(
        await screen.findByRole("heading", {
          level: 1,
          name: i18n.t(labelKey),
        }),
      ).toBeInTheDocument();
    },
  );

  it("renders the friends page with a single shell heading", async () => {
    mockSession();
    mockSettings();
    mockLists();
    renderRoute("/friends");

    expect(await screen.findByText("Deine Freunde")).toBeInTheDocument();
    expect(screen.getAllByRole("heading", { level: 1 })).toHaveLength(1);
    expect(
      within(screen.getByRole("banner")).getByRole("heading", { level: 1 }),
    ).toHaveTextContent("Freunde");
  });

  it("renders the friend link landing with a single shell heading", async () => {
    mockSession();
    mockSettings();
    mockPreview();
    renderRoute(landing);

    expect(
      await screen.findByText("Freundschaftsanfrage an bob senden?"),
    ).toBeInTheDocument();
    expect(screen.getAllByRole("heading", { level: 1 })).toHaveLength(1);
    expect(
      within(screen.getByRole("banner")).getByRole("heading", { level: 1 }),
    ).toHaveTextContent("Freundschaftsanfrage");
  });

  it("has no settings page: the route falls through to not-found", async () => {
    renderRoute("/settings");

    expect(
      await screen.findByRole("heading", {
        level: 1,
        name: "Seite nicht gefunden",
      }),
    ).toBeInTheDocument();
  });

  it("renders a translated not-found page for unknown paths inside the shell", async () => {
    renderRoute("/does-not-exist");

    expect(
      await screen.findByRole("heading", { name: "Seite nicht gefunden" }),
    ).toBeInTheDocument();
    expect(
      screen.getByRole("link", { name: "Zur Startseite" }),
    ).toHaveAttribute("href", "/");
    expect(
      screen.getAllByRole("navigation", { name: "Hauptnavigation" }),
    ).toHaveLength(2);
  });
});

describe("document title", () => {
  afterEach(async () => {
    await act(async () => i18n.changeLanguage("de"));
  });

  it.each([
    { path: "/", title: "Übersicht · Geldos" },
    { path: "/accounts", title: "Konten · Geldos" },
    { path: "/does-not-exist", title: "Seite nicht gefunden · Geldos" },
  ])("sets '$title' on $path", async ({ path, title }) => {
    document.title = "";
    renderRoute(path);

    await waitFor(() => {
      expect(document.title).toBe(title);
    });
  });

  it.each([
    { path: "/login", title: "Anmelden · Geldos" },
    { path: "/register", title: "Konto erstellen · Geldos" },
    { path: "/forgot-password", title: "Passwort vergessen · Geldos" },
    { path: "/reset-password", title: "Neues Passwort festlegen · Geldos" },
  ])("sets '$title' on public $path", async ({ path, title }) => {
    mockSession(null);
    document.title = "";
    renderRoute(path);

    await waitFor(() => {
      expect(document.title).toBe(title);
    });
  });

  it("updates the title and html lang when the language switches", async () => {
    mockSettings();
    // The layout applies the server locale once settings load; switch only after that.
    const settingsLoaded = new Promise<void>((resolve) => {
      server.events.on("response:mocked", ({ request }) => {
        if (new URL(request.url).pathname === "/api/v1/settings") {
          resolve();
        }
      });
    });
    renderRoute("/accounts");
    await act(async () => settingsLoaded);
    server.events.removeAllListeners("response:mocked");
    await waitFor(() => {
      expect(document.title).toBe("Konten · Geldos");
    });

    await act(async () => i18n.changeLanguage("en"));

    await waitFor(() => {
      expect(document.title).toBe("Accounts · Geldos");
    });

    expect(document.documentElement.lang).toBe("en");
  });
});
