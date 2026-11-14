import { screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { http, HttpResponse } from "msw";

import { cash, main } from "@/test/accounts";
import { server } from "@/test/msw-server";
import { renderRoute } from "@/test/render";
import {
  mockLedger,
  openRow,
  prepareLedgerTest,
  retype,
  rewe,
  saveSheet,
  txRow,
} from "@/test/transactions";

vi.setConfig({ testTimeout: 20_000 });

const girokonto = { ...main, card_digits: ["1234", "5678"] };

describe("payment method of an existing transaction", () => {
  beforeEach(() => {
    prepareLedgerTest();
  });

  afterEach(() => {
    vi.useRealTimers();
  });

  function withCards(): void {
    server.use(
      http.get("/api/v1/accounts", () =>
        HttpResponse.json({ data: [girokonto, cash] }),
      ),
    );
  }

  it("shows the stored method in the row and keeps a removed card as current value", async () => {
    mockLedger([
      txRow({
        id: 11,
        description: "Rewe",
        payment_method: "card",
        card_digits: "4242",
      }),
      txRow({ id: 12, description: "Miete", payment_method: "transfer" }),
      txRow({ id: 13, description: "Bäcker" }),
    ]);
    withCards();
    renderRoute("/accounts/1");

    expect(await screen.findByText("Karte 4242")).toBeVisible();
    expect(screen.getByText("Überweisung")).toBeVisible();
    expect(screen.getByText("Bar")).toBeVisible();

    const sheet = await openRow(/Rewe/u);

    expect(
      within(sheet).getByRole("radio", { name: "Karte 4242" }),
    ).toBeChecked();
  });

  it("PATCHes a changed method with its digits, leaves it out when unchanged", async () => {
    const calls = mockLedger([rewe]);
    withCards();
    renderRoute("/accounts/1");

    let sheet = await openRow(/Rewe/u);
    await retype(within(sheet).getByLabelText("Betrag"), "30");
    await saveSheet(sheet);
    await screen.findByText("Transaktion aktualisiert.");

    expect(calls.patches[0]?.body).not.toHaveProperty("payment_method");

    sheet = await openRow(/Rewe/u);
    await userEvent.click(
      within(sheet).getByRole("radio", { name: "Karte 5678" }),
    );
    await saveSheet(sheet);

    await waitFor(() => {
      expect(calls.patches[1]?.body).toMatchObject({
        payment_method: "card",
        card_digits: "5678",
      });
    });
  });
});
