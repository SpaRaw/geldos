import { screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { http, HttpResponse } from "msw";
import { z } from "zod";

import type { Recurring } from "@/features/accounts/recurringApi";
import { server } from "@/test/msw-server";

export const food = { id: 7, name: "Lebensmittel" };

/** The rule the API answers with. */
export const created: Recurring = {
  id: 9,
  account_id: 1,
  type: "expense",
  amount_cents: 1250,
  description: "Netflix",
  category: food,
  interval: "monthly",
  start_on: "2026-11-05",
  end_on: null,
  pot_movement_kind: null,
  next_on: "2026-11-05",
  created_at: "2026-10-31T00:00:00Z",
};

export interface Calls {
  rules: Record<string, unknown>[];
  transactions: number;
}

const bodySchema = z.record(z.string(), z.unknown());

/** The sheet needs `ResizeObserver` (category popover) and `scrollIntoView` (command list), which jsdom lacks. */
export function stubBrowser(): void {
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
}

/** Serves category search, the single booking and the recurring endpoint. Status 422 answers field errors. */
export function mockApi(status = 201): Calls {
  const calls: Calls = { rules: [], transactions: 0 };
  server.use(
    http.get("/api/v1/categories", () => HttpResponse.json({ data: [food] })),
    http.post("/api/v1/accounts/:account/transactions", () => {
      calls.transactions += 1;

      return HttpResponse.json({ data: { id: 1 } }, { status: 201 });
    }),
    http.post("/api/v1/recurring-transactions", async ({ request }) => {
      calls.rules.push(bodySchema.parse(await request.json()));

      return status === 201
        ? HttpResponse.json({ data: created }, { status })
        : HttpResponse.json(
            {
              message: "x",
              errors: {
                amount_cents: ["Betrag zu hoch."],
                start_on: ["Bitte ein Startdatum wählen."],
                end_on: ["Das Ende darf nicht vor dem Start liegen."],
                category_id: ["Kategorie existiert nicht."],
              },
            },
            { status },
          );
    }),
  );

  return calls;
}

/** Opens the quick-add sheet from the shell and waits until the main account is chosen. */
export async function openSheet(): Promise<HTMLElement> {
  // The shell renders the mobile `+` and the desktop button; CSS hides one of them.
  const [add] = await screen.findAllByRole("button", {
    name: "Buchung erfassen",
  });
  if (add === undefined) {
    throw new Error("No add button");
  }
  await userEvent.click(add);
  const sheet = await screen.findByRole("dialog", { name: "Neue Transaktion" });
  await waitFor(() => {
    expect(
      within(sheet).getByRole("radio", { name: "Girokonto" }),
    ).toBeChecked();
  });

  return sheet;
}

/** Amount 12,50 and the category "Lebensmittel". */
export async function fill(sheet: HTMLElement): Promise<void> {
  await userEvent.type(within(sheet).getByLabelText("Betrag"), "12,5");
  await userEvent.click(
    within(sheet).getByRole("combobox", { name: /^Kategorie/u }),
  );
  await userEvent.click(
    await screen.findByRole("option", { name: "Lebensmittel" }),
  );
}

export async function turnOn(sheet: HTMLElement): Promise<void> {
  await userEvent.click(
    within(sheet).getByRole("switch", { name: "Automatisch wiederholen" }),
  );
}

/** Replaces the start date; the toggle must be on. */
export async function setStart(sheet: HTMLElement, iso: string): Promise<void> {
  const start = within(sheet).getByLabelText("Start");
  await userEvent.clear(start);
  await userEvent.type(start, iso);
}

export async function save(sheet: HTMLElement): Promise<void> {
  await userEvent.click(
    within(sheet).getByRole("button", { name: "Speichern" }),
  );
}
