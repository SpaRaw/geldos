import { screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { delay, http, HttpResponse } from "msw";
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
  // The shell renders the mobile `+` and the desktop button; CSS hides one of them.
  const [add] = await screen.findAllByRole("button", {
    name: "Buchung erfassen",
  });
  if (add === undefined) {
    throw new Error("No add button");
  }
  await userEvent.click(add);

  return screen.findByRole("dialog", { name: "Neue Transaktion" });
}

async function accountLoaded(sheet: HTMLElement): Promise<void> {
  await waitFor(() => {
    expect(
      within(sheet).getByRole("radio", { name: "Girokonto" }),
    ).toBeChecked();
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
          payment_method: "cash",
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

    await userEvent.clear(within(sheet).getByLabelText("Betrag"));
    await userEvent.type(within(sheet).getByLabelText("Betrag"), "5");
    await save(sheet);

    expect(
      await within(sheet).findByText("Bitte eine Kategorie wählen."),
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

  it("books a transfer between two accounts without a category", async () => {
    mockList([main, cash]);
    const bodies: unknown[] = [];
    server.use(
      http.post("/api/v1/transfers", async ({ request }) => {
        bodies.push(await request.json());

        return HttpResponse.json({ data: { id: 5 } }, { status: 201 });
      }),
    );
    renderRoute("/");

    const sheet = await openSheet();
    await accountLoaded(sheet);
    await userEvent.click(
      within(sheet).getByRole("radio", { name: "Umbuchung" }),
    );

    expect(within(sheet).queryByRole("combobox")).toBeNull();

    await userEvent.type(within(sheet).getByLabelText("Betrag"), "20");
    await save(sheet);

    expect(
      await within(sheet).findByText("Bitte ein anderes Zielkonto wählen."),
    ).toBeVisible();

    const target = within(
      within(sheet).getByRole("radiogroup", { name: "Nach" }),
    );

    expect(target.queryByRole("radio", { name: "Girokonto" })).toBeNull();

    await userEvent.click(target.getByRole("radio", { name: "Bargeld" }));
    await save(sheet);

    await waitFor(() => {
      expect(bodies).toStrictEqual([
        {
          from_account_id: 1,
          to_account_id: 2,
          amount_cents: 2000,
          booked_on: todayIso(),
        },
      ]);
    });
    await waitFor(() => {
      expect(screen.queryByRole("dialog")).toBeNull();
    });
  });

  it("moves between the types with the arrow keys", async () => {
    mockList([main]);
    renderRoute("/");

    const sheet = await openSheet();
    within(sheet).getByRole("radio", { name: "Ausgabe" }).focus();
    await userEvent.keyboard("{ArrowRight}");

    expect(
      within(sheet).getByRole("radio", { name: "Einnahme" }),
    ).toBeChecked();
    expect(
      within(sheet).getByRole("radio", { name: "Einnahme" }),
    ).toHaveFocus();
  });

  it("shows a skeleton while the accounts load", async () => {
    server.use(
      http.get("/api/v1/accounts", async () => {
        await delay("infinite");

        return HttpResponse.json({ data: [] });
      }),
    );
    renderRoute("/");

    const sheet = await openSheet();

    expect(
      within(sheet).getByRole("status", { name: "Konten werden geladen" }),
    ).toBeInTheDocument();
  });

  it("shows an alert when the accounts fail to load", async () => {
    server.use(
      http.get(
        "/api/v1/accounts",
        () => new HttpResponse(null, { status: 500 }),
      ),
    );
    renderRoute("/");

    const sheet = await openSheet();

    expect(
      await within(sheet).findByText("Konten konnten nicht geladen werden."),
    ).toBeVisible();
  });

  it("tells the user when a transfer has no other account to go to", async () => {
    mockList([main]);
    renderRoute("/");

    const sheet = await openSheet();
    await accountLoaded(sheet);
    await userEvent.click(
      within(sheet).getByRole("radio", { name: "Umbuchung" }),
    );

    expect(
      await within(sheet).findByText("Kein weiteres aktives Konto vorhanden."),
    ).toBeVisible();
  });

  it("tells the user when there is no active account", async () => {
    mockList([]);
    renderRoute("/");

    const sheet = await openSheet();

    expect(
      await within(sheet).findByText("Kein aktives Konto vorhanden."),
    ).toBeVisible();
  });
});
