import { screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { http, HttpResponse } from "msw";

import {
  mockGroup,
  owing,
  settlementPayment,
} from "@/features/shared-accounts/groupFixtures";
import { server } from "@/test/msw-server";
import { renderRoute } from "@/test/render";
import { mockSession } from "@/test/session";

const settled = {
  members: [
    { user_id: 1, net_cents: 0 },
    { user_id: 2, net_cents: 0 },
    { user_id: 3, net_cents: 0 },
  ],
  debts: [],
  open_entry_count: 0,
};

async function openSettings(): Promise<HTMLElement> {
  renderRoute("/shared/10");
  await userEvent.click(
    await screen.findByRole("button", { name: "Gruppeneinstellungen" }),
  );

  return screen.findByRole("dialog", { name: "Gruppeneinstellungen" });
}

describe("settings sheet: Ausgleich section", () => {
  beforeEach(() => {
    mockSession();
  });

  it("lists my debt lines and the transfer count", async () => {
    mockGroup();
    const sheet = await openSettings();

    expect(
      await within(sheet).findByRole("heading", { name: "Ausgleich" }),
    ).toBeVisible();
    expect(within(sheet).getByText("Du schuldest ben 15,00 €")).toBeVisible();
    expect(within(sheet).getByText("Du schuldest cleo 5,00 €")).toBeVisible();
    expect(
      within(sheet).getByText("2 Überweisungen gleichen alles aus."),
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
    const sheet = await openSettings();

    expect(
      await within(sheet).findByText("ben schuldet dir 10,00 €"),
    ).toBeVisible();
    expect(within(sheet).queryByText(/cleo/, { selector: "p" })).toBeNull();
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
    const sheet = await openSettings();

    expect(
      await within(sheet).findByText("1 Überweisung gleicht alles aus."),
    ).toBeVisible();
  });

  it("shows all settled and disables Ausgleichen without debts", async () => {
    mockGroup({ balances: settled });
    const sheet = await openSettings();

    expect(await within(sheet).findByText("Alles ausgeglichen")).toBeVisible();
    expect(
      within(sheet).getByRole("button", { name: "Ausgleichen" }),
    ).toBeDisabled();
  });

  it("keeps Ausgleichen enabled while payments are open although the debts are settled", async () => {
    mockGroup({
      balances: settled,
      openPayments: [settlementPayment([1, 2], 1500)],
    });
    const sheet = await openSettings();

    expect(await within(sheet).findByText("Alles ausgeglichen")).toBeVisible();

    await waitFor(() => {
      expect(
        within(sheet).getByRole("button", { name: "Ausgleichen" }),
      ).toBeEnabled();
    });
  });

  it("notes open entries without a payer (GEM-14)", async () => {
    mockGroup({ balances: { ...owing, open_entry_count: 2 } });
    const sheet = await openSettings();

    expect(
      await within(sheet).findByText(
        /2 Einträge ohne Zahler zählen noch nicht/,
      ),
    ).toBeVisible();
  });

  it("opens the settlement sheet with the open payments", async () => {
    mockGroup({ openPayments: [settlementPayment([1, 2], 1500)] });
    const sheet = await openSettings();

    await userEvent.click(
      await within(sheet).findByRole("button", { name: "Ausgleichen" }),
    );
    const settlement = await screen.findByRole("dialog", {
      name: "Ausgleich · Urlaub",
    });

    expect(await within(settlement).findByText("Du → ben")).toBeVisible();
  });

  it("hides the button in automatic mode and shows the info line", async () => {
    mockGroup({ mode: "automatic" });
    const sheet = await openSettings();

    expect(
      await within(sheet).findByText(
        /Wird zum Monatsende berechnet, alle werden benachrichtigt/,
        { selector: "p" },
      ),
    ).toBeVisible();
    expect(
      within(sheet).queryByRole("button", { name: "Ausgleichen" }),
    ).toBeNull();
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
    const sheet = await openSettings();

    expect(
      await within(sheet).findByText("Salden konnten nicht geladen werden."),
    ).toBeVisible();

    fail = false;
    // The leave section loads the balances too, so it may offer its own retry; the first one is the Ausgleich's.
    const retries = within(sheet).getAllByRole("button", {
      name: "Erneut versuchen",
    });
    await userEvent.click(retries.at(0) ?? sheet);

    expect(
      await within(sheet).findByText("Du schuldest ben 15,00 €"),
    ).toBeVisible();
  });

  it("says the automatic settlement leaves open entries out", async () => {
    mockGroup({
      mode: "automatic",
      balances: { ...owing, open_entry_count: 1 },
    });
    const sheet = await openSettings();

    expect(
      await within(sheet).findByText(
        "1 Eintrag ohne Zahler zählt noch nicht. Der automatische Ausgleich lässt ihn aus.",
      ),
    ).toBeVisible();
  });

  it("says nothing about open entries when there are none", async () => {
    mockGroup();
    const sheet = await openSettings();

    await within(sheet).findByText("Du schuldest ben 15,00 €");

    expect(within(sheet).queryByText(/ohne Zahler/u)).toBeNull();
  });
});
