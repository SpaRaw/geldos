import { screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { http, HttpResponse } from "msw";

import { prepareSheet } from "@/features/shared-accounts/expenseFixtures";
import { mockGroup } from "@/features/shared-accounts/groupFixtures";
import { todayIso } from "@/features/savings/schemas";
import { cash, main, mockList } from "@/test/accounts";
import { server } from "@/test/msw-server";
import { renderRoute } from "@/test/render";
import { mockSession } from "@/test/session";

const movementsUrl = "/api/v1/shared-accounts/10/pot/movements";
const rulesUrl = "/api/v1/shared-accounts/10/pot/movement-rules";

// Every keystroke re-renders the sheet; under coverage on a busy machine a typing journey takes longer.
vi.setConfig({ testTimeout: 15_000 });

function recordPost(url: string): { body: () => unknown } {
  let body: unknown = null;
  server.use(
    http.post(url, async ({ request }) => {
      body = await request.json();

      return HttpResponse.json({ data: {} }, { status: 201 });
    }),
  );

  return { body: () => body };
}

async function openSheet(action: string, title: string): Promise<HTMLElement> {
  await userEvent.click(await screen.findByRole("button", { name: action }));
  const sheet = await screen.findByRole("dialog", { name: title });
  await within(sheet).findByRole("radio", { name: main.name });

  return sheet;
}

describe("contribution and payout sheet (GEM-18, GEM-20)", () => {
  beforeEach(() => {
    mockSession();
    prepareSheet();
    mockList([main, cash]);
    mockGroup({ bank: { balance_cents: 5000 } });
  });

  it("books a contribution on the preselected main account, dated today", async () => {
    const post = recordPost(movementsUrl);
    renderRoute("/shared/10");

    const sheet = await openSheet("Einzahlen", "In die Kasse einzahlen");

    expect(within(sheet).getByRole("radio", { name: main.name })).toBeChecked();
    expect(within(sheet).getByLabelText("Datum")).toHaveValue(todayIso());

    await userEvent.type(within(sheet).getByLabelText("Betrag"), "1000");
    await userEvent.click(
      within(sheet).getByRole("button", { name: "Speichern" }),
    );

    await screen.findByText("Einzahlung gebucht.");

    expect(post.body()).toStrictEqual({
      kind: "contribution",
      amount_cents: 100000,
      booked_on: todayIso(),
      account_id: main.id,
    });
  });

  it("books a payout on a chosen account with a description", async () => {
    const post = recordPost(movementsUrl);
    renderRoute("/shared/10");

    const sheet = await openSheet("Auszahlen", "Aus der Kasse auszahlen");
    await userEvent.type(within(sheet).getByLabelText("Betrag"), "20");
    await userEvent.type(
      within(sheet).getByLabelText("Beschreibung"),
      "Rückgabe",
    );
    await userEvent.click(
      within(sheet).getByRole("radio", { name: cash.name }),
    );
    await userEvent.click(
      within(sheet).getByRole("button", { name: "Speichern" }),
    );

    await screen.findByText("Auszahlung gebucht.");

    expect(post.body()).toStrictEqual({
      kind: "payout",
      amount_cents: 2000,
      booked_on: todayIso(),
      description: "Rückgabe",
      account_id: cash.id,
    });
  });

  it("creates a rule when repeating", async () => {
    const movement = recordPost(movementsUrl);
    const rule = recordPost(rulesUrl);
    renderRoute("/shared/10");

    const sheet = await openSheet("Einzahlen", "In die Kasse einzahlen");
    await userEvent.type(within(sheet).getByLabelText("Betrag"), "1000");
    await userEvent.click(
      within(sheet).getByRole("switch", { name: "Automatisch wiederholen" }),
    );
    await userEvent.click(
      within(sheet).getByRole("radio", { name: "Jährlich" }),
    );
    await userEvent.type(within(sheet).getByLabelText(/^Ende/u), "2027-12-31");
    await userEvent.click(
      within(sheet).getByRole("button", { name: "Speichern" }),
    );

    await screen.findByText("Wiederkehrende Buchung angelegt.");

    expect(rule.body()).toStrictEqual({
      kind: "contribution",
      amount_cents: 100000,
      interval: "yearly",
      start_on: todayIso(),
      end_on: "2027-12-31",
      account_id: main.id,
    });
    expect(movement.body()).toBeNull();
  });

  it("warns about a payout above the balance and still saves", async () => {
    const post = recordPost(movementsUrl);
    renderRoute("/shared/10");

    const sheet = await openSheet("Auszahlen", "Aus der Kasse auszahlen");
    await userEvent.type(within(sheet).getByLabelText("Betrag"), "50");

    expect(within(sheet).queryByText(/ins Minus/u)).not.toBeInTheDocument();

    await userEvent.type(within(sheet).getByLabelText("Betrag"), "1");

    expect(within(sheet).getByText(/ins Minus/u)).toBeVisible();

    await userEvent.click(
      within(sheet).getByRole("button", { name: "Speichern" }),
    );
    await waitFor(() => {
      expect(post.body()).not.toBeNull();
    });
  });

  it("does not warn about a contribution", async () => {
    renderRoute("/shared/10");

    const sheet = await openSheet("Einzahlen", "In die Kasse einzahlen");
    await userEvent.type(within(sheet).getByLabelText("Betrag"), "9000");

    expect(within(sheet).queryByText(/ins Minus/u)).not.toBeInTheDocument();
  });

  it("shows a 422 at the field", async () => {
    server.use(
      http.post(movementsUrl, () =>
        HttpResponse.json(
          { message: "x", errors: { amount_cents: ["Zu viel."] } },
          { status: 422 },
        ),
      ),
    );
    renderRoute("/shared/10");

    const sheet = await openSheet("Einzahlen", "In die Kasse einzahlen");
    await userEvent.type(within(sheet).getByLabelText("Betrag"), "10");
    await userEvent.click(
      within(sheet).getByRole("button", { name: "Speichern" }),
    );

    expect(await within(sheet).findByText("Zu viel.")).toBeVisible();
  });

  it("refuses an empty amount", async () => {
    const post = recordPost(movementsUrl);
    renderRoute("/shared/10");

    const sheet = await openSheet("Einzahlen", "In die Kasse einzahlen");
    await userEvent.click(
      within(sheet).getByRole("button", { name: "Speichern" }),
    );

    expect(await within(sheet).findAllByRole("alert")).not.toHaveLength(0);
    expect(post.body()).toBeNull();
  });

  it("refreshes the bank balance after saving", async () => {
    let balance = 5000;
    server.use(
      http.get("/api/v1/shared-accounts/10", () =>
        HttpResponse.json({
          data: {
            id: 10,
            name: "Urlaub",
            settlement_mode: "manual",
            has_bank_account: true,
            bank_balance_cents: balance,
            members: [{ id: 1, username: "anna" }],
          },
        }),
      ),
      http.post(movementsUrl, () => {
        balance = 105000;

        return HttpResponse.json({ data: {} }, { status: 201 });
      }),
    );
    renderRoute("/shared/10");

    const sheet = await openSheet("Einzahlen", "In die Kasse einzahlen");
    await userEvent.type(within(sheet).getByLabelText("Betrag"), "1000");
    await userEvent.click(
      within(sheet).getByRole("button", { name: "Speichern" }),
    );

    expect(await screen.findByText(/1\.050,00/u)).toBeVisible();
  });
});
