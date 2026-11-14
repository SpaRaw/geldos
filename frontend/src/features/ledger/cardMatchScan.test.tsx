import { screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { http, HttpResponse } from "msw";

import { prepareSheet } from "@/features/shared-accounts/expenseFixtures";
import { mockGroup } from "@/features/shared-accounts/groupFixtures";
import { scanReceipt } from "@/lib/receipt/ocr";
import { cash, main, mockList } from "@/test/accounts";
import { server } from "@/test/msw-server";
import { renderRoute } from "@/test/render";
import { mockSession } from "@/test/session";

vi.mock(import("@/lib/receipt/ocr"));

const photo = new File(["jpeg"], "bon.jpg", { type: "image/jpeg" });
const CARD_HINT = "Anhand der Kartenendziffern gewählt.";

// Several sheets open one after another; under coverage on a busy machine that takes longer.
vi.setConfig({ testTimeout: 15_000 });

function scanned(cardDigits: string | null): void {
  vi.mocked(scanReceipt).mockResolvedValue({
    merchant: "REWE",
    totalCents: 4200,
    bookedOn: "2026-11-03",
    cardDigits,
  });
}

/** My accounts (cash has the card) and one shared account, whose pot card is never matched. */
function mockCards(
  cashDigits: string[] = ["1234"],
  mainDigits: string[] = [],
): void {
  mockList([
    { ...main, card_digits: mainDigits },
    { ...cash, card_digits: cashDigits },
  ]);
  mockGroup({
    pot: { active: true, balance_cents: 100000, card_digits: ["5678"] },
  });
  server.use(
    http.get("/api/v1/shared-accounts", () =>
      HttpResponse.json({
        data: [
          {
            id: 10,
            name: "Urlaub",
            settlement_mode: "manual",
            members: [{ id: 1, username: "anna" }],
          },
        ],
        meta: { current_page: 1, last_page: 1, total: 1 },
      }),
    ),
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

async function openQuickAdd(): Promise<HTMLElement> {
  const [add] = await screen.findAllByRole("button", {
    name: "Buchung erfassen",
  });
  if (add === undefined) {
    throw new Error("No add button");
  }
  await userEvent.click(add);
  const sheet = await screen.findByRole("dialog", { name: "Neue Transaktion" });
  await within(sheet).findByRole("radio", { name: cash.name });

  return sheet;
}

describe("card match of a receipt scan (OCR-07)", () => {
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

  it("preselects the private account in quick add", async () => {
    mockCards();
    scanned("1234");
    renderRoute("/");

    const sheet = await openQuickAdd();
    await scanFrom(sheet);

    await waitFor(() => {
      expect(
        within(sheet).getByRole("radio", { name: cash.name }),
      ).toBeChecked();
    });

    expect(within(sheet).getByText(CARD_HINT)).toBeVisible();

    await userEvent.click(
      within(sheet).getByRole("radio", { name: main.name }),
    );

    expect(within(sheet).queryByText(CARD_HINT)).not.toBeInTheDocument();
  });

  it.each([
    { name: "no card", digits: null, cash: ["1234"], main: [] },
    { name: "no hit", digits: "9999", cash: ["1234"], main: [] },
    { name: "a pot card", digits: "5678", cash: ["1234"], main: [] },
    { name: "several hits", digits: "5678", cash: ["5678"], main: ["5678"] },
  ])("preselects nothing with $name", async (row) => {
    const digits = row.digits;
    mockCards(row.cash, row.main);
    scanned(digits);
    renderRoute("/");

    const sheet = await openQuickAdd();
    await scanFrom(sheet);

    await waitFor(() => {
      expect(within(sheet).getByLabelText("Betrag")).toHaveValue("42,00");
    });

    expect(within(sheet).getByRole("radio", { name: main.name })).toBeChecked();
    expect(within(sheet).queryByText(CARD_HINT)).not.toBeInTheDocument();
    expect(
      screen.queryByRole("dialog", { name: "Neue Gruppenbuchung" }),
    ).not.toBeInTheDocument();
  });

  it("preselects the private account from the dashboard scan", async () => {
    mockCards();
    scanned("1234");
    renderRoute("/");
    await screen.findByTestId("dashboard-free");

    await scanFrom(document.body);
    const sheet = await screen.findByRole("dialog", {
      name: "Neue Transaktion",
    });

    await waitFor(() => {
      expect(
        within(sheet).getByRole("radio", { name: cash.name }),
      ).toBeChecked();
    });

    expect(within(sheet).getByText(CARD_HINT)).toBeVisible();
  });
});
