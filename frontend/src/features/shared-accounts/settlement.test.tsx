import { screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { http, HttpResponse } from "msw";

import { settlementPayment } from "@/features/shared-accounts/groupFixtures";
import {
  mockSettlement,
  openSheet,
  paymentRow,
} from "@/features/shared-accounts/settlementFixtures";
import { i18n } from "@/i18n";
import { server } from "@/test/msw-server";
import { renderRoute } from "@/test/render";
import { mockSettings } from "@/test/session";

// The first render in a worker pays the cold import cost of the whole shell; under coverage that exceeds 5 s.
vi.setConfig({ testTimeout: 15_000 });

const NOTHING_TO_SETTLE = "Nichts auszugleichen: alle Salden sind 0.";

const iPay = settlementPayment([1, 2], 1500);
const iReceive = settlementPayment([3, 1], 500);

describe("settlement sheet start", () => {
  it("calculates the settlement when no payment is open", async () => {
    const api = mockSettlement({
      created: [iPay, settlementPayment([1, 3], 500)],
    });

    const sheet = await openSheet();

    expect(await paymentRow(sheet, "Du → ben")).toHaveTextContent("15,00 €");
    expect(await paymentRow(sheet, "Du → cleo")).toHaveTextContent("5,00 €");
    expect(
      within(sheet).getByText("2 Überweisungen gleichen alles aus."),
    ).toBeVisible();
    expect(api.triggers()).toBe(1);
  });

  it("shows open payments without calculating again", async () => {
    const api = mockSettlement({ open: [iPay, iReceive] });

    const sheet = await openSheet();

    expect(await paymentRow(sheet, "Du → ben")).toHaveTextContent("15,00 €");
    expect(await paymentRow(sheet, "cleo → Du")).toHaveTextContent("5,00 €");
    expect(api.triggers()).toBe(0);
  });

  it("shows the message of a 422 when the settlement cannot be calculated", async () => {
    mockSettlement();
    server.use(
      http.post("/api/v1/shared-accounts/10/settlements", () =>
        HttpResponse.json(
          {
            message: NOTHING_TO_SETTLE,
            errors: { settlement: [NOTHING_TO_SETTLE] },
          },
          { status: 422 },
        ),
      ),
    );

    const sheet = await openSheet();

    expect(await within(sheet).findByRole("alert")).toHaveTextContent(
      NOTHING_TO_SETTLE,
    );
    expect(
      within(sheet).queryByRole("button", { name: "Erneut versuchen" }),
    ).toBeNull();
  });

  it("retries after the payments could not be loaded", async () => {
    mockSettlement({ open: [iPay] });
    let fail = true;
    server.use(
      http.get("/api/v1/shared-accounts/10/settlement-payments", () =>
        fail
          ? new HttpResponse(null, { status: 500 })
          : HttpResponse.json({ data: [iPay] }),
      ),
    );

    const sheet = await openSheet();

    expect(await within(sheet).findByRole("alert")).toHaveTextContent(
      "Ausgleich konnte nicht geladen werden.",
    );

    fail = false;
    await userEvent.click(
      within(sheet).getByRole("button", { name: "Erneut versuchen" }),
    );

    expect(await paymentRow(sheet, "Du → ben")).toBeVisible();
  });

  it("disables the settlement button when everything is settled", async () => {
    mockSettlement();
    server.use(
      http.get("/api/v1/shared-accounts/10/balances", () =>
        HttpResponse.json({
          data: {
            members: [{ user_id: 1, net_cents: 0 }],
            debts: [],
            open_entry_count: 0,
          },
        }),
      ),
    );
    renderRoute("/shared/10");

    expect(await screen.findByText("Alles ausgeglichen")).toBeVisible();
    expect(screen.getByRole("button", { name: "Ausgleichen" })).toBeDisabled();
  });

  it("keeps the settlement button enabled while payments are open although the debts are settled", async () => {
    mockSettlement({ open: [iPay] });
    server.use(
      http.get("/api/v1/shared-accounts/10/balances", () =>
        HttpResponse.json({
          data: {
            members: [{ user_id: 1, net_cents: 0 }],
            debts: [],
            open_entry_count: 0,
          },
        }),
      ),
    );
    renderRoute("/shared/10");

    expect(await screen.findByText("Alles ausgeglichen")).toBeVisible();

    await waitFor(() => {
      expect(screen.getByRole("button", { name: "Ausgleichen" })).toBeEnabled();
    });
  });
});

describe("settlement sheet in English", () => {
  it("words the actions in English", async () => {
    await i18n.changeLanguage("en");
    mockSettings({ locale: "en", paypal_me_name: null });
    mockSettlement({ open: [iPay, iReceive] });

    const sheet = await openSheet("Settle up", "Settle up · Urlaub");

    expect(
      within(await paymentRow(sheet, "You → ben")).getByRole("button", {
        name: "Mark as paid",
      }),
    ).toBeEnabled();
    expect(
      within(await paymentRow(sheet, "cleo → You")).getByRole("button", {
        name: "Confirm receipt",
      }),
    ).toBeDisabled();
    expect(within(sheet).getByText("Waiting for payment")).toBeVisible();
  });
});
