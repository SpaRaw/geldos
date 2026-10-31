import { within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";

import {
  memberInput,
  mockWrites,
  openNewExpense,
  saveAndWait,
  startSplit,
  typeAmount,
  type Recorded,
} from "@/features/shared-accounts/expenseFixtures";
import { mockGroup } from "@/features/shared-accounts/groupFixtures";
import { prepareSheet } from "@/features/shared-accounts/expenseFixtures";
import { renderRoute } from "@/test/render";
import { mockSession } from "@/test/session";

function saveButton(sheet: HTMLElement): HTMLElement {
  return within(sheet).getByRole("button", { name: "Speichern" });
}

function status(sheet: HTMLElement): HTMLElement {
  return within(sheet).getByRole("status");
}

// Every keystroke re-renders the sheet; under coverage on a busy machine a typing journey needs more than 5 s.
vi.setConfig({ testTimeout: 15_000 });

describe("shared expense form: absolute and percent split", () => {
  beforeEach(() => {
    mockSession();
    mockGroup();
    prepareSheet();
  });

  describe("absolute", () => {
    it("counts down what is still open", async () => {
      renderRoute("/shared/10");

      const sheet = await startSplit("Beträge", "10");

      expect(status(sheet)).toHaveTextContent("noch 10,00 € offen");

      await userEvent.type(memberInput(sheet, "Du"), "4");
      await userEvent.type(memberInput(sheet, "ben"), "3");

      expect(status(sheet)).toHaveTextContent("noch 3,00 € offen");

      await userEvent.type(memberInput(sheet, "cleo"), "3,00");

      expect(status(sheet)).toHaveTextContent("✓");
    });

    it("keeps save disabled until the amounts add up", async () => {
      renderRoute("/shared/10");

      const sheet = await startSplit("Beträge", "10");
      await userEvent.type(memberInput(sheet, "Du"), "4");

      expect(saveButton(sheet)).toBeDisabled();

      await userEvent.type(memberInput(sheet, "ben"), "6");

      expect(saveButton(sheet)).toBeEnabled();
    });

    it("books the typed amounts as cents", async () => {
      const requests: Recorded[] = [];
      mockWrites(requests);
      renderRoute("/shared/10");

      const sheet = await startSplit("Beträge", "10");
      await userEvent.type(memberInput(sheet, "Du"), "4");
      await userEvent.type(memberInput(sheet, "ben"), "3");
      await userEvent.type(memberInput(sheet, "cleo"), "3,00");
      await saveAndWait(sheet);

      expect(requests[0]?.body).toMatchObject({
        amount_cents: 1000,
        split: {
          mode: "absolute",
          participants: [
            { user_id: 1, value: 400 },
            { user_id: 2, value: 300 },
            { user_id: 3, value: 300 },
          ],
        },
      });
    });

    it("says when the amounts are too much", async () => {
      renderRoute("/shared/10");

      const sheet = await startSplit("Beträge", "10");
      await userEvent.type(memberInput(sheet, "Du"), "7");
      await userEvent.type(memberInput(sheet, "ben"), "4");

      expect(status(sheet)).toHaveTextContent("1,00 € zu viel");
      expect(saveButton(sheet)).toBeDisabled();
    });

    it("leaves members without a value out of the split", async () => {
      const requests: Recorded[] = [];
      mockWrites(requests);
      renderRoute("/shared/10");

      const sheet = await startSplit("Beträge", "10");
      await userEvent.type(memberInput(sheet, "Du"), "7");
      await userEvent.type(memberInput(sheet, "ben"), "3");
      await saveAndWait(sheet);

      expect(requests[0]?.body).toMatchObject({
        split: {
          participants: [
            { user_id: 1, value: 700 },
            { user_id: 2, value: 300 },
          ],
        },
      });
    });

    it("asks for the amount first, then follows it", async () => {
      renderRoute("/shared/10");

      const sheet = await openNewExpense();
      await userEvent.click(
        within(sheet).getByRole("radio", { name: "Beträge" }),
      );

      expect(status(sheet)).toHaveTextContent("Gib zuerst den Betrag ein.");

      await typeAmount(sheet, "2");

      expect(status(sheet)).toHaveTextContent("noch 2,00 € offen");
    });

    it("flags a value that is not a number and keeps save disabled", async () => {
      renderRoute("/shared/10");

      const sheet = await startSplit("Beträge", "10");
      await userEvent.type(memberInput(sheet, "Du"), "zehn");

      expect(memberInput(sheet, "Du")).toBeInvalid();
      expect(
        within(sheet).getByText("Ungültiger Betrag. Beispiel: 12,50"),
      ).toBeVisible();
      expect(saveButton(sheet)).toBeDisabled();
    });

    it("starts empty again after a mode change", async () => {
      renderRoute("/shared/10");

      const sheet = await startSplit("Beträge", "10");
      await userEvent.type(memberInput(sheet, "Du"), "4");
      await userEvent.click(
        within(sheet).getByRole("radio", { name: "Prozent" }),
      );

      expect(memberInput(sheet, "Du")).toHaveValue("");

      await userEvent.click(
        within(sheet).getByRole("radio", { name: "Beträge" }),
      );

      expect(memberInput(sheet, "Du")).toHaveValue("");
    });
  });

  describe("percent", () => {
    it("counts to 100 %", async () => {
      renderRoute("/shared/10");

      const sheet = await startSplit("Prozent", "100");

      expect(status(sheet)).toHaveTextContent("noch 100 % offen");

      await userEvent.type(memberInput(sheet, "Du"), "50");
      await userEvent.type(memberInput(sheet, "ben"), "45");

      expect(status(sheet)).toHaveTextContent("noch 5 % offen");

      await userEvent.type(memberInput(sheet, "cleo"), "5,5");

      expect(status(sheet)).toHaveTextContent("0,5 % zu viel");

      await userEvent.clear(memberInput(sheet, "cleo"));
      await userEvent.type(memberInput(sheet, "cleo"), "5");

      expect(status(sheet)).toHaveTextContent("✓");
    });

    it("keeps save disabled until the shares reach 100 %", async () => {
      renderRoute("/shared/10");

      const sheet = await startSplit("Prozent", "100");
      await userEvent.type(memberInput(sheet, "Du"), "50");
      await userEvent.type(memberInput(sheet, "ben"), "45");

      expect(saveButton(sheet)).toBeDisabled();

      await userEvent.type(memberInput(sheet, "cleo"), "5");

      expect(saveButton(sheet)).toBeEnabled();
    });

    it("sends the percent as text with a dot", async () => {
      const requests: Recorded[] = [];
      mockWrites(requests);
      renderRoute("/shared/10");

      const sheet = await startSplit("Prozent", "100");
      await userEvent.type(memberInput(sheet, "Du"), "50");
      await userEvent.type(memberInput(sheet, "ben"), "45");
      await userEvent.type(memberInput(sheet, "cleo"), "5");
      await saveAndWait(sheet);

      expect(requests[0]?.body).toMatchObject({
        split: {
          mode: "percent",
          participants: [
            { user_id: 1, value: "50.00" },
            { user_id: 2, value: "45.00" },
            { user_id: 3, value: "5.00" },
          ],
        },
      });
    });

    it("accepts thirds and shows the cents each member gets", async () => {
      const requests: Recorded[] = [];
      mockWrites(requests);
      renderRoute("/shared/10");

      const sheet = await startSplit("Prozent", "1");
      await userEvent.type(memberInput(sheet, "Du"), "33,33");
      await userEvent.type(memberInput(sheet, "ben"), "33,33");
      await userEvent.type(memberInput(sheet, "cleo"), "33,34");

      expect(within(sheet).getAllByText("0,33 €")).toHaveLength(2);
      expect(within(sheet).getByText("0,34 €")).toBeVisible();

      await saveAndWait(sheet);

      expect(requests[0]?.body).toMatchObject({
        split: {
          participants: [
            { user_id: 1, value: "33.33" },
            { user_id: 2, value: "33.33" },
            { user_id: 3, value: "33.34" },
          ],
        },
      });
    });
  });
});
