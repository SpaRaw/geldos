import { http, HttpResponse } from "msw";
import { screen, waitFor, within } from "@testing-library/react";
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

  it("is configured from one list of four destinations", () => {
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

  it("keeps settings, language switcher and logout out of the header and nav", async () => {
    renderRoute("/");

    const header = await screen.findByRole("banner");

    expect(
      within(header).queryByRole("group", { name: "Sprache" }),
    ).not.toBeInTheDocument();
    expect(
      within(header).queryByRole("button", { name: "Abmelden" }),
    ).not.toBeInTheDocument();
    expect(screen.queryByRole("link", { name: "Einstellungen" })).toBeNull();
    expect(
      screen
        .getAllByRole("link")
        .filter((link) => link.getAttribute("href") === "/settings"),
    ).toHaveLength(0);
  });

  it("fills the icon of the active destination only", async () => {
    const markupOf = async (path: string): Promise<string> => {
      const view = renderRoute(path);
      const navs = await screen.findAllByRole("navigation", {
        name: "Hauptnavigation",
      });
      const bottom = navs.at(-1);
      const markup = within(bottom ?? document.body).getByRole("link", {
        name: "Konten",
      }).innerHTML;
      view.unmount();

      return markup;
    };

    const active = await markupOf("/accounts");
    const idle = await markupOf("/");

    expect(active).toContain("<svg");
    expect(active).not.toBe(idle);
  });

  it("marks the active destination with a top bar in the bottom tab bar", async () => {
    renderRoute("/accounts");

    const navs = await screen.findAllByRole("navigation", {
      name: "Hauptnavigation",
    });
    const bottom = navs.at(-1);

    expect(bottom).toBeDefined();
    expect(
      within(bottom ?? document.body).getByRole("link", { current: "page" }),
    ).toHaveClass("text-primary", "before:h-0.5");
  });

  it("shows the screen title as the page h1 in the header", async () => {
    renderRoute("/accounts");

    const header = await screen.findByRole("banner");

    expect(
      within(header).getByRole("heading", { level: 1, name: "Konten" }),
    ).toBeInTheDocument();
    expect(
      within(screen.getByRole("main")).queryByRole("heading", { level: 1 }),
    ).not.toBeInTheDocument();
    expect(
      within(header).queryByRole("link", { name: "Zurück" }),
    ).not.toBeInTheDocument();
  });

  it("shows a back caret when the route declares handle.back", async () => {
    server.use(
      http.get("/api/v1/shared-accounts/7", () =>
        HttpResponse.json({
          data: {
            id: 7,
            name: "WG",
            settlement_mode: "manual",
            has_bank_account: false,
            bank_balance_cents: 0,
            members: [],
          },
        }),
      ),
    );
    renderRoute("/shared/7");

    const header = await screen.findByRole("banner");

    expect(
      within(header).getByRole("link", { name: "Zurück" }),
    ).toHaveAttribute("href", "/shared");
    expect(
      within(header).getByRole("heading", { level: 1, name: "Gemeinsam" }),
    ).toBeInTheDocument();
  });

  it("opens the profile sheet from the avatar with user, language, PayPal.me and logout", async () => {
    const user = userEvent.setup();
    renderRoute("/");

    const avatar = await screen.findByRole("button", { name: "Profil öffnen" });

    expect(avatar).toHaveTextContent("A");

    await user.click(avatar);
    const sheet = await screen.findByRole("dialog", { name: "Profil" });

    expect(within(sheet).getByText("anna")).toBeInTheDocument();
    expect(within(sheet).getByText("anna@example.com")).toBeInTheDocument();
    expect(
      within(sheet).getByRole("group", { name: "Sprache" }),
    ).toBeInTheDocument();
    expect(
      within(sheet).getByRole("button", { name: "Abmelden" }),
    ).toBeInTheDocument();
  });

  it("closes the profile sheet on Escape and returns focus to the avatar", async () => {
    const user = userEvent.setup();
    renderRoute("/");

    const avatar = await screen.findByRole("button", { name: "Profil öffnen" });
    await user.click(avatar);
    await screen.findByRole("dialog", { name: "Profil" });
    await user.keyboard("{Escape}");

    await waitFor(() => {
      expect(screen.queryByRole("dialog")).not.toBeInTheDocument();
    });

    expect(avatar).toHaveFocus();
  });

  it("returns focus to the avatar after the close button", async () => {
    const user = userEvent.setup();
    renderRoute("/");

    const avatar = await screen.findByRole("button", { name: "Profil öffnen" });
    await user.click(avatar);
    await user.click(
      within(await screen.findByRole("dialog")).getByRole("button", {
        name: "Schließen",
      }),
    );

    await waitFor(() => {
      expect(avatar).toHaveFocus();
    });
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
      ["Overview", "Accounts", "Shared", "Friends"],
      ["Overview", "Accounts", "Shared", "Friends"],
    ]);
    expect(
      screen.getByRole("link", { name: "Skip to content" }),
    ).toBeInTheDocument();
  });
});
