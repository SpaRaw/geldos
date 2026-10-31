import { http, HttpResponse, type JsonBodyType } from "msw";

import { server } from "@/test/msw-server";

const anna = { id: 1, username: "anna" };
const ben = { id: 2, username: "ben" };
const cleo = { id: 3, username: "cleo" };

/** Balances where anna (the signed-in user) owes ben 15 and cleo 5. */
export const owing: JsonBodyType = {
  members: [
    { user_id: 1, net_cents: -2000 },
    { user_id: 2, net_cents: 1500 },
    { user_id: 3, net_cents: 500 },
  ],
  debts: [
    { from_user_id: 1, to_user_id: 2, cents: 1500 },
    { from_user_id: 1, to_user_id: 3, cents: 500 },
  ],
};

export interface GroupMock {
  readonly mode?: string;
  readonly balances?: JsonBodyType;
  readonly pages?: Record<number, JsonBodyType>;
  /** Unconfirmed settlement payments; none by default. */
  readonly openPayments?: readonly JsonBodyType[];
}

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
          members: [anna, ben, cleo],
        },
      }),
    ),
    http.get("/api/v1/shared-accounts/10/balances", () =>
      HttpResponse.json(options.balances ?? owing),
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

/** One transaction row. The id derives from the description so rows of one test never share a key. */
export function tx(
  description: string | null,
  paidBy: number,
  shares: readonly [number, number][],
): JsonBodyType {
  return {
    id: description?.length ?? 0,
    amount_cents: shares.reduce((sum, [, cents]) => sum + cents, 0),
    booked_on: "2026-10-12",
    description,
    paid_by: paidBy,
    split: {
      shares: shares.map(([user_id, share_cents]) => ({
        user_id,
        share_cents,
      })),
    },
  };
}
