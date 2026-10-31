import { screen, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { http, HttpResponse } from "msw";

import { tx } from "@/features/shared-accounts/groupFixtures";
import { server } from "@/test/msw-server";
import { csrfOk } from "@/test/session";

/** Test support for the shared expense sheet: category, create/update/delete endpoints and sheet helpers. */

export const food = { id: 7, name: "Lebensmittel" };

/** Browser APIs the category popover needs and jsdom lacks, plus the CSRF cookie and the category list. */
export function prepareSheet(): void {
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
  server.use(
    http.get("/api/v1/categories", () => HttpResponse.json({ data: [food] })),
  );
}

export interface Recorded {
  readonly method: string;
  readonly url: string;
  readonly body: unknown;
}

/** What a 422 carries unless a test names its own field errors. */
const fieldErrors = {
  amount_cents: ["Betrag zu hoch."],
  "split.participants": ["Die Aufteilung ist ungültig."],
};

/**
 * Answers POST/PATCH/DELETE of a group transaction and records them. `failWith` answers every write with that
 * status; a 422 carries `errors`.
 */
export function mockWrites(
  requests: Recorded[],
  failWith: 422 | 500 | null = null,
  errors: Record<string, string[]> = fieldErrors,
): void {
  const record = async (request: Request): Promise<void> => {
    const text = await request.text();
    const body: unknown = text === "" ? null : JSON.parse(text);
    requests.push({
      method: request.method,
      url: new URL(request.url).pathname,
      body,
    });
  };
  const respond = (ok: Response): Response => {
    if (failWith === 422) {
      return HttpResponse.json({ message: "x", errors }, { status: 422 });
    }

    return failWith === 500 ? new HttpResponse(null, { status: 500 }) : ok;
  };
  server.use(
    http.post(
      "/api/v1/shared-accounts/10/transactions",
      async ({ request }) => {
        await record(request);

        return respond(
          HttpResponse.json(
            { data: tx("Neu", 1, [[1, 100]]) },
            { status: 201 },
          ),
        );
      },
    ),
    http.patch(
      "/api/v1/shared-accounts/10/transactions/:id",
      async ({ request }) => {
        await record(request);

        return respond(HttpResponse.json({ data: tx("Neu", 1, [[1, 100]]) }));
      },
    ),
    http.delete(
      "/api/v1/shared-accounts/10/transactions/:id",
      async ({ request }) => {
        await record(request);

        return respond(new HttpResponse(null, { status: 204 }));
      },
    ),
  );
}

/**
 * Taps the `+` of the group screen (the shell renders a mobile and a desktop button) and returns the
 * new-expense sheet. The names default to German.
 */
export async function openNewExpense(
  button = "Buchung erfassen",
  title = "Neue Gruppenbuchung",
  amountLabel = "Betrag",
): Promise<HTMLElement> {
  const [add] = await screen.findAllByRole("button", { name: button });
  if (add === undefined) {
    throw new Error("No add button");
  }
  await userEvent.click(add);

  const sheet = await screen.findByRole("dialog", { name: title });
  await within(sheet).findByLabelText(amountLabel);

  return sheet;
}

/** Opens the sheet, types the amount, picks the category and the split mode (as in the radio label). */
export async function startSplit(
  mode: "Beträge" | "Prozent",
  amount: string,
): Promise<HTMLElement> {
  const sheet = await openNewExpense();
  await typeAmount(sheet, amount);
  await pickCategory(sheet);
  await userEvent.click(within(sheet).getByRole("radio", { name: mode }));

  return sheet;
}

/** Clicks save and waits for the toast, which comes after the request finished. */
export async function saveAndWait(
  sheet: HTMLElement,
  toast = "Buchung gespeichert.",
): Promise<void> {
  await save(sheet);
  await screen.findByText(toast);
}

export async function pickCategory(
  sheet: HTMLElement,
  label = /^Kategorie/u,
): Promise<void> {
  await userEvent.click(within(sheet).getByRole("combobox", { name: label }));
  await userEvent.click(
    await screen.findByRole("option", { name: "Lebensmittel" }),
  );
}

export async function save(sheet: HTMLElement): Promise<void> {
  await userEvent.click(
    within(sheet).getByRole("button", { name: "Speichern" }),
  );
}

/** Types into the amount, replacing what is there. */
export async function typeAmount(
  sheet: HTMLElement,
  text: string,
): Promise<void> {
  const field = within(sheet).getByLabelText("Betrag");
  await userEvent.clear(field);
  await userEvent.type(field, text);
}

/** The amount or percent input of one member in the absolute and percent modes. */
export function memberInput(sheet: HTMLElement, name: string): HTMLElement {
  return within(sheet).getByRole("textbox", { name });
}
