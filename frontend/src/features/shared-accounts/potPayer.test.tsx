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
import { mockGroup, tx } from "@/features/shared-accounts/groupFixtures";
import { renderRoute } from "@/test/render";
import { mockSession } from "@/test/session";

const activePot = { active: true, balance_cents: 200000 };

// Every keystroke re-renders the sheet; under coverage on a busy machine a typing journey takes longer.
vi.setConfig({ testTimeout: 15_000 });

function listOf(...rows: readonly object[]): Record<number, object> {
  return { 1: { data: rows, meta: { current_page: 1, last_page: 1 } } };
}

const potEntry = {
  ...tx("Miete", 1, [
    [1, 60000],
    [2, 60000],
  ]),
  paid_by: null,
  paid_from_pot: true,
  created_by: 2,
  can_edit: true,
};

describe("pot as payer (GEM-17, GEM-20)", () => {
  beforeEach(() => {
    mockSession();
    prepareSheet();
  });

  it("hides the pot chip without an active pot", async () => {
    mockGroup({ pot: { active: false, balance_cents: 0 } });
    renderRoute("/shared/10");

    const sheet = await openNewExpense();

    expect(
      within(sheet).queryByRole("radio", { name: "Kasse" }),
    ).not.toBeInTheDocument();
  });

  it("books an expense from the pot without a payer", async () => {
    mockGroup({ pot: activePot });
    const requests: Recorded[] = [];
    mockWrites(requests);
    renderRoute("/shared/10");

    const sheet = await openNewExpense();
    await typeAmount(sheet, "1200");
    await pickCategory(sheet);
    await userEvent.click(
      await within(sheet).findByRole("radio", { name: "Kasse" }),
    );
    await saveAndWait(sheet);

    expect(requests[0]?.body).toMatchObject({
      type: "expense",
      amount_cents: 120000,
      paid_from_pot: true,
    });
    expect(requests[0]?.body).not.toHaveProperty("paid_by");
  });

  it("keeps the pot chip for income, where the open chip goes", async () => {
    mockGroup({ pot: activePot });
    const requests: Recorded[] = [];
    mockWrites(requests);
    renderRoute("/shared/10");

    const sheet = await openNewExpense();
    await userEvent.click(
      await within(sheet).findByRole("radio", { name: "Kasse" }),
    );
    await userEvent.click(
      within(sheet).getByRole("radio", { name: "Einnahme" }),
    );

    expect(within(sheet).getByRole("radio", { name: "Kasse" })).toBeChecked();
    expect(
      within(sheet).queryByRole("radio", { name: "Offen" }),
    ).not.toBeInTheDocument();

    await typeAmount(sheet, "50");
    await pickCategory(sheet);
    await saveAndWait(sheet);

    expect(requests[0]?.body).toMatchObject({
      type: "income",
      paid_from_pot: true,
    });
  });

  it("preselects the pot when editing a pot entry and moves it to a member", async () => {
    mockGroup({ pot: activePot, pages: listOf(potEntry) });
    const requests: Recorded[] = [];
    mockWrites(requests);
    renderRoute("/shared/10");

    await userEvent.click(
      await screen.findByRole("button", { name: "Buchung bearbeiten: Miete" }),
    );
    const sheet = await screen.findByRole("dialog", {
      name: "Buchung bearbeiten",
    });

    expect(
      await within(sheet).findByRole("radio", { name: "Kasse" }),
    ).toBeChecked();

    await userEvent.click(within(sheet).getByRole("radio", { name: "Ich" }));
    await save(sheet);
    await waitFor(() => {
      expect(requests).toHaveLength(1);
    });

    expect(requests[0]?.body).toMatchObject({ paid_by: 1 });
    expect(requests[0]?.body).not.toHaveProperty("paid_from_pot");
  });

  it("lets the creator put an own open entry on the pot", async () => {
    const open = {
      ...tx("Offen", 1, [[1, 500]]),
      paid_by: null,
      can_edit: true,
    };
    mockGroup({ pot: activePot, pages: listOf(open) });
    const requests: Recorded[] = [];
    mockWrites(requests);
    renderRoute("/shared/10");

    await userEvent.click(
      await screen.findByRole("button", { name: "Buchung bearbeiten: Offen" }),
    );
    const sheet = await screen.findByRole("dialog", {
      name: "Buchung bearbeiten",
    });

    expect(within(sheet).getByRole("radio", { name: "Offen" })).toBeChecked();

    await userEvent.click(
      await within(sheet).findByRole("radio", { name: "Kasse" }),
    );
    await save(sheet);
    await waitFor(() => {
      expect(requests).toHaveLength(1);
    });

    expect(requests[0]?.body).toMatchObject({ paid_from_pot: true });
  });

  it("names the pot as payer and who recorded it, with no claim button", async () => {
    mockGroup({
      pot: activePot,
      pages: listOf({ ...potEntry, can_edit: false }),
    });
    renderRoute("/shared/10");

    expect(
      await screen.findByText(/Aus der Kasse · erfasst von ben/iu),
    ).toBeVisible();
    expect(screen.queryByText(/Zahler offen/u)).not.toBeInTheDocument();
    expect(
      screen.queryByRole("button", { name: /Ich habe bezahlt/u }),
    ).not.toBeInTheDocument();
  });

  it("warns when a booking takes the pot below zero and still saves", async () => {
    mockGroup({ pot: { active: true, balance_cents: 1000 } });
    const requests: Recorded[] = [];
    mockWrites(requests);
    renderRoute("/shared/10");

    const sheet = await openNewExpense();
    await typeAmount(sheet, "20");
    await pickCategory(sheet);

    expect(within(sheet).queryByText(/ins Minus/u)).not.toBeInTheDocument();

    await userEvent.click(
      await within(sheet).findByRole("radio", { name: "Kasse" }),
    );

    expect(within(sheet).getByText(/ins Minus/u)).toBeVisible();

    await saveAndWait(sheet);

    expect(requests).toHaveLength(1);
  });

  it("gives back the entry's own amount when judging an edit", async () => {
    mockGroup({
      pot: { active: true, balance_cents: 0 },
      pages: listOf({ ...potEntry, created_by: 1 }),
    });
    renderRoute("/shared/10");

    await userEvent.click(
      await screen.findByRole("button", { name: "Buchung bearbeiten: Miete" }),
    );
    const sheet = await screen.findByRole("dialog", {
      name: "Buchung bearbeiten",
    });
    await within(sheet).findByRole("radio", { name: "Kasse" });

    expect(within(sheet).queryByText(/ins Minus/u)).not.toBeInTheDocument();
  });

  it("does not warn for income into the pot", async () => {
    mockGroup({ pot: { active: true, balance_cents: 0 } });
    renderRoute("/shared/10");

    const sheet = await openNewExpense();
    await typeAmount(sheet, "20");
    await userEvent.click(
      await within(sheet).findByRole("radio", { name: "Kasse" }),
    );
    await userEvent.click(
      within(sheet).getByRole("radio", { name: "Einnahme" }),
    );

    expect(within(sheet).queryByText(/ins Minus/u)).not.toBeInTheDocument();
  });

  it("explains what the pot as payer means", async () => {
    mockGroup({ pot: activePot });
    renderRoute("/shared/10");

    const sheet = await openNewExpense();
    await userEvent.click(
      await within(sheet).findByRole("radio", { name: "Kasse" }),
    );

    expect(within(sheet).getByText(/keine Schulden/u)).toBeVisible();
  });
});
