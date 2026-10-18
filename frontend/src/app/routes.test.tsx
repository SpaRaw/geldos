import { screen, within } from "@testing-library/react";

import { renderRoute } from "@/test/render";

describe("app routes", () => {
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
