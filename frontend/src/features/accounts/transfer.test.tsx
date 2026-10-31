import { fireEvent, screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { http, HttpResponse } from "msw";
import { z } from "zod";

import { todayIso } from "@/features/savings/schemas";
import { i18n } from "@/i18n";
import { account, cash, main, mockList, old } from "@/test/accounts";
import { server } from "@/test/msw-server";
import { renderRoute } from "@/test/render";
import { csrfOk, mockSettings } from "@/test/session";

const bodySchema = z.record(z.string(), z.unknown());

const savings = account({
  id: 4,
  name: "Urlaub",
  is_main: false,
  balance_cents: 0,
});

function mockTransfer(bodies: unknown[], status = 201): void {
  server.use(
    http.post("/api/v1/transfers", async ({ request }) => {
      bodies.push(bodySchema.parse(await request.json()));

      if (status === 201) {
        return HttpResponse.json({ data: { id: 9 } }, { status });
      }
      if (status === 422) {
        return HttpResponse.json(
          {
            message: "x",
            errors: {
              amount_cents: ["Betrag zu hoch."],
              to_account_id: ["Zielkonto ungültig."],
            },
          },
          { status },
        );
      }

      return HttpResponse.json({ message: "boom" }, { status });
    }),
  );
}

async function openSheet(): Promise<HTMLElement> {
  await userEvent.click(
    await screen.findByRole("button", { name: "Umbuchen" }),
  );
  const sheet = await screen.findByRole("dialog", { name: "Umbuchen" });
  await waitFor(() => {
    expect(
      within(sheet).getByRole("radio", { name: "Girokonto" }),
    ).toBeChecked();
  });

  return sheet;
}

/** The chip of the account called `accountName` inside the chip group labelled `group` (Von / Nach). */
function chip(
  sheet: HTMLElement,
  accountName: string,
  group: string,
): HTMLElement {
  return within(
    within(sheet).getByRole("radiogroup", { name: group }),
  ).getByRole("radio", { name: accountName });
}

async function save(sheet: HTMLElement): Promise<void> {
  await userEvent.click(
    within(sheet).getByRole("button", { name: "Speichern" }),
  );
}

describe("transfer between accounts", () => {
  beforeEach(() => {
    csrfOk();
  });

  it("opens from the accounts page with the main account as source and today's date", async () => {
    mockList([cash, main]);
    renderRoute("/accounts");

    const sheet = await openSheet();

    expect(
      within(sheet).getByRole("radiogroup", { name: "Von" }),
    ).toBeVisible();
    expect(chip(sheet, "Bargeld", "Nach")).not.toBeChecked();
    expect(
      within(
        within(sheet).getByRole("radiogroup", { name: "Nach" }),
      ).queryByRole("radio", { name: "Girokonto" }),
    ).toBeNull();
    expect(within(sheet).getByLabelText("Betrag")).toHaveAttribute(
      "inputmode",
      "decimal",
    );
    expect(within(sheet).getByLabelText("Datum")).toHaveValue(todayIso());
  });

  it("books the transfer, refreshes both balances and closes", async () => {
    let booked = false;
    const bodies: unknown[] = [];
    server.use(
      http.get("/api/v1/accounts", () =>
        HttpResponse.json({
          data: booked
            ? [
                { ...main, balance_cents: 103456 },
                { ...cash, balance_cents: 15000 },
              ]
            : [main, cash],
        }),
      ),
      http.post("/api/v1/transfers", async ({ request }) => {
        bodies.push(bodySchema.parse(await request.json()));
        booked = true;

        return HttpResponse.json({ data: { id: 9 } }, { status: 201 });
      }),
    );
    renderRoute("/accounts");

    const list = await screen.findByRole("list", { name: "Konten" });

    expect(await within(list).findByText("1.234,56 €")).toBeVisible();

    const sheet = await openSheet();
    await userEvent.type(within(sheet).getByLabelText("Betrag"), "200");
    await userEvent.type(
      within(sheet).getByLabelText("Beschreibung"),
      "Taschengeld",
    );
    fireEvent.change(within(sheet).getByLabelText("Datum"), {
      target: { value: "2026-10-01" },
    });
    await userEvent.click(chip(sheet, "Bargeld", "Nach"));
    await save(sheet);

    await waitFor(() => {
      expect(bodies).toStrictEqual([
        {
          from_account_id: 1,
          to_account_id: 2,
          amount_cents: 20000,
          booked_on: "2026-10-01",
          description: "Taschengeld",
        },
      ]);
    });

    expect(await screen.findByText("Umbuchung gespeichert.")).toBeVisible();

    await waitFor(() => {
      expect(screen.queryByRole("dialog")).toBeNull();
    });

    await waitFor(() => {
      expect(list).toHaveTextContent(/Girokonto.*1\.034,56.*Bargeld.*150,00/u);
    });
  });

  it("leaves out an empty description", async () => {
    mockList([main, cash]);
    const bodies: unknown[] = [];
    mockTransfer(bodies);
    renderRoute("/accounts");

    const sheet = await openSheet();
    await userEvent.type(within(sheet).getByLabelText("Betrag"), "5,50");
    await userEvent.click(chip(sheet, "Bargeld", "Nach"));
    await save(sheet);

    await waitFor(() => {
      expect(bodies).toStrictEqual([
        {
          from_account_id: 1,
          to_account_id: 2,
          amount_cents: 550,
          booked_on: todayIso(),
        },
      ]);
    });
  });

  it("reads the amount in English format when the language is English", async () => {
    mockSettings({ locale: "en", paypal_me_name: null });
    await i18n.changeLanguage("en");
    mockList([main, cash]);
    const bodies: unknown[] = [];
    mockTransfer(bodies);
    renderRoute("/accounts");

    await userEvent.click(
      await screen.findByRole("button", { name: "Transfer" }),
    );
    const sheet = await screen.findByRole("dialog", { name: "Transfer" });
    await waitFor(() => {
      expect(
        within(sheet).getByRole("radio", { name: "Girokonto" }),
      ).toBeChecked();
    });
    await userEvent.type(within(sheet).getByLabelText("Amount"), "1,234.50");
    await userEvent.click(chip(sheet, "Bargeld", "To"));
    await userEvent.click(within(sheet).getByRole("button", { name: "Save" }));

    await waitFor(() => {
      expect(bodies).toMatchObject([{ amount_cents: 123450 }]);
    });
  });

  it("offers active accounts only, savings accounts included", async () => {
    mockList([main, cash, savings], [old]);
    renderRoute("/accounts");

    const sheet = await openSheet();
    const from = within(within(sheet).getByRole("radiogroup", { name: "Von" }));

    expect(
      from.getAllByRole("radio").map((radio) => radio.textContent),
    ).toStrictEqual(["Girokonto", "Bargeld", "Urlaub"]);
    expect(
      within(sheet).queryByRole("radio", { name: "Altes Konto" }),
    ).toBeNull();
  });

  it("keeps source and target apart", async () => {
    mockList([main, cash]);
    const bodies: unknown[] = [];
    mockTransfer(bodies);
    renderRoute("/accounts");

    const sheet = await openSheet();
    await userEvent.type(within(sheet).getByLabelText("Betrag"), "5");
    await userEvent.click(chip(sheet, "Bargeld", "Nach"));
    await userEvent.click(chip(sheet, "Bargeld", "Von"));

    expect(
      within(
        within(sheet).getByRole("radiogroup", { name: "Nach" }),
      ).queryByRole("radio", { name: "Bargeld" }),
    ).toBeNull();

    await save(sheet);

    expect(
      await within(sheet).findByText("Bitte ein anderes Zielkonto wählen."),
    ).toBeVisible();
    expect(bodies).toHaveLength(0);
  });

  it("shows client errors and sends nothing", async () => {
    mockList([main, cash]);
    const bodies: unknown[] = [];
    mockTransfer(bodies);
    renderRoute("/accounts");

    const sheet = await openSheet();
    await userEvent.type(within(sheet).getByLabelText("Betrag"), "0");
    await save(sheet);

    expect(
      await within(sheet).findByText("Der Betrag muss größer als 0 sein."),
    ).toBeVisible();

    await userEvent.clear(within(sheet).getByLabelText("Betrag"));
    await userEvent.type(within(sheet).getByLabelText("Betrag"), "5");
    await save(sheet);

    expect(
      await within(sheet).findByText("Bitte ein anderes Zielkonto wählen."),
    ).toBeVisible();

    await userEvent.click(chip(sheet, "Bargeld", "Nach"));
    fireEvent.change(within(sheet).getByLabelText("Datum"), {
      target: { value: "" },
    });
    await save(sheet);

    expect(
      await within(sheet).findByText("Bitte ein Datum wählen."),
    ).toBeVisible();
    expect(bodies).toHaveLength(0);
  });

  it("puts 422 messages on the fields and keeps the input", async () => {
    mockList([main, cash]);
    mockTransfer([], 422);
    renderRoute("/accounts");

    const sheet = await openSheet();
    await userEvent.type(within(sheet).getByLabelText("Betrag"), "99999999");
    await userEvent.click(chip(sheet, "Bargeld", "Nach"));
    await save(sheet);

    expect(await within(sheet).findByText("Betrag zu hoch.")).toBeVisible();
    expect(within(sheet).getByText("Zielkonto ungültig.")).toBeVisible();
    expect(within(sheet).getByLabelText("Betrag")).toHaveValue("99999999");
    expect(chip(sheet, "Bargeld", "Nach")).toBeChecked();
    expect(screen.getByRole("dialog", { name: "Umbuchen" })).toBeVisible();
  });

  it("toasts a server failure and keeps the sheet open with its input", async () => {
    mockList([main, cash]);
    mockTransfer([], 500);
    renderRoute("/accounts");

    const sheet = await openSheet();
    await userEvent.type(within(sheet).getByLabelText("Betrag"), "20");
    await userEvent.click(chip(sheet, "Bargeld", "Nach"));
    await save(sheet);

    expect(
      await screen.findByText(
        "Etwas ist schiefgelaufen. Bitte später erneut versuchen.",
      ),
    ).toBeVisible();
    expect(within(sheet).getByLabelText("Betrag")).toHaveValue("20");
    expect(screen.getByRole("dialog", { name: "Umbuchen" })).toBeVisible();
  });

  it("tells the user when there is no other account to move money to", async () => {
    mockList([main]);
    renderRoute("/accounts");

    const sheet = await openSheet();

    expect(
      within(sheet).getByText("Kein weiteres aktives Konto vorhanden."),
    ).toBeVisible();
  });

  it("refreshes cached account transactions after a transfer", async () => {
    mockList([main, cash]);
    mockTransfer([]);
    const { queryClient } = renderRoute("/accounts");
    const invalidate = vi.spyOn(queryClient, "invalidateQueries");

    const sheet = await openSheet();
    await userEvent.type(within(sheet).getByLabelText("Betrag"), "1");
    await userEvent.click(chip(sheet, "Bargeld", "Nach"));
    await save(sheet);

    await waitFor(() => {
      expect(invalidate).toHaveBeenCalledWith({
        queryKey: ["account-transactions"],
      });
    });
  });
});
