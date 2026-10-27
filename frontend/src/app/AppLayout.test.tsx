import { http, HttpResponse } from "msw";
import { screen, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";

import { navItems } from "@/app/nav";
import { i18n } from "@/i18n";
import { server } from "@/test/msw-server";
import { renderRoute } from "@/test/render";

const destinations = [
  { to: "/", label: "Übersicht" },
  { to: "/accounts", label: "Konten" },
  { to: "/shared", label: "Gemeinsam" },
  { to: "/friends", label: "Freunde" },
  { to: "/settings", label: "Einstellungen" },
] as const;

const linkSummaries = destinations.map(({ label, to }) => ({
  label,
  href: to,
}));

describe("app shell navigation", () => {
  beforeEach(() => {
    // `/shared` loads its list from the API.
    server.use(
      http.get("/api/v1/shared-accounts", () =>
        HttpResponse.json({ data: [] }),
      ),
    );
  });

  it("is configured from one list of five destinations", () => {
    expect(navItems.map((item) => item.to)).toStrictEqual(
      destinations.map((destination) => destination.to),
    );
  });

  it("renders every destination in both the side nav and the bottom bar", async () => {
    renderRoute("/");

    const navs = await screen.findAllByRole("navigation", {
      name: "Hauptnavigation",
    });

    expect(
      navs.map((nav) =>
        within(nav)
          .getAllByRole("link")
          .map((link) => ({
            label: link.textContent,
            href: link.getAttribute("href"),
          })),
      ),
    ).toStrictEqual([linkSummaries, linkSummaries]);
  });

  it("shows the side nav from md up and the bottom bar below md", async () => {
    renderRoute("/");

    const [sideNav, bottomBar, ...rest] = await screen.findAllByRole(
      "navigation",
      { name: "Hauptnavigation" },
    );

    expect(rest).toHaveLength(0);
    expect(sideNav).toHaveClass("hidden", "md:block");
    expect(bottomBar).toHaveClass("md:hidden");
  });

  it("keeps the bottom bar clear of the device home indicator", async () => {
    renderRoute("/");

    const navs = await screen.findAllByRole("navigation", {
      name: "Hauptnavigation",
    });

    expect(navs.at(-1)).toHaveClass("pb-safe");
  });

  it.each(destinations)(
    "marks $label as the current page on $to",
    async ({ label, to }) => {
      renderRoute(to);

      const current = await screen.findAllByRole("link", { current: "page" });

      expect(current.map((link) => link.textContent)).toStrictEqual([
        label,
        label,
      ]);
    },
  );

  it("marks no destination as current on an unknown path", async () => {
    renderRoute("/does-not-exist");

    await screen.findByRole("heading", { name: "Seite nicht gefunden" });

    expect(screen.queryAllByRole("link", { current: "page" })).toHaveLength(0);
  });

  it("offers a skip link as the first tab stop that targets the main landmark", async () => {
    const user = userEvent.setup();
    renderRoute("/");
    await screen.findByRole("main");

    await user.tab();

    const skipLink = screen.getByRole("link", { name: "Zum Inhalt springen" });

    expect(skipLink).toHaveFocus();
    expect(skipLink).toHaveAttribute("href", "#main-content");
    expect(screen.getByRole("main")).toHaveAttribute("id", "main-content");
  });

  it("keeps the language switcher in the header", async () => {
    renderRoute("/");

    const header = await screen.findByRole("banner");

    expect(
      within(header).getByRole("group", { name: "Sprache" }),
    ).toBeInTheDocument();
  });

  it("translates the destinations when the language changes", async () => {
    await i18n.changeLanguage("en");
    renderRoute("/");

    const navs = await screen.findAllByRole("navigation", {
      name: "Main navigation",
    });

    expect(
      navs.map((nav) =>
        within(nav)
          .getAllByRole("link")
          .map((link) => link.textContent),
      ),
    ).toStrictEqual([
      ["Overview", "Accounts", "Shared", "Friends", "Settings"],
      ["Overview", "Accounts", "Shared", "Friends", "Settings"],
    ]);
    expect(
      screen.getByRole("link", { name: "Skip to content" }),
    ).toBeInTheDocument();
  });
});
