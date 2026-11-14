import { screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { http, HttpResponse } from "msw";
import { z } from "zod";

import { cash, main } from "@/test/accounts";
import { server } from "@/test/msw-server";
import { csrfOk } from "@/test/session";

export interface TxRow {
  id: number;
  account_id: number;
  counter_account_id: number | null;
  shared_account_id: number | null;
  type: "income" | "expense" | "transfer";
  amount_cents: number;
  booked_on: string;
  description: string | null;
  category: { id: number; name: string } | null;
  shared_pot_movement_id: number | null;
  is_refund: boolean;
  can_edit: boolean;
  created_at: string;
  direction: "in" | "out";
  payment_method: "cash" | "transfer" | "card" | null;
  card_digits: string | null;
}

export const food = { id: 7, name: "Lebensmittel" };
export const salary = { id: 9, name: "Gehalt" };

/** An own expense on the main account; spread-override what a test needs. */
export function txRow(overrides: Partial<TxRow> & { id: number }): TxRow {
  return {
    account_id: 1,
    counter_account_id: null,
    shared_account_id: null,
    type: "expense",
    amount_cents: 2500,
    booked_on: "2026-05-15",
    description: null,
    category: null,
    shared_pot_movement_id: null,
    is_refund: false,
    can_edit: true,
    created_at: "2026-05-15T08:00:00Z",
    direction: "out",
    payment_method: null,
    card_digits: null,
    ...overrides,
  };
}

const patchSchema = z.object({
  type: z.enum(["income", "expense"]).optional(),
  amount_cents: z.number().optional(),
  booked_on: z.string().optional(),
  description: z.string().nullable().optional(),
  category_id: z.number().optional(),
});

/** The main account starts with this balance before any of the rows counts. */
const OPENING_CENTS = 500_000;

function signed(row: TxRow): number {
  const incoming =
    row.type === "income" ||
    (row.type === "transfer" && row.direction === "in");

  return incoming ? row.amount_cents : -row.amount_cents;
}

export interface LedgerCalls {
  /** Requests the stand-in API received, in order. */
  patches: { id: string; body: Record<string, unknown> }[];
  deletes: string[];
}

interface LedgerOptions {
  /** Answer `PATCH` with this status instead of applying it (422 carries an amount error). */
  readonly patchStatus?: 422 | 500;
  readonly deleteStatus?: 500;
}

/**
 * Stateful stand-in for the API behind the account detail page: lists, categories, the main account
 * whose balance follows the rows, and `PATCH`/`DELETE /transactions/:id` that change those rows.
 */
export function mockLedger(
  initial: TxRow[],
  options: LedgerOptions = {},
): LedgerCalls {
  let rows = initial;
  const calls: LedgerCalls = { patches: [], deletes: [] };
  const balance = (): number =>
    OPENING_CENTS + rows.reduce((sum, row) => sum + signed(row), 0);

  server.use(
    http.get("/api/v1/accounts", () =>
      HttpResponse.json({
        data: [{ ...main, balance_cents: balance() }, cash],
      }),
    ),
    http.get("/api/v1/accounts/:id/transactions", () =>
      HttpResponse.json({ data: rows, meta: { next_cursor: null } }),
    ),
    http.get("/api/v1/categories", () =>
      HttpResponse.json({ data: [food, salary] }),
    ),
    http.patch("/api/v1/transactions/:id", async ({ request, params }) => {
      const id = String(params["id"]);
      const raw: unknown = await request.json();
      calls.patches.push({
        id,
        body: z.record(z.string(), z.unknown()).parse(raw),
      });

      if (options.patchStatus === 422) {
        return HttpResponse.json(
          { message: "x", errors: { amount_cents: ["Betrag zu hoch."] } },
          { status: 422 },
        );
      }
      if (options.patchStatus === 500) {
        return HttpResponse.json({ message: "boom" }, { status: 500 });
      }

      const body = patchSchema.parse(raw);
      rows = rows.map((row) =>
        String(row.id) === id
          ? {
              ...row,
              type: body.type ?? row.type,
              amount_cents: body.amount_cents ?? row.amount_cents,
              booked_on: body.booked_on ?? row.booked_on,
              description:
                body.description === undefined
                  ? row.description
                  : body.description,
              category:
                [food, salary].find((c) => c.id === body.category_id) ??
                row.category,
            }
          : row,
      );

      return HttpResponse.json({ data: { id: Number(id) } });
    }),
    http.delete("/api/v1/transactions/:id", ({ params }) => {
      const id = String(params["id"]);
      calls.deletes.push(id);

      if (options.deleteStatus === 500) {
        return HttpResponse.json({ message: "boom" }, { status: 500 });
      }
      rows = rows.filter((row) => String(row.id) !== id);

      return new HttpResponse(null, { status: 204 });
    }),
  );

  return calls;
}

/** An own expense at "Rewe" (25,00) and an own income "Lohn" (1.000,00). */
export const rewe = txRow({ id: 11, description: "Rewe", category: food });
export const lohn = txRow({
  id: 12,
  type: "income",
  direction: "in",
  amount_cents: 100000,
  description: "Lohn",
  category: salary,
});

/** Call from `beforeEach`: today is 2026-05-20 (the page shows May), cmdk gets its browser APIs, CSRF answers. */
export function prepareLedgerTest(): void {
  vi.useFakeTimers({
    toFake: ["Date"],
    now: new Date("2026-05-20T10:00:00"),
  });
  vi.stubGlobal(
    "ResizeObserver",
    class {
      observe = vi.fn();
      unobserve = vi.fn();
      disconnect = vi.fn();
    },
  );
  Object.defineProperty(Element.prototype, "scrollIntoView", {
    configurable: true,
    value: vi.fn(),
  });
  csrfOk();
}

/** Taps the row whose text matches `name`; resolves with the sheet that opens. */
export async function openRow(
  name: RegExp,
  sheetName = "Transaktion bearbeiten",
): Promise<HTMLElement> {
  await userEvent.click(await screen.findByRole("button", { name }));

  return screen.findByRole("dialog", { name: sheetName });
}

export async function saveSheet(sheet: HTMLElement): Promise<void> {
  await userEvent.click(
    within(sheet).getByRole("button", { name: "Speichern" }),
  );
}

export async function retype(field: HTMLElement, text: string): Promise<void> {
  await userEvent.clear(field);
  await userEvent.type(field, text);
}

/** Waits until no sheet is open. */
export async function sheetClosed(): Promise<void> {
  await waitFor(() => {
    expect(screen.queryByRole("dialog")).not.toBeInTheDocument();
  });
}

/** Waits until the page header shows `balance` (e.g. `5.970,00`): accounts were fetched again. */
export async function balanceShows(balance: string): Promise<void> {
  await waitFor(() => {
    expect(screen.getByTestId("account-balance")).toHaveTextContent(balance);
  });
}
