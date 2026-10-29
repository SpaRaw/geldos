import { screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { http, HttpResponse } from "msw";
import { z } from "zod";

import { todayIso } from "@/features/savings/schemas";
import { cash, main, mockList } from "@/test/accounts";
import { server } from "@/test/msw-server";
import { renderRoute } from "@/test/render";
import { csrfOk } from "@/test/session";

const food = { id: 7, name: "Lebensmittel" };

interface Captured {
  accountId: string;
  body: Record<string, unknown>;
}

const bodySchema = z.record(z.string(), z.unknown());

function mockCategories(): void {
  server.use(
    http.get("/api/v1/categories", () => HttpResponse.json({ data: [food] })),
  );
}

function mockCreate(captured: Captured[], status = 201): void {
  server.use(
    http.post(
      "/api/v1/accounts/:account/transactions",
      async ({ request, params }) => {
        captured.push({
          accountId: String(params["account"]),
          body: bodySchema.parse(await request.json()),
        });

        return status === 201
          ? HttpResponse.json({ data: { id: 1 } }, { status })
          : HttpResponse.json(
              {
                message: "x",
                errors: {
                  amount_cents: ["Betrag zu hoch."],
                  category_id: ["Kategorie existiert nicht."],
                },
              },
              { status },
            );
      },
    ),
  );
}

async function openSheet(): Promise<HTMLElement> {
  await userEvent.click(
    await screen.findByRole("button", { name: "Transaktion hinzufügen" }),
  );

  return screen.findByRole("dialog", { name: "Neue Transaktion" });
}

async function accountLoaded(sheet: HTMLElement): Promise<void> {
  await waitFor(() => {
    expect(within(sheet).getByLabelText("Konto")).toHaveValue("1");
  });
}

async function pickCategory(sheet: HTMLElement): Promise<void> {
  await userEvent.click(
    within(sheet).getByRole("combobox", { name: /^Kategorie/u }),
  );
  await userEvent.click(
    await screen.findByRole("option", { name: "Lebensmittel" }),
  );
}

async function save(sheet: HTMLElement): Promise<void> {
  await userEvent.click(
    within(sheet).getByRole("button", { name: "Speichern" }),
  );
}

describe("quick-add transaction", () => {
  beforeEach(() => {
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
    mockCategories();
  });

  it("opens with defaults: expense, focused decimal amount, today, main account", async () => {
    mockList([cash, main]);
    renderRoute("/");

    const sheet = await openSheet();
    const amount = within(sheet).getByLabelText("Betrag");

    expect(amount).toHaveAttribute("inputmode", "decimal");
    expect(amount).toHaveFocus();
    expect(within(sheet).getByRole("radio", { name: "Ausgabe" })).toBeChecked();
    expect(within(sheet).getByLabelText("Datum")).toHaveValue(todayIso());

    await accountLoaded(sheet);
  });

  it("saves in three steps, toasts, closes and refreshes accounts", async () => {
    const queries = mockList([main]);
    const captured: Captured[] = [];
    mockCreate(captured);
    renderRoute("/");

    const sheet = await openSheet();
    await accountLoaded(sheet);
    await userEvent.type(within(sheet).getByLabelText("Betrag"), "12,5");
    await pickCategory(sheet);
    await userEvent.type(
      within(sheet).getByLabelText("Beschreibung"),
      "Wocheneinkauf",
    );
    const loads = queries.length;
    await save(sheet);

    expect(await screen.findByText("Transaktion gespeichert.")).toBeVisible();

    await waitFor(() => {
      expect(screen.queryByRole("dialog")).toBeNull();
    });

    expect(captured).toStrictEqual([
      {
        accountId: "1",
        body: {
          type: "expense",
          amount_cents: 1250,
          booked_on: todayIso(),
          description: "Wocheneinkauf",
          category_id: 7,
        },
      },
    ]);

    await waitFor(() => {
      expect(queries.length).toBeGreaterThan(loads);
    });
  });

  it("sends income and omits an empty description", async () => {
    mockList([main]);
    const captured: Captured[] = [];
    mockCreate(captured);
    renderRoute("/");

    const sheet = await openSheet();
    await accountLoaded(sheet);
    await userEvent.click(
      within(sheet).getByRole("radio", { name: "Einnahme" }),
    );
    await userEvent.type(within(sheet).getByLabelText("Betrag"), "100");
    await pickCategory(sheet);
    await save(sheet);

    await waitFor(() => {
      expect(captured).toHaveLength(1);
    });

    expect(captured[0]?.body).toMatchObject({
      type: "income",
      amount_cents: 10000,
    });
    expect(captured[0]?.body).not.toHaveProperty("description");
  });

  it("shows client errors and sends nothing", async () => {
    mockList([main]);
    const captured: Captured[] = [];
    mockCreate(captured);
    renderRoute("/");

    const sheet = await openSheet();
    await accountLoaded(sheet);
    await userEvent.type(within(sheet).getByLabelText("Betrag"), "0");
    await save(sheet);

    expect(
      await within(sheet).findByText("Der Betrag muss größer als 0 sein."),
    ).toBeVisible();
    expect(
      within(sheet).getByText("Bitte eine Kategorie wählen."),
    ).toBeVisible();
    expect(captured).toHaveLength(0);
  });

  it("puts 422 messages on the fields and keeps the input", async () => {
    mockList([main]);
    mockCreate([], 422);
    renderRoute("/");

    const sheet = await openSheet();
    await accountLoaded(sheet);
    await userEvent.type(within(sheet).getByLabelText("Betrag"), "99999999");
    await pickCategory(sheet);
    await save(sheet);

    expect(await within(sheet).findByText("Betrag zu hoch.")).toBeVisible();
    expect(within(sheet).getByText("Kategorie existiert nicht.")).toBeVisible();
    expect(within(sheet).getByLabelText("Betrag")).toHaveValue("99999999");
    expect(screen.getByRole("dialog")).toBeVisible();
  });
});
