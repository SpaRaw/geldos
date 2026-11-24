import { screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";

import {
  mockWrites,
  openNewExpense,
  pickCategory,
  prepareSheet,
  save,
  saveAndWait,
  typeAmount,
  type Recorded,
} from "@/features/shared-accounts/expenseFixtures";
import { accountsKey } from "@/features/accounts/queries";
import { accountTransactionsKey } from "@/features/accounts/transactionsQueries";
import { dashboardKey } from "@/features/ledger/queries";
import { mockGroup } from "@/features/shared-accounts/groupFixtures";
import { todayIso } from "@/features/savings/schemas";
import { renderRoute } from "@/test/render";
import { mockSession } from "@/test/session";

const POST = "/api/v1/shared-accounts/10/transactions";

// Every keystroke re-renders the sheet; under coverage on a busy machine a typing journey needs more than 5 s.
vi.setConfig({ testTimeout: 15_000 });

describe("shared expense form", () => {
  beforeEach(() => {
    mockSession();
    mockGroup();
    prepareSheet();
  });

  describe("defaults", () => {
    it("presets an expense paid by me, split equally, dated today", async () => {
      renderRoute("/shared/10");

      const sheet = await openNewExpense();

      expect(
        within(sheet).getByRole("radio", { name: "Ausgabe" }),
      ).toBeChecked();
      expect(within(sheet).getByRole("radio", { name: "Ich" })).toBeChecked();
      expect(
        within(sheet).getByRole("radio", { name: "Gleich" }),
      ).toBeChecked();
      expect(within(sheet).getByLabelText("Datum")).toHaveValue(todayIso());
    });

    it("focuses the decimal amount", async () => {
      renderRoute("/shared/10");

      const amount = within(await openNewExpense()).getByLabelText("Betrag");

      expect(amount).toHaveAttribute("inputmode", "decimal");
      expect(amount).toHaveFocus();
    });

    it("orders the fields amount, description, category", async () => {
      renderRoute("/shared/10");

      const sheet = await openNewExpense();
      await userEvent.tab();

      expect(within(sheet).getByLabelText("Beschreibung")).toHaveFocus();

      await userEvent.tab();

      expect(
        within(sheet).getByRole("combobox", { name: /^Kategorie/u }),
      ).toHaveFocus();
    });

    it("ticks every member", async () => {
      renderRoute("/shared/10");

      const sheet = await openNewExpense();
      const people = within(
        within(sheet).getByRole("group", { name: "Beteiligte" }),
      ).getAllByRole("button");

      expect(people.map((person) => person.textContent)).toStrictEqual([
        "Du",
        "ben",
        "cleo",
      ]);
      expect(people.map((person) => person.ariaPressed)).toStrictEqual([
        "true",
        "true",
        "true",
      ]);
    });

    it("does not open the personal quick add on a group screen", async () => {
      renderRoute("/shared/10");
      await openNewExpense();

      expect(
        screen.queryByRole("dialog", { name: "Neue Transaktion" }),
      ).toBeNull();
    });
  });

  describe("equal split", () => {
    it("books for everyone and shows the share per person", async () => {
      const requests: Recorded[] = [];
      mockWrites(requests);
      renderRoute("/shared/10");

      const sheet = await openNewExpense();
      await typeAmount(sheet, "12,50");
      await pickCategory(sheet);
      await userEvent.type(
        within(sheet).getByLabelText("Beschreibung"),
        "Pizza",
      );

      expect(
        within(sheet).getByText("auf 3 Personen · je 4,16 €"),
      ).toBeVisible();

      await saveAndWait(sheet);

      expect(requests).toStrictEqual([
        {
          method: "POST",
          url: POST,
          body: {
            type: "expense",
            amount_cents: 1250,
            booked_on: todayIso(),
            description: "Pizza",
            category_id: 7,
            paid_by: 1,
            payment_method: "cash",
            split: {
              mode: "equal",
              participants: [{ user_id: 1 }, { user_id: 2 }, { user_id: 3 }],
            },
          },
        },
      ]);

      await waitFor(() => {
        expect(screen.queryByRole("dialog")).toBeNull();
      });
    });

    it("books only the ticked people and sends an income", async () => {
      const requests: Recorded[] = [];
      mockWrites(requests);
      renderRoute("/shared/10");

      const sheet = await openNewExpense();
      await userEvent.click(
        within(sheet).getByRole("radio", { name: "Einnahme" }),
      );
      await typeAmount(sheet, "10");
      await pickCategory(sheet);
      await userEvent.click(
        within(sheet).getByRole("button", { name: "cleo" }),
      );

      expect(
        within(sheet).getByRole("button", { name: "cleo" }),
      ).toHaveAttribute("aria-pressed", "false");
      expect(
        within(sheet).getByText("auf 2 Personen · je 5,00 €"),
      ).toBeVisible();

      await saveAndWait(sheet);

      expect(requests[0]?.body).toMatchObject({
        type: "income",
        description: null,
        split: {
          mode: "equal",
          participants: [{ user_id: 1 }, { user_id: 2 }],
        },
      });
    });

    it("disables save when nobody takes part", async () => {
      renderRoute("/shared/10");

      const sheet = await openNewExpense();
      for (const name of ["Du", "ben", "cleo"]) {
        await userEvent.click(within(sheet).getByRole("button", { name }));
      }

      expect(
        within(sheet).getByRole("button", { name: "Speichern" }),
      ).toBeDisabled();
    });

    it("lets one person take part alone", async () => {
      const requests: Recorded[] = [];
      mockWrites(requests);
      renderRoute("/shared/10");

      const sheet = await openNewExpense();
      await typeAmount(sheet, "9");
      await pickCategory(sheet);
      await userEvent.click(within(sheet).getByRole("button", { name: "Du" }));
      await userEvent.click(
        within(sheet).getByRole("button", { name: "cleo" }),
      );
      await saveAndWait(sheet);

      expect(requests[0]?.body).toMatchObject({
        split: { mode: "equal", participants: [{ user_id: 2 }] },
      });
    });
  });

  describe("after saving", () => {
    it("refreshes the group, the accounts, their transaction lists and the dashboard", async () => {
      mockWrites([]);
      const { queryClient } = renderRoute("/shared/10");
      const invalidate = vi.spyOn(queryClient, "invalidateQueries");

      const sheet = await openNewExpense();
      await typeAmount(sheet, "6");
      await pickCategory(sheet);
      await saveAndWait(sheet);

      expect(invalidate).toHaveBeenCalledWith({
        queryKey: ["shared-accounts"],
      });
      expect(invalidate).toHaveBeenCalledWith({ queryKey: accountsKey });
      expect(invalidate).toHaveBeenCalledWith({
        queryKey: accountTransactionsKey,
      });
      expect(invalidate).toHaveBeenCalledWith({ queryKey: dashboardKey });
    });
  });

  describe("payer", () => {
    it("books for another member and says the balance changes at settlement", async () => {
      const requests: Recorded[] = [];
      mockWrites(requests);
      renderRoute("/shared/10");

      const sheet = await openNewExpense();

      expect(
        within(sheet).queryByText(/hat bezahlt – dein Kontostand/u),
      ).toBeNull();

      await userEvent.click(within(sheet).getByRole("radio", { name: "ben" }));

      expect(
        within(sheet).getByText(
          "ben hat bezahlt – dein Kontostand ändert sich erst beim Ausgleich.",
        ),
      ).toBeVisible();

      await typeAmount(sheet, "6");
      await pickCategory(sheet);
      await saveAndWait(sheet);

      expect(requests[0]?.body).toMatchObject({ paid_by: 2 });
    });
  });

  describe("errors", () => {
    it("shows client errors and sends nothing", async () => {
      const requests: Recorded[] = [];
      mockWrites(requests);
      renderRoute("/shared/10");

      const sheet = await openNewExpense();
      await save(sheet);

      expect(
        await within(sheet).findByText("Bitte einen Betrag eingeben."),
      ).toBeVisible();

      await typeAmount(sheet, "5");
      await save(sheet);

      expect(
        await within(sheet).findByText("Bitte eine Kategorie wählen."),
      ).toBeVisible();
      expect(requests).toHaveLength(0);
    });

    it("shows 422 messages, keeps the input and the sheet open", async () => {
      mockWrites([], 422);
      renderRoute("/shared/10");

      const sheet = await openNewExpense();
      await typeAmount(sheet, "99999999");
      await pickCategory(sheet);
      await save(sheet);

      expect(await within(sheet).findByText("Betrag zu hoch.")).toBeVisible();
      expect(
        await screen.findByText("Die Aufteilung ist ungültig."),
      ).toBeVisible();
      expect(within(sheet).getByLabelText("Betrag")).toHaveValue("99999999");
      expect(screen.getByRole("dialog")).toBeVisible();
    });

    it("toasts a 422 on the type or the payer, which have no message slot", async () => {
      mockWrites([], 422, {
        type: ["Typ ungültig."],
        paid_by: ["Zahler ungültig."],
      });
      renderRoute("/shared/10");

      const sheet = await openNewExpense();
      await typeAmount(sheet, "8");
      await pickCategory(sheet);
      await save(sheet);

      expect(
        await screen.findByText("Typ ungültig. Zahler ungültig."),
      ).toBeVisible();
      expect(screen.getByRole("dialog")).toBeVisible();
    });

    it("toasts a server failure, keeps the input and lets the user retry", async () => {
      mockWrites([], 500);
      renderRoute("/shared/10");

      const sheet = await openNewExpense();
      await typeAmount(sheet, "8");
      await pickCategory(sheet);
      await save(sheet);

      expect(
        await screen.findByText(
          "Etwas ist schiefgelaufen. Bitte später erneut versuchen.",
        ),
      ).toBeVisible();
      expect(within(sheet).getByLabelText("Betrag")).toHaveValue("8");
      expect(
        within(sheet).getByRole("button", { name: "Speichern" }),
      ).toBeEnabled();
    });
  });
});
