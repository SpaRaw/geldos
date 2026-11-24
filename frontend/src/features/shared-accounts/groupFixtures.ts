import { http, HttpResponse, type JsonBodyType } from "msw";

import { server } from "@/test/msw-server";
import type { SharedPaymentMethod } from "@/features/shared-accounts/paymentOptionsApi";

const anna = { id: 1, username: "anna" };
const ben = { id: 2, username: "ben" };
const cleo = { id: 3, username: "cleo" };

/** Balances where anna (the signed-in user) owes ben 15 and cleo 5. */
export const owing = {
  members: [
    { user_id: 1, net_cents: -2000 },
    { user_id: 2, net_cents: 1500 },
    { user_id: 3, net_cents: 500 },
  ],
  debts: [
    { from_user_id: 1, to_user_id: 2, cents: 1500 },
    { from_user_id: 1, to_user_id: 3, cents: 500 },
  ],
  open_entry_count: 0,
} satisfies JsonBodyType;

/** A group without a bank account, as the API sends it. */
export const noBank = { has_bank_account: false, bank_balance_cents: 0 };

export interface GroupMock {
  readonly mode?: string;
  /** A group with a bank account and its balance. */
  readonly bank?: { readonly balance_cents: number };
  readonly balances?: JsonBodyType;
  readonly pages?: Record<number, JsonBodyType>;
  /** Unconfirmed settlement payments; none by default. */
  readonly openPayments?: readonly JsonBodyType[];
  /** Answer of `GET .../payment-methods`; no private cards and cash as last used by default. */
  readonly paymentMethods?: JsonBodyType;
}

/** Ben private card, as `payment-methods` lists it. */
export const bensCard = {
  id: 55,
  digits: "1234",
  owner: { id: 2, name: "ben" },
};

export const cashOnly = {
  private_cards: [],
  last_used: { payment_method: "cash", card_id: null },
} satisfies JsonBodyType;

/** Answers the group endpoints for shared account 10 (anna, ben, cleo). */
export function mockGroup(options: GroupMock = {}): void {
  const pages: Record<number, JsonBodyType> = options.pages ?? {
    1: { data: [], meta: { current_page: 1, last_page: 1 } },
  };
  server.use(
    http.get("/api/v1/shared-accounts/10", () =>
      HttpResponse.json({
        data: {
          id: 10,
          name: "Urlaub",
          settlement_mode: options.mode ?? "manual",
          has_bank_account: options.bank !== undefined,
          bank_balance_cents: options.bank?.balance_cents ?? 0,
          members: [anna, ben, cleo],
        },
      }),
    ),
    http.get("/api/v1/shared-accounts/10/payment-methods", () =>
      HttpResponse.json({ data: options.paymentMethods ?? cashOnly }),
    ),
    http.get("/api/v1/shared-accounts/10/balances", () =>
      HttpResponse.json({ data: options.balances ?? owing }),
    ),
    http.get("/api/v1/shared-accounts/10/pot/movements", () =>
      HttpResponse.json({
        data: [],
        meta: { current_page: 1, last_page: 1, total: 0 },
      }),
    ),
    http.get("/api/v1/shared-accounts/10/settlement-payments", () =>
      HttpResponse.json({ data: options.openPayments ?? [] }),
    ),
    http.get("/api/v1/shared-accounts/10/transactions", ({ request }) => {
      const page = Number(new URL(request.url).searchParams.get("page") ?? "1");

      return HttpResponse.json(pages[page]);
    }),
  );
}

export interface TxFixture {
  id: number;
  shared_account_id: number;
  type: "expense" | "income";
  amount_cents: number;
  booked_on: string;
  description: string | null;
  category: { id: number; name: string };
  paid_by: number | null;
  payment_method: SharedPaymentMethod;
  card_digits: string | null;
  card_holder: { id: number; name: string } | null;
  card_group: string | null;
  claimed: boolean;
  created_by: number;
  split: {
    mode: "equal" | "absolute" | "percent";
    shares: {
      user_id: number;
      share_cents: number;
      input_value: number | null;
    }[];
  };
  can_edit: boolean;
  can_claim: boolean;
  can_release: boolean;
  [key: string]: JsonBodyType;
}

/**
 * One transaction row as the API returns it. The id derives from the description so rows of one test never
 * share a key. `created_by` is the payer. Spread it to change a field, e.g. `{ ...tx(...), can_edit: true }`.
 */
export function tx(
  description: string | null,
  paidBy: number,
  shares: readonly [number, number][],
): TxFixture {
  return {
    id: description?.length ?? 0,
    shared_account_id: 10,
    type: "expense",
    amount_cents: shares.reduce((sum, [, cents]) => sum + cents, 0),
    booked_on: "2026-10-12",
    description,
    category: { id: 7, name: "Lebensmittel" },
    paid_by: paidBy,
    payment_method: "cash",
    card_digits: null,
    card_holder: null,
    card_group: null,
    claimed: false,
    created_by: paidBy,
    split: {
      mode: "equal",
      shares: shares.map(([user_id, share_cents]) => ({
        user_id,
        share_cents,
        input_value: null,
      })),
    },
    can_edit: false,
    can_claim: false,
    can_release: false,
  };
}

export interface PaymentFixture {
  id: number;
  from_user_id: number;
  to_user_id: number;
  amount_cents: number;
  paid_at: string | null;
  confirmed_at: string | null;
  paypal_me_url: string | null;
  [key: string]: JsonBodyType;
}

/** One settlement payment `[from, to]` as the API returns it (open: not paid, not confirmed). */
export function settlementPayment(
  route: readonly [number, number],
  cents: number,
  overrides: Partial<
    Pick<PaymentFixture, "paid_at" | "confirmed_at" | "paypal_me_url">
  > = {},
): PaymentFixture {
  const [fromUserId, toUserId] = route;

  return {
    id: fromUserId * 10 + toUserId,
    from_user_id: fromUserId,
    to_user_id: toUserId,
    amount_cents: cents,
    paid_at: null,
    confirmed_at: null,
    paypal_me_url: null,
    ...overrides,
  };
}
