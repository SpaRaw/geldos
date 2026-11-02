import { screen, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";

import { i18n } from "@/i18n";
import { renderRoute } from "@/test/render";
import { csrfOk, mockSettings } from "@/test/session";
import {
  balanceShows,
  mockLedger,
  openRow,
  prepareLedgerTest,
  retype,
  rewe,
  saveSheet,
  sheetClosed,
  txRow,
} from "@/test/transactions";

// Every keystroke re-renders the sheet; under coverage a typing journey needs more than 5 s.
vi.setConfig({ testTimeout: 15_000 });

const transfer = txRow({
  id: 13,
  type: "transfer",
  counter_account_id: 2,
  amount_cents: 5000,
  description: "Taschengeld",
});

describe("edit own transaction", () => {
  beforeEach(() => {
    prepareLedgerTest();
  });

  afterEach(() => {
    vi.useRealTimers();
  });

  it("opens the quick-add form prefilled with the tapped row", async () => {
    mockLedger([rewe]);
    renderRoute("/accounts/1");

    const sheet = await openRow(/Rewe/u);

    expect(within(sheet).getByLabelText("Betrag")).toHaveValue("25,00");
    expect(within(sheet).getByLabelText("Beschreibung")).toHaveValue("Rewe");
    expect(within(sheet).getByLabelText("Datum")).toHaveValue("2026-05-15");
    expect(within(sheet).getByRole("radio", { name: "Ausgabe" })).toBeChecked();
    expect(
      within(sheet).getByRole("combobox", { name: /^Kategorie/u }),
    ).toHaveTextContent("Lebensmittel");
  });

  it("PATCHes the changed amount and reports it", async () => {
    const calls = mockLedger([rewe]);
    renderRoute("/accounts/1");

    const sheet = await openRow(/Rewe/u);
    await retype(within(sheet).getByLabelText("Betrag"), "30");
    await saveSheet(sheet);

    expect(await screen.findByText("Transaktion aktualisiert.")).toBeVisible();
    expect(calls.patches).toStrictEqual([
      {
        id: "11",
        body: {
          type: "expense",
          amount_cents: 3000,
          booked_on: "2026-05-15",
          description: "Rewe",
          category_id: 7,
        },
      },
    ]);
  });

  it("closes the sheet and refreshes the list and the balance", async () => {
    mockLedger([rewe]);
    renderRoute("/accounts/1");
    await screen.findByText("Rewe");
    await balanceShows("4.975,00");

    const sheet = await openRow(/Rewe/u);
    await retype(within(sheet).getByLabelText("Betrag"), "30");
    await saveSheet(sheet);
    await sheetClosed();

    expect(await screen.findByText("-30,00", { exact: false })).toBeVisible();

    await balanceShows("4.970,00");
  });

  it("changes type and category and clears the description with null", async () => {
    const calls = mockLedger([rewe]);
    renderRoute("/accounts/1");

    const sheet = await openRow(/Rewe/u);
    await userEvent.click(
      within(sheet).getByRole("radio", { name: "Einnahme" }),
    );
    await userEvent.click(
      within(sheet).getByRole("combobox", { name: /^Kategorie/u }),
    );
    await userEvent.click(
      await screen.findByRole("option", { name: "Gehalt" }),
    );
    await userEvent.clear(within(sheet).getByLabelText("Beschreibung"));
    await saveSheet(sheet);
    await sheetClosed();

    expect(calls.patches).toStrictEqual([
      {
        id: "11",
        body: {
          type: "income",
          amount_cents: 2500,
          booked_on: "2026-05-15",
          description: null,
          category_id: 9,
        },
      },
    ]);
  });

  it("shows both accounts of a transfer instead of type and category", async () => {
    mockLedger([transfer]);
    renderRoute("/accounts/1");

    const sheet = await openRow(/Überweisung an Bargeld/u);

    expect(
      within(sheet).queryByRole("radiogroup", { name: "Typ" }),
    ).not.toBeInTheDocument();
    expect(
      within(sheet).queryByRole("combobox", { name: /^Kategorie/u }),
    ).not.toBeInTheDocument();
    expect(
      within(sheet)
        .getAllByRole("term")
        .map((term) => term.textContent),
    ).toStrictEqual(["Von", "Nach"]);
    expect(
      within(sheet)
        .getAllByRole("definition")
        .map((definition) => definition.textContent),
    ).toStrictEqual(["Girokonto", "Bargeld"]);
  });

  it("PATCHes a transfer without type and category", async () => {
    const calls = mockLedger([transfer]);
    renderRoute("/accounts/1");

    const sheet = await openRow(/Überweisung an Bargeld/u);
    await retype(within(sheet).getByLabelText("Betrag"), "60");
    await saveSheet(sheet);
    await sheetClosed();

    expect(calls.patches).toStrictEqual([
      {
        id: "13",
        body: {
          amount_cents: 6000,
          booked_on: "2026-05-15",
          description: "Taschengeld",
        },
      },
    ]);
  });

  it("gives focus back to the tapped row when the sheet closes", async () => {
    mockLedger([rewe]);
    renderRoute("/accounts/1");

    const sheet = await openRow(/Rewe/u);
    await userEvent.click(
      within(sheet).getByRole("button", { name: "Schließen" }),
    );
    await sheetClosed();

    expect(screen.getByRole("button", { name: /Rewe/u })).toHaveFocus();
  });
});

describe("edit own transaction failing", () => {
  beforeEach(() => {
    prepareLedgerTest();
  });

  afterEach(() => {
    vi.useRealTimers();
  });

  it("keeps the sheet and the typed amount on a validation error", async () => {
    mockLedger([rewe], { patchStatus: 422 });
    renderRoute("/accounts/1");

    const sheet = await openRow(/Rewe/u);
    await retype(within(sheet).getByLabelText("Betrag"), "99");
    await saveSheet(sheet);

    expect(await within(sheet).findByText("Betrag zu hoch.")).toBeVisible();
    expect(within(sheet).getByLabelText("Betrag")).toHaveValue("99");
  });

  it("keeps the sheet and the typed amount and toasts when the server fails", async () => {
    mockLedger([rewe], { patchStatus: 500 });
    renderRoute("/accounts/1");

    const sheet = await openRow(/Rewe/u);
    await retype(within(sheet).getByLabelText("Betrag"), "31");
    await saveSheet(sheet);

    expect(
      await screen.findByText(
        "Etwas ist schiefgelaufen. Bitte später erneut versuchen.",
      ),
    ).toBeVisible();
    expect(within(sheet).getByLabelText("Betrag")).toHaveValue("31");
    expect(
      within(sheet).getByRole("button", { name: "Speichern" }),
    ).toBeEnabled();
  });

  it("does not PATCH an empty amount", async () => {
    const calls = mockLedger([rewe]);
    renderRoute("/accounts/1");

    const sheet = await openRow(/Rewe/u);
    await userEvent.clear(within(sheet).getByLabelText("Betrag"));
    await saveSheet(sheet);

    expect(await within(sheet).findByRole("alert")).toBeVisible();
    expect(calls.patches).toHaveLength(0);
  });
});

describe("edit own transaction in English", () => {
  beforeEach(async () => {
    prepareLedgerTest();
    await i18n.changeLanguage("en");
    mockSettings({ locale: "en", paypal_me_name: null });
    csrfOk();
  });

  afterEach(() => {
    vi.useRealTimers();
  });

  it("prefills the amount the English way", async () => {
    mockLedger([{ ...rewe, amount_cents: 123456 }]);
    renderRoute("/accounts/1");

    const sheet = await openRow(/Rewe/u, "Edit transaction");

    expect(within(sheet).getByLabelText("Amount")).toHaveValue("1234.56");
    expect(
      within(sheet).getByRole("button", { name: "Save" }),
    ).toBeInTheDocument();
  });
});
