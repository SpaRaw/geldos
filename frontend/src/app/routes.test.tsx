import { http, HttpResponse } from "msw";
import { screen, within } from "@testing-library/react";

import { navItems } from "@/app/nav";
import { i18n } from "@/i18n";
import { server } from "@/test/msw-server";
import { renderRoute } from "@/test/render";

describe("app routes", () => {
  beforeEach(() => {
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
    { path: "/settings", heading: "Einstellungen" },
  ])(
    "renders the $heading page inside the app shell on $path",
    async ({ path, heading }) => {
      renderRoute(path);

      expect(
        await screen.findByRole("heading", { level: 1, name: heading }),
      ).toBeInTheDocument();
      expect(
        within(screen.getByRole("main")).getByRole("heading", { level: 1 }),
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
