import { screen, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { http, HttpResponse } from "msw";

import { mockGroup, owing } from "@/features/shared-accounts/groupFixtures";
import { server } from "@/test/msw-server";
import { renderRoute } from "@/test/render";
import { mockSession } from "@/test/session";

describe("group screen", () => {
  beforeEach(() => {
    mockSession();
  });

  afterEach(() => {
    vi.useRealTimers();
  });

  it("tags manual settlement", async () => {
    mockGroup({ mode: "manual" });
    renderRoute("/shared/10");

    expect(await screen.findByText("Manueller Ausgleich")).toBeVisible();
    expect(screen.getByText("3 Personen")).toBeVisible();
  });

  it("tags automatic settlement with the last day of the month", async () => {
    vi.useFakeTimers({
      toFake: ["Date"],
      now: new Date("2026-10-12T10:00:00"),
    });
    mockGroup({ mode: "automatic" });
    renderRoute("/shared/10");

    expect(await screen.findByText("Automatisch am 31.10.")).toBeVisible();
  });

  it("retries loading the current user after an error", async () => {
    mockGroup();
    let fail = true;
    server.use(
      http.get("/api/v1/user", () =>
        fail
          ? new HttpResponse(null, { status: 500 })
          : HttpResponse.json({
              id: 1,
              username: "anna",
              email: "anna@example.com",
              email_verified_at: null,
              avatar_url: null,
            }),
      ),
    );
    renderRoute("/shared/10");

    expect(await screen.findByRole("alert")).toBeVisible();

    fail = false;
    await userEvent.click(
      screen.getByRole("button", { name: "Erneut versuchen" }),
    );

    expect(await screen.findByText("−20,00 €")).toBeVisible();
  });

  it("words the member strip for me, others and zero", async () => {
    mockGroup({
      balances: {
        members: [
          { user_id: 1, net_cents: -2000 },
          { user_id: 2, net_cents: 2000 },
          { user_id: 3, net_cents: 0 },
        ],
        debts: [{ from_user_id: 1, to_user_id: 2, cents: 2000 }],
        open_entry_count: 0,
      },
    });
    renderRoute("/shared/10");

    const strip = await screen.findByRole("list", { name: "Mitglieder" });
    const items = within(strip).getAllByRole("listitem");

    expect(items[0]).toHaveTextContent("aannaschuldest 20,00 €");
    expect(items[1]).toHaveTextContent("bbenbekommt 20,00 €");
    expect(items[2]).toHaveTextContent("ccleoausgeglichen");
  });

  it("words a positive balance of mine as bekommst", async () => {
    mockGroup({
      balances: {
        members: [
          { user_id: 1, net_cents: 1000 },
          { user_id: 2, net_cents: -1000 },
          { user_id: 3, net_cents: 0 },
        ],
        debts: [{ from_user_id: 2, to_user_id: 1, cents: 1000 }],
        open_entry_count: 0,
      },
    });
    renderRoute("/shared/10");

    const strip = await screen.findByRole("list", { name: "Mitglieder" });

    expect(within(strip).getAllByRole("listitem")[0]).toHaveTextContent(
      "aannabekommst 10,00 €",
    );
  });

  it("retries the balances after an error", async () => {
    mockGroup();
    let fail = true;
    server.use(
      http.get("/api/v1/shared-accounts/10/balances", () =>
        fail
          ? new HttpResponse(null, { status: 500 })
          : HttpResponse.json({ data: owing }),
      ),
    );
    renderRoute("/shared/10");

    expect(
      await screen.findByText("Salden konnten nicht geladen werden."),
    ).toBeVisible();

    fail = false;
    await userEvent.click(
      screen.getByRole("button", { name: "Erneut versuchen" }),
    );

    expect(await screen.findByText("−20,00 €")).toBeVisible();
  });

  it("shows a skeleton while loading", async () => {
    mockGroup();
    renderRoute("/shared/10");

    expect(await screen.findByTestId("shared-account-skeleton")).toBeVisible();
  });

  it.each([
    { net: -2000, text: "−20,00 €" },
    { net: 1000, text: "+10,00 €" },
    { net: 0, text: "0,00 €" },
  ])("shows my net $text in the title row", async ({ net, text }) => {
    mockGroup({
      balances: {
        members: [
          { user_id: 1, net_cents: net },
          { user_id: 2, net_cents: -net },
          { user_id: 3, net_cents: 0 },
        ],
        debts: [],
        open_entry_count: 0,
      },
    });
    renderRoute("/shared/10");

    const row = await screen.findByTestId("group-title-row");
    const shown = await within(row).findByText(text);

    expect(within(row).getByRole("heading", { name: "Urlaub" })).toBeVisible();
    expect(shown).toHaveClass("tabular-nums");
  });

  it("has no Ausgleichen button or debt lines on the overview", async () => {
    mockGroup();
    renderRoute("/shared/10");

    await screen.findByText("−20,00 €");

    expect(screen.queryByRole("button", { name: "Ausgleichen" })).toBeNull();
    expect(screen.queryByText(/Du schuldest/)).toBeNull();
    expect(screen.queryByText(/Überweisung/)).toBeNull();
  });
});
