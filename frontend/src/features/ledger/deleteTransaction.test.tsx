import { screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";

import { renderRoute } from "@/test/render";
import {
  balanceShows,
  lohn,
  mockLedger,
  openRow,
  prepareLedgerTest,
  retype,
  rewe,
  sheetClosed,
} from "@/test/transactions";

// Every keystroke re-renders the sheet; under coverage a typing journey needs more than 5 s.
vi.setConfig({ testTimeout: 15_000 });

const generic = "Etwas ist schiefgelaufen. Bitte später erneut versuchen.";

/** Taps "Löschen" in the edit sheet; resolves with the sheet, now on its confirmation step. */
async function askToDelete(sheet: HTMLElement): Promise<HTMLElement> {
  await userEvent.click(within(sheet).getByRole("button", { name: "Löschen" }));

  return screen.findByRole("dialog", { name: "Transaktion löschen?" });
}

async function confirmDelete(confirm: HTMLElement): Promise<void> {
  await userEvent.click(
    within(confirm).getByRole("button", { name: "Löschen" }),
  );
}

describe("delete own transaction", () => {
  beforeEach(() => {
    prepareLedgerTest();
  });

  afterEach(() => {
    vi.useRealTimers();
  });

  it("asks first and names the entry", async () => {
    const calls = mockLedger([rewe]);
    renderRoute("/accounts/1");

    const confirm = await askToDelete(await openRow(/Rewe/u));

    expect(within(confirm).getByText(/„Rewe“ wird gelöscht/u)).toBeVisible();
    expect(calls.deletes).toHaveLength(0);
  });

  it("names an entry without description by its type", async () => {
    mockLedger([{ ...rewe, description: null }]);
    renderRoute("/accounts/1");

    const confirm = await askToDelete(await openRow(/Ausgabe/u));

    expect(within(confirm).getByText(/„Ausgabe“ wird gelöscht/u)).toBeVisible();
  });

  it("DELETEs on confirm and reports it", async () => {
    const calls = mockLedger([rewe, lohn]);
    renderRoute("/accounts/1");

    await confirmDelete(await askToDelete(await openRow(/Rewe/u)));

    expect(await screen.findByText("Transaktion gelöscht.")).toBeVisible();
    expect(calls.deletes).toStrictEqual(["11"]);
  });

  it("closes the sheet and refreshes the list and the balance", async () => {
    mockLedger([rewe, lohn]);
    renderRoute("/accounts/1");
    await balanceShows("5.975,00");

    await confirmDelete(await askToDelete(await openRow(/Rewe/u)));
    await sheetClosed();

    await waitFor(() => {
      expect(screen.queryByText("Rewe")).not.toBeInTheDocument();
    });
    await balanceShows("6.000,00");
  });

  it("returns from the confirmation to the form with the typed values", async () => {
    const calls = mockLedger([rewe]);
    renderRoute("/accounts/1");

    const sheet = await openRow(/Rewe/u);
    await retype(within(sheet).getByLabelText("Betrag"), "42");
    const confirm = await askToDelete(sheet);
    await userEvent.click(
      within(confirm).getByRole("button", { name: "Abbrechen" }),
    );

    const back = await screen.findByRole("dialog", {
      name: "Transaktion bearbeiten",
    });

    expect(within(back).getByLabelText("Betrag")).toHaveValue("42");
    expect(calls.deletes).toHaveLength(0);
  });

  it("stays on the confirmation and toasts when the server fails", async () => {
    mockLedger([rewe], { deleteStatus: 500 });
    renderRoute("/accounts/1");

    const confirm = await askToDelete(await openRow(/Rewe/u));
    await confirmDelete(confirm);

    expect(await screen.findByText(generic)).toBeVisible();
    expect(
      screen.getByRole("dialog", { name: "Transaktion löschen?" }),
    ).toBeVisible();
    expect(
      within(confirm).getByRole("button", { name: "Löschen" }),
    ).toBeEnabled();
  });

  it("focuses Abbrechen when the confirmation opens", async () => {
    mockLedger([rewe]);
    renderRoute("/accounts/1");

    const confirm = await askToDelete(await openRow(/Rewe/u));

    expect(
      within(confirm).getByRole("button", { name: "Abbrechen" }),
    ).toHaveFocus();
  });

  it("gives focus back to Löschen when cancelling the confirmation", async () => {
    mockLedger([rewe]);
    renderRoute("/accounts/1");

    const confirm = await askToDelete(await openRow(/Rewe/u));
    await userEvent.click(
      within(confirm).getByRole("button", { name: "Abbrechen" }),
    );

    expect(
      await screen.findByRole("button", { name: "Löschen" }),
    ).toHaveFocus();
  });

  it("steps back to the form on Esc and keeps the typed values", async () => {
    const calls = mockLedger([rewe]);
    renderRoute("/accounts/1");

    const sheet = await openRow(/Rewe/u);
    await retype(within(sheet).getByLabelText("Betrag"), "42");
    await askToDelete(sheet);
    await userEvent.keyboard("{Escape}");

    const back = await screen.findByRole("dialog", {
      name: "Transaktion bearbeiten",
    });

    expect(within(back).getByLabelText("Betrag")).toHaveValue("42");
    expect(calls.deletes).toHaveLength(0);
  });

  it("keeps focus on the list, not the page, after the row is gone", async () => {
    mockLedger([rewe, lohn]);
    renderRoute("/accounts/1");

    await confirmDelete(await askToDelete(await openRow(/Rewe/u)));
    await sheetClosed();

    await waitFor(() => {
      expect(screen.queryByText("Rewe")).not.toBeInTheDocument();
    });

    expect(document.body).not.toHaveFocus();
  });
});
