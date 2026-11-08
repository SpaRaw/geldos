import { http, HttpResponse } from "msw";

import type { Account } from "@/features/accounts/api";
import { server } from "@/test/msw-server";

export function account(overrides: Partial<Account> = {}): Account {
  return {
    id: 1,
    name: "Girokonto",
    type: "private",
    is_main: true,
    opening_balance_cents: 0,
    balance_cents: 123456,
    archived_at: null,
    card_digits: [],
    ...overrides,
  };
}

export const main = account();
export const cash = account({
  id: 2,
  name: "Bargeld",
  is_main: false,
  balance_cents: -5000,
});
export const old = account({
  id: 3,
  name: "Altes Konto",
  is_main: false,
  balance_cents: 1000,
  archived_at: "2026-01-01T00:00:00Z",
});

/** Serves the list; `archived=1` adds archived accounts like the API does. */
export function mockList(
  active: Account[],
  archived: Account[] = [],
): string[] {
  const queries: string[] = [];
  server.use(
    http.get("/api/v1/accounts", ({ request }) => {
      const url = new URL(request.url);
      queries.push(url.search);
      const withArchived = url.searchParams.get("archived") === "1";

      return HttpResponse.json({
        data: withArchived ? [...active, ...archived] : active,
      });
    }),
  );

  return queries;
}
