import { screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { http, HttpResponse } from "msw";
import { z } from "zod";

import { prepareSheet } from "@/features/shared-accounts/expenseFixtures";
import { scanReceipt } from "@/lib/receipt/ocr";
import { cash, main, mockList } from "@/test/accounts";
import { server } from "@/test/msw-server";
import { renderRoute } from "@/test/render";
import { mockSession } from "@/test/session";
import {} from "@/test/transactions";

vi.mock(import("@/lib/receipt/ocr"));

vi.setConfig({ testTimeout: 20_000 });

const photo = new File(["jpeg"], "bon.jpg", { type: "image/jpeg" });
const bodySchema = z.record(z.string(), z.unknown());
const girokonto = { ...main, card_digits: ["1234", "5678"] };
const bargeld = { ...cash, card_digits: ["9999"] };

function mockCreate(bodies: Record<string, unknown>[], status = 201): void {
  server.use(
    http.post("/api/v1/accounts/:account/transactions", async ({ request }) => {
      bodies.push(bodySchema.parse(await request.json()));

      return status === 201
        ? HttpResponse.json({ data: { id: 1 } }, { status })
        : HttpResponse.json(
            {
              message: "x",
              errors: { card_digits: ["Karte nicht am Konto."] },
            },
            { status },
          );
    }),
  );
}

async function openSheet(): Promise<HTMLElement> {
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

async function fill(sheet: HTMLElement): Promise<void> {
  await userEvent.type(within(sheet).getByLabelText("Betrag"), "12,5");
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

async function scanFrom(from: HTMLElement): Promise<void> {
  await userEvent.click(
    within(from).getByRole("button", { name: "Kassenzettel scannen" }),
  );
  const scanner = await screen.findByRole("dialog", {
    name: "Kassenzettel scannen",
  });
  await userEvent.upload(
    within(scanner).getByLabelText("Bild oder PDF auswählen"),
    photo,
  );
}

function scanned(cardDigits: string | null): void {
  vi.mocked(scanReceipt).mockResolvedValue({
    merchant: "REWE",
    totalCents: 4200,
    bookedOn: "2025-02-03",
    cardDigits,
  });
}

describe("payment method in quick add (TRA-06)", () => {
  beforeEach(() => {
    mockSession();
    prepareSheet();
    Reflect.deleteProperty(navigator, "mediaDevices");
    Object.defineProperty(URL, "createObjectURL", {
      configurable: true,
      value: vi.fn(() => "blob:receipt"),
    });
    Object.defineProperty(URL, "revokeObjectURL", {
      configurable: true,
      value: vi.fn(),
    });
  });

  it("defaults to cash and offers the cards of the chosen account", async () => {
    mockList([girokonto, bargeld]);
    const bodies: Record<string, unknown>[] = [];
    mockCreate(bodies);
    renderRoute("/");

    const sheet = await openSheet();

    expect(within(sheet).getByRole("radio", { name: "Bar" })).toBeChecked();
    expect(
      within(sheet).getByRole("radio", { name: "Überweisung" }),
    ).toBeVisible();
    expect(
      within(sheet).getByRole("radio", { name: "Karte 1234" }),
    ).toBeVisible();

    await fill(sheet);
    await save(sheet);

    await waitFor(() => {
      expect(bodies).toMatchObject([{ payment_method: "cash" }]);
    });

    expect(bodies[0]).not.toHaveProperty("card_digits");
  });

  it("sends the chosen card, and resets it when the account changes", async () => {
    mockList([girokonto, bargeld]);
    const bodies: Record<string, unknown>[] = [];
    mockCreate(bodies);
    renderRoute("/");

    const sheet = await openSheet();
    await userEvent.click(
      within(sheet).getByRole("radio", { name: "Karte 5678" }),
    );
    await userEvent.click(
      within(sheet).getByRole("radio", { name: "Bargeld" }),
    );

    await waitFor(() => {
      expect(within(sheet).getByRole("radio", { name: "Bar" })).toBeChecked();
    });

    expect(
      within(sheet).getByRole("radio", { name: "Karte 9999" }),
    ).toBeVisible();

    await userEvent.click(
      within(sheet).getByRole("radio", { name: "Girokonto" }),
    );
    await userEvent.click(
      within(sheet).getByRole("radio", { name: "Karte 5678" }),
    );
    await fill(sheet);
    await save(sheet);

    await waitFor(() => {
      expect(bodies).toMatchObject([
        { payment_method: "card", card_digits: "5678" },
      ]);
    });
  });

  it("hints at the account settings when the account has no cards", async () => {
    mockList([main]);
    renderRoute("/");

    const sheet = await openSheet();

    expect(
      within(sheet).getByText(
        "Karten fügst du in den Kontoeinstellungen hinzu.",
      ),
    ).toBeVisible();
  });

  it("has no payment choice for a transfer", async () => {
    mockList([girokonto, bargeld]);
    renderRoute("/");

    const sheet = await openSheet();
    await userEvent.click(
      within(sheet).getByRole("radio", { name: "Umbuchung" }),
    );

    expect(
      within(sheet).queryByRole("radio", { name: "Überweisung" }),
    ).not.toBeInTheDocument();
  });

  it("shows a 422 on the card", async () => {
    mockList([girokonto]);
    mockCreate([], 422);
    renderRoute("/");

    const sheet = await openSheet();
    await userEvent.click(
      within(sheet).getByRole("radio", { name: "Karte 1234" }),
    );
    await fill(sheet);
    await save(sheet);

    expect(
      await within(sheet).findByText("Karte nicht am Konto."),
    ).toBeVisible();
  });

  it("preselects account and card from a scan and sends them", async () => {
    mockList([main, { ...cash, card_digits: ["1234"] }]);
    const bodies: Record<string, unknown>[] = [];
    mockCreate(bodies);
    scanned("1234");
    renderRoute("/");

    const sheet = await openSheet();
    await scanFrom(sheet);

    await waitFor(() => {
      expect(
        within(sheet).getByRole("radio", { name: "Karte 1234" }),
      ).toBeChecked();
    });

    expect(within(sheet).getByRole("radio", { name: "Bargeld" })).toBeChecked();
    expect(within(sheet).getByLabelText("Datum")).toHaveValue("2025-02-03");

    await userEvent.click(
      within(sheet).getByRole("combobox", { name: /^Kategorie/u }),
    );
    await userEvent.click(
      await screen.findByRole("option", { name: "Lebensmittel" }),
    );
    await save(sheet);

    await waitFor(() => {
      expect(bodies).toMatchObject([
        {
          payment_method: "card",
          card_digits: "1234",
          booked_on: "2025-02-03",
        },
      ]);
    });
  });

  it("keeps cash when the scan finds no card", async () => {
    mockList([girokonto]);
    scanned("0000");
    renderRoute("/");

    const sheet = await openSheet();
    await scanFrom(sheet);

    await waitFor(() => {
      expect(within(sheet).getByLabelText("Betrag")).toHaveValue("42,00");
    });

    expect(within(sheet).getByRole("radio", { name: "Bar" })).toBeChecked();
  });

  it("carries the card of a dashboard scan into quick add", async () => {
    mockList([main, { ...cash, card_digits: ["1234"] }]);
    scanned("1234");
    renderRoute("/");
    await screen.findByTestId("dashboard-free");

    await scanFrom(document.body);
    const sheet = await screen.findByRole("dialog", {
      name: "Neue Transaktion",
    });

    await waitFor(() => {
      expect(
        within(sheet).getByRole("radio", { name: "Karte 1234" }),
      ).toBeChecked();
    });
  });
});
