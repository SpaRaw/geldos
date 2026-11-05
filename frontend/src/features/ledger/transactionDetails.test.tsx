import { screen, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";

import { renderRoute } from "@/test/render";
import {
  food,
  mockLedger,
  openRow,
  prepareLedgerTest,
  sheetClosed,
  txRow,
  type TxRow,
} from "@/test/transactions";

/** An entry the server marks `can_edit: false`. */
const mirror = txRow({
  id: 14,
  description: "Pizza",
  amount_cents: 1200,
  category: food,
  can_edit: false,
  shared_account_id: 5,
});

/** Taps the "Pizza" row of `row`'s page; resolves with the read-only sheet. */
async function openReadOnly(row: TxRow): Promise<HTMLElement> {
  mockLedger([row]);
  renderRoute("/accounts/1");

  return openRow(/Pizza/u, "Transaktion");
}

describe("read-only transaction", () => {
  beforeEach(() => {
    prepareLedgerTest();
  });

  afterEach(() => {
    vi.useRealTimers();
  });

  it("shows the details of the tapped entry", async () => {
    const sheet = await openReadOnly(mirror);

    expect(within(sheet).getByText("Pizza")).toBeVisible();
    expect(within(sheet).getByText("12,00", { exact: false })).toBeVisible();
    expect(within(sheet).getByText("15.05.2026")).toBeVisible();
    expect(within(sheet).getByText("Lebensmittel")).toBeVisible();
    expect(within(sheet).getByText("Girokonto")).toBeVisible();
  });

  it("sets the amount in tabular figures", async () => {
    const sheet = await openReadOnly(mirror);

    expect(within(sheet).getByText("12,00", { exact: false })).toHaveClass(
      "font-medium",
      "tabular-nums",
    );
  });

  it("has neither form nor actions", async () => {
    const sheet = await openReadOnly(mirror);

    expect(within(sheet).queryByRole("textbox")).not.toBeInTheDocument();
    expect(
      within(sheet).queryByRole("button", { name: "Speichern" }),
    ).not.toBeInTheDocument();
    expect(
      within(sheet).queryByRole("button", { name: "Löschen" }),
    ).not.toBeInTheDocument();
  });

  it("points a mirrored shared entry to its shared account", async () => {
    const sheet = await openReadOnly(mirror);

    expect(
      within(sheet).getByText(
        "Diese Buchung stammt aus einem gemeinsamen Konto. Ändere sie dort.",
      ),
    ).toBeVisible();
  });

  it("explains a locked entry that is not from a shared account", async () => {
    const sheet = await openReadOnly({ ...mirror, shared_account_id: null });

    expect(
      within(sheet).getByText("Diese Buchung kannst du nicht bearbeiten."),
    ).toBeVisible();
  });

  it("shows both accounts and the type of a transfer", async () => {
    const sheet = await openReadOnly({
      ...mirror,
      type: "transfer",
      counter_account_id: 2,
    });

    expect(within(sheet).getByText("Girokonto")).toBeVisible();
    expect(within(sheet).getByText("Bargeld")).toBeVisible();
    expect(within(sheet).getByText("Umbuchung")).toBeVisible();
  });

  it("closes with the close button", async () => {
    const sheet = await openReadOnly(mirror);

    await userEvent.click(
      within(sheet).getByRole("button", { name: "Schließen" }),
    );
    await sheetClosed();

    expect(screen.queryByRole("dialog")).not.toBeInTheDocument();
  });
});
