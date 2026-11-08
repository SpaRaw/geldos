import { screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { http, HttpResponse } from "msw";

import type { Recurring } from "@/features/accounts/recurringApi";
import { server } from "@/test/msw-server";

export const rent: Recurring = {
  id: 5,
  account_id: 1,
  type: "expense",
  amount_cents: 80000,
  description: "Miete",
  category: { id: 3, name: "Wohnen" },
  pot_movement_kind: null,
  interval: "monthly",
  start_on: "2026-01-01",
  end_on: null,
  next_on: "2026-11-01",
  created_at: "2026-01-01T00:00:00Z",
};

export const salary: Recurring = {
  ...rent,
  id: 6,
  account_id: 2,
  type: "income",
  amount_cents: 250000,
  description: null,
  category: { id: 4, name: "Gehalt" },
  interval: "yearly",
  next_on: null,
};

/** Serves the list from `rules` and counts the fetches. */
export function mockRules(rules: Recurring[]): { fetches: () => number } {
  let fetches = 0;
  server.use(
    http.get("/api/v1/recurring-transactions", () => {
      fetches += 1;

      return HttpResponse.json({ data: rules });
    }),
  );

  return { fetches: () => fetches };
}

/** Clicks the pencil of the "Miete" row and returns the edit sheet. */
export async function openEditSheet(): Promise<HTMLElement> {
  await userEvent.click(
    await screen.findByRole("button", { name: "Miete bearbeiten" }),
  );

  return screen.findByRole("dialog", { name: "Wiederkehrend bearbeiten" });
}
