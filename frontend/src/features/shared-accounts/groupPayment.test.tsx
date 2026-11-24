import { screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { http, HttpResponse } from "msw";

import {
  mockWrites,
  openNewExpense,
  pickCategory,
  prepareSheet,
  saveAndWait,
  typeAmount,
  type Recorded,
} from "@/features/shared-accounts/expenseFixtures";
import {
  bensCard,
  mockGroup,
  tx,
} from "@/features/shared-accounts/groupFixtures";
import { server } from "@/test/msw-server";
import { renderRoute } from "@/test/render";
import { mockSession } from "@/test/session";

const withCard = {
  private_cards: [bensCard],
  last_used: { payment_method: "private_card", card_id: 55 },
};

// Every keystroke re-renders the sheet; under coverage on a busy machine a typing journey needs more than 5 s.
vi.setConfig({ testTimeout: 15_000 });

function payment(sheet: HTMLElement): HTMLElement {
  return within(sheet).getByRole("radiogroup", { name: "Zahlungsart" });
}

async function fill(sheet: HTMLElement): Promise<void> {
  await typeAmount(sheet, "10");
  await pickCategory(sheet);
}

describe("payment method of a group booking (TRA-07)", () => {
  beforeEach(() => {
    mockSession();
    prepareSheet();
  });

  it("offers cash, private transfer and the private cards, cash first", async () => {
    mockGroup({ paymentMethods: { ...withCard, last_used: null } });
    renderRoute("/shared/10");

    const sheet = await openNewExpense();
    const options = await within(payment(sheet)).findAllByRole("radio");

    expect(options.map((option) => option.textContent)).toStrictEqual([
      "Bar",
      "Überweisung (privat)",
      "1234 – ben privat",
    ]);
    expect(
      within(payment(sheet)).getByRole("radio", { name: "Bar" }),
    ).toBeChecked();
  });

  it("pays with a group card, a shared transfer or my card of another group", async () => {
    mockGroup({
      paymentMethods: {
        ...withCard,
        last_used: null,
        group_cards: [
          { id: 7, digits: "9876", holder: { id: 1, name: "ann" } },
        ],
        foreign_group_cards: [
          { id: 8, digits: "5555", group: { id: 20, name: "Haushalt" } },
        ],
        shared_transfer: true,
      },
    });
    const requests: Recorded[] = [];
    mockWrites(requests);
    renderRoute("/shared/10");

    const sheet = await openNewExpense();
    const options = await within(payment(sheet)).findAllByRole("radio");

    expect(options.map((option) => option.textContent)).toStrictEqual([
      "9876 – ann",
      "Überweisung vom Gemeinschaftskonto",
      "Bar",
      "Überweisung (privat)",
      "1234 – ben privat",
      "5555 – Haushalt",
    ]);

    await userEvent.click(
      within(payment(sheet)).getByRole("radio", { name: "9876 – ann" }),
    );

    expect(within(sheet).getByText("Gemeinschaftskonto")).toBeVisible();

    await fill(sheet);
    await saveAndWait(sheet);

    expect(requests[0]?.body).toMatchObject({
      payment_method: "group_card",
      card_id: 7,
      paid_by: null,
    });
  });

  it("books cash by default with the payer chips and the open payer", async () => {
    mockGroup();
    const requests: Recorded[] = [];
    mockWrites(requests);
    renderRoute("/shared/10");

    const sheet = await openNewExpense();
    await fill(sheet);

    expect(within(sheet).getByRole("radio", { name: "Offen" })).toBeVisible();

    await saveAndWait(sheet);

    expect(requests[0]?.body).toMatchObject({
      payment_method: "cash",
      paid_by: 1,
    });
    expect(requests[0]?.body).not.toHaveProperty("card_id");
  });

  it("starts with my last used method and card", async () => {
    mockGroup({ paymentMethods: withCard });
    const requests: Recorded[] = [];
    mockWrites(requests);
    renderRoute("/shared/10");

    const sheet = await openNewExpense();

    await waitFor(() => {
      expect(
        within(payment(sheet)).getByRole("radio", {
          name: "1234 – ben privat",
        }),
      ).toBeChecked();
    });

    expect(
      within(sheet).queryByRole("radiogroup", { name: "Bezahlt von" }),
    ).not.toBeInTheDocument();
    expect(
      within(sheet).getByText("ben hat bezahlt", { exact: false }),
    ).toBeVisible();

    await fill(sheet);
    await saveAndWait(sheet);

    expect(requests[0]?.body).toMatchObject({
      payment_method: "private_card",
      card_id: 55,
      paid_by: 2,
    });
  });

  it("keeps the payer chips for a private transfer but drops the open payer", async () => {
    mockGroup();
    const requests: Recorded[] = [];
    mockWrites(requests);
    renderRoute("/shared/10");

    const sheet = await openNewExpense();
    await userEvent.click(
      await within(payment(sheet)).findByRole("radio", {
        name: "Überweisung (privat)",
      }),
    );

    expect(within(sheet).getByRole("radio", { name: "ben" })).toBeVisible();
    expect(
      within(sheet).queryByRole("radio", { name: "Offen" }),
    ).not.toBeInTheDocument();

    await fill(sheet);
    await saveAndWait(sheet);

    expect(requests[0]?.body).toMatchObject({
      payment_method: "private_transfer",
    });
  });

  it("returns to me as payer when leaving a card", async () => {
    mockGroup({ paymentMethods: withCard });
    renderRoute("/shared/10");

    const sheet = await openNewExpense();
    await userEvent.click(
      await within(payment(sheet)).findByRole("radio", { name: "Bar" }),
    );

    expect(within(sheet).getByRole("radio", { name: "Ich" })).toBeChecked();
  });

  it("prefills the method of an entry I edit", async () => {
    const entry = {
      ...tx("Tanken", 2, [[2, 2000]]),
      created_by: 1,
      can_edit: true,
      payment_method: "private_card",
      card_digits: "1234",
    };
    mockGroup({
      paymentMethods: { ...withCard, last_used: null },
      pages: { 1: { data: [entry], meta: { current_page: 1, last_page: 1 } } },
    });
    renderRoute("/shared/10");

    await userEvent.click(
      await screen.findByRole("button", { name: "Buchung bearbeiten: Tanken" }),
    );
    const sheet = await screen.findByRole("dialog", {
      name: "Buchung bearbeiten",
    });

    await waitFor(() => {
      expect(
        within(payment(sheet)).getByRole("radio", {
          name: "1234 – ben privat",
        }),
      ).toBeChecked();
    });
  });

  it("sends no card when two cards of the owner share the ending", async () => {
    const entry = {
      ...tx("Tanken", 2, [[2, 2000]]),
      created_by: 1,
      can_edit: true,
      payment_method: "private_card",
      card_digits: "1234",
    };
    const requests: Recorded[] = [];
    mockGroup({
      paymentMethods: {
        private_cards: [bensCard, { ...bensCard, id: 56 }],
        last_used: null,
      },
      pages: { 1: { data: [entry], meta: { current_page: 1, last_page: 1 } } },
    });
    mockWrites(requests);
    renderRoute("/shared/10");

    await userEvent.click(
      await screen.findByRole("button", { name: "Buchung bearbeiten: Tanken" }),
    );
    const sheet = await screen.findByRole("dialog", {
      name: "Buchung bearbeiten",
    });
    await within(payment(sheet)).findAllByRole("radio");
    await saveAndWait(sheet, "Buchung aktualisiert.");

    expect(requests[0]?.body).not.toHaveProperty("card_id");
    expect(requests[0]?.body).not.toHaveProperty("payment_method");
  });

  it("hides the payment of a claimed entry", async () => {
    const entry = {
      ...tx("Tanken", 1, [[1, 2000]]),
      can_edit: true,
      claimed: true,
    };
    mockGroup({
      pages: { 1: { data: [entry], meta: { current_page: 1, last_page: 1 } } },
    });
    renderRoute("/shared/10");

    await userEvent.click(
      await screen.findByRole("button", { name: "Buchung bearbeiten: Tanken" }),
    );
    const sheet = await screen.findByRole("dialog", {
      name: "Buchung bearbeiten",
    });
    await within(sheet).findByLabelText("Betrag");

    expect(
      within(sheet).queryByRole("radiogroup", { name: "Zahlungsart" }),
    ).not.toBeInTheDocument();
  });

  it("sends the method with a repeating rule", async () => {
    mockGroup({ paymentMethods: withCard });
    const requests: Recorded[] = [];
    mockWrites(requests);
    server.use(
      http.post(
        "/api/v1/shared-accounts/10/recurring-transactions",
        async ({ request }) => {
          requests.push({
            method: "POST",
            url: new URL(request.url).pathname,
            body: await request.json(),
          });

          return new HttpResponse(null, { status: 201 });
        },
      ),
    );
    renderRoute("/shared/10");

    const sheet = await openNewExpense();
    await fill(sheet);
    await userEvent.click(
      within(sheet).getByRole("switch", { name: "Automatisch wiederholen" }),
    );
    await saveAndWait(sheet, "Wiederkehrende Buchung angelegt.");

    expect(requests[0]?.body).toMatchObject({
      payment_method: "private_card",
      card_id: 55,
      paid_by: 2,
    });
  });

  it("shows the method on every row", async () => {
    const row = (
      name: string,
      method: string,
      digits: string | null,
    ): object => ({
      ...tx(name, 2, [[2, 2000]]),
      payment_method: method,
      card_digits: digits,
    });
    mockGroup({
      pages: {
        1: {
          data: [
            row("Cash", "cash", null),
            row("Transfer", "private_transfer", null),
            row("Karte", "private_card", "1234"),
          ],
          meta: { current_page: 1, last_page: 1 },
        },
      },
    });
    renderRoute("/shared/10");

    const list = await screen.findByRole("list", { name: "Buchungen" });

    expect(within(list).getByText("Bar")).toBeVisible();
    expect(within(list).getByText("Überweisung")).toBeVisible();
    expect(within(list).getByText("1234 – ben privat")).toBeVisible();
  });
});
