import { screen, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";

import {
  mockWrites,
  openNewExpense,
  pickCategory,
  prepareSheet,
  type Recorded,
} from "@/features/shared-accounts/expenseFixtures";
import { mockGroup } from "@/features/shared-accounts/groupFixtures";
import { i18n } from "@/i18n";
import { renderRoute } from "@/test/render";
import { mockSession, mockSettings } from "@/test/session";

// Every keystroke re-renders the sheet; under coverage on a busy machine a typing journey needs more than 5 s.
vi.setConfig({ testTimeout: 15_000 });

describe("shared expense form in English", () => {
  beforeEach(async () => {
    await i18n.changeLanguage("en");
    mockSession();
    mockSettings({ locale: "en", paypal_me_name: null });
    mockGroup();
    prepareSheet();
  });

  it("reads amounts and percent the English way and words the remainder", async () => {
    const requests: Recorded[] = [];
    mockWrites(requests);
    renderRoute("/shared/10");

    const sheet = await openNewExpense(
      "Add transaction",
      "New group transaction",
      "Amount",
    );
    await userEvent.type(within(sheet).getByLabelText("Amount"), "1,234.50");
    await pickCategory(sheet, /^Category/u);

    expect(
      within(sheet).getByText("between 3 people · €411.50 each"),
    ).toBeVisible();

    await userEvent.click(
      within(sheet).getByRole("radio", { name: "Percent" }),
    );
    await userEvent.type(
      within(sheet).getByRole("textbox", { name: "You" }),
      "33.33",
    );

    expect(within(sheet).getByRole("status")).toHaveTextContent("66.67% left");

    await userEvent.type(
      within(sheet).getByRole("textbox", { name: "ben" }),
      "66.67",
    );

    expect(within(sheet).getByRole("status")).toHaveTextContent("✓");

    await userEvent.click(within(sheet).getByRole("button", { name: "Save" }));

    expect(await screen.findByText("Transaction saved.")).toBeVisible();
    expect(requests[0]?.body).toMatchObject({
      amount_cents: 123450,
      split: {
        mode: "percent",
        participants: [
          { user_id: 1, value: "33.33" },
          { user_id: 2, value: "66.67" },
        ],
      },
    });
  });
});
