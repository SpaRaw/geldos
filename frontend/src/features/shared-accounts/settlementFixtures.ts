import { screen, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { http, HttpResponse } from "msw";

import {
  mockGroup,
  noBank,
  owing,
  type PaymentFixture,
} from "@/features/shared-accounts/groupFixtures";
import { server } from "@/test/msw-server";
import { renderRoute } from "@/test/render";

export const PAID_AT = "2026-10-20T10:00:00+00:00";

const settledBalances = {
  members: [
    { user_id: 1, net_cents: 0 },
    { user_id: 2, net_cents: 0 },
    { user_id: 3, net_cents: 0 },
  ],
  debts: [],
  open_entry_count: 0,
};

export interface SettlementMock {
  readonly triggers: () => number;
  readonly paid: () => number;
  readonly confirmed: () => number;
  /** How often the group screen and the sheet asked for their data. */
  readonly reads: () => { payments: number; balances: number; group: number };
}

export interface SettlementOptions {
  /** Unconfirmed payments the API already holds. */
  readonly open?: readonly PaymentFixture[];
  /** What `POST .../settlements` creates. */
  readonly created?: readonly PaymentFixture[];
}

/** A small stateful API for group 10: payments change when they are triggered, paid or confirmed. */
export function mockSettlement(
  options: SettlementOptions = {},
): SettlementMock {
  // Copies, so a test that marks a payment as paid does not change the shared fixture.
  const copy = (list: readonly PaymentFixture[] = []): PaymentFixture[] =>
    list.map((payment) => ({ ...payment }));
  let payments = copy(options.open);
  const calls = {
    triggers: 0,
    paid: 0,
    confirmed: 0,
    payments: 0,
    balances: 0,
    group: 0,
  };
  const find = (id: unknown): PaymentFixture | undefined =>
    payments.find((payment) => String(payment.id) === id);

  mockGroup();
  server.use(
    http.get("/api/v1/shared-accounts/10", () => {
      calls.group += 1;

      return HttpResponse.json({
        data: {
          id: 10,
          name: "Urlaub",
          settlement_mode: "manual",
          ...noBank,
          members: ["anna", "ben", "cleo"].map((username, index) => ({
            id: index + 1,
            username,
          })),
        },
      });
    }),
    http.get("/api/v1/shared-accounts/10/balances", () => {
      calls.balances += 1;

      // Like the server: a confirmed payment counts in the balances (here: the last one settles the group).
      return HttpResponse.json({
        data: calls.confirmed > 0 ? settledBalances : owing,
      });
    }),
    http.get("/api/v1/shared-accounts/10/settlement-payments", () => {
      calls.payments += 1;

      return HttpResponse.json({
        data: payments.filter((payment) => payment.confirmed_at === null),
      });
    }),
    http.post("/api/v1/shared-accounts/10/settlements", () => {
      calls.triggers += 1;
      payments = copy(options.created);

      return HttpResponse.json({ data: payments }, { status: 201 });
    }),
    http.post("/api/v1/settlement-payments/:id/paid", ({ params }) => {
      calls.paid += 1;
      const payment = find(params["id"]);
      if (payment === undefined) {
        return new HttpResponse(null, { status: 404 });
      }
      payment.paid_at = PAID_AT;

      return HttpResponse.json({ data: payment });
    }),
    http.post("/api/v1/settlement-payments/:id/confirm", ({ params }) => {
      calls.confirmed += 1;
      const payment = find(params["id"]);
      if (payment === undefined) {
        return new HttpResponse(null, { status: 404 });
      }
      payment.confirmed_at = PAID_AT;

      return HttpResponse.json({ data: payment });
    }),
  );

  return {
    triggers: () => calls.triggers,
    paid: () => calls.paid,
    confirmed: () => calls.confirmed,
    reads: () => ({
      payments: calls.payments,
      balances: calls.balances,
      group: calls.group,
    }),
  };
}

/** Opens the group screen, then the settings sheet, and taps the Ausgleichen button there. */
export async function openSheet(
  button = "Ausgleichen",
  title = "Ausgleich · Urlaub",
  settings = "Gruppeneinstellungen",
): Promise<HTMLElement> {
  renderRoute("/shared/10");
  await userEvent.click(await screen.findByRole("button", { name: settings }));
  await userEvent.click(await screen.findByRole("button", { name: button }));

  return screen.findByRole("dialog", { name: title });
}

/** The row of one payment, found by its route text such as "Du → ben". */
export async function paymentRow(
  sheet: HTMLElement,
  route: string,
): Promise<HTMLElement> {
  const rows = await within(sheet).findAllByRole("listitem");
  const found = rows.find(
    (candidate) => within(candidate).queryByText(route) !== null,
  );
  if (found === undefined) {
    throw new Error(`No payment row for ${route}`);
  }

  return found;
}
