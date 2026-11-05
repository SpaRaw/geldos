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

    expect(await screen.findByText("Du schuldest ben 15,00 €")).toBeVisible();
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

  it("lists my debt lines and the transfer count", async () => {
    mockGroup();
    renderRoute("/shared/10");

    expect(await screen.findByText("Du schuldest ben 15,00 €")).toBeVisible();
    expect(screen.getByText("Du schuldest cleo 5,00 €")).toBeVisible();
    expect(
      screen.getByText("2 Überweisungen gleichen alles aus."),
    ).toBeVisible();
  });

  it("shows what others owe me and ignores debts between others", async () => {
    mockGroup({
      balances: {
        members: [
          { user_id: 1, net_cents: 1000 },
          { user_id: 2, net_cents: -1500 },
          { user_id: 3, net_cents: 500 },
        ],
        debts: [
          { from_user_id: 2, to_user_id: 1, cents: 1000 },
          { from_user_id: 2, to_user_id: 3, cents: 500 },
        ],
        open_entry_count: 0,
      },
    });
    renderRoute("/shared/10");

    expect(await screen.findByText("ben schuldet dir 10,00 €")).toBeVisible();
    expect(screen.queryByText(/cleo/, { selector: "p" })).toBeNull();
    expect(
      screen.getByText("2 Überweisungen gleichen alles aus."),
    ).toBeVisible();
  });

  it("uses the singular for one transfer", async () => {
    mockGroup({
      balances: {
        members: [
          { user_id: 1, net_cents: -100 },
          { user_id: 2, net_cents: 100 },
          { user_id: 3, net_cents: 0 },
        ],
        debts: [{ from_user_id: 1, to_user_id: 2, cents: 100 }],
        open_entry_count: 0,
      },
    });
    renderRoute("/shared/10");

    expect(
      await screen.findByText("1 Überweisung gleicht alles aus."),
    ).toBeVisible();
  });

  it("shows the all-settled state without debts", async () => {
    mockGroup({
      balances: {
        members: [
          { user_id: 1, net_cents: 0 },
          { user_id: 2, net_cents: 0 },
          { user_id: 3, net_cents: 0 },
        ],
        debts: [],
        open_entry_count: 0,
      },
    });
    renderRoute("/shared/10");

    expect(await screen.findByText("Alles ausgeglichen")).toBeVisible();
    expect(screen.queryByText(/Überweisung/)).toBeNull();
    expect(screen.getByRole("button", { name: "Ausgleichen" })).toBeDisabled();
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

    expect(await screen.findByText("Du schuldest ben 15,00 €")).toBeVisible();
  });

  it("shows a skeleton while loading", async () => {
    mockGroup();
    renderRoute("/shared/10");

    expect(await screen.findByTestId("shared-account-skeleton")).toBeVisible();
  });
});
