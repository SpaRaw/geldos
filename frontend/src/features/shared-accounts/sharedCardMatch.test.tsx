import { screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { http, HttpResponse } from "msw";

import {
  mockWrites,
  openNewExpense,
  pickCategory,
  prepareSheet,
  save,
  type Recorded,
} from "@/features/shared-accounts/expenseFixtures";
import { mockGroup } from "@/features/shared-accounts/groupFixtures";
import { scanReceipt } from "@/lib/receipt/ocr";
import { cash, main, mockList } from "@/test/accounts";
import { server } from "@/test/msw-server";
import { renderRoute } from "@/test/render";
import { mockSession } from "@/test/session";

vi.mock(import("@/lib/receipt/ocr"));

const photo = new File(["jpeg"], "bon.jpg", { type: "image/jpeg" });
const CARD_HINT = "Anhand der Kartenendziffern gewählt.";
const ACCOUNT_LABEL = "Privatkonto für diese Buchung";

// Every keystroke re-renders the sheet; under coverage on a busy machine a typing journey takes longer.
vi.setConfig({ testTimeout: 15_000 });

function scanned(cardDigits: string | null): void {
  vi.mocked(scanReceipt).mockResolvedValue({
    merchant: "REWE",
    totalCents: 4200,
    bookedOn: "2026-11-03",
    cardDigits,
  });
}

/** Cash has card 1234, the pot of this group 5678, the pot of another group 9999. */
function mockCards(): void {
  mockList([main, { ...cash, card_digits: ["1234"] }]);
  mockGroup({
    pot: { active: true, balance_cents: 100000, card_digits: ["5678"] },
  });
  server.use(
    http.get("/api/v1/shared-accounts", () =>
      HttpResponse.json({
        data: [10, 20].map((id) => ({
          id,
          name: `Gruppe ${String(id)}`,
          settlement_mode: "manual",
          members: [],
        })),
        meta: { current_page: 1, last_page: 1, total: 2 },
      }),
    ),
    http.get("/api/v1/shared-accounts/20/pot", () =>
      HttpResponse.json({
        data: { active: true, balance_cents: 0, card_digits: ["9999"] },
      }),
    ),
  );
}

async function scanInto(sheet: HTMLElement): Promise<void> {
  await userEvent.click(
    within(sheet).getByRole("button", { name: "Kassenzettel scannen" }),
  );
  const scanner = await screen.findByRole("dialog", {
    name: "Kassenzettel scannen",
  });
  await userEvent.upload(
    within(scanner).getByLabelText("Bild oder PDF auswählen"),
    photo,
  );
  await waitFor(() => {
    expect(within(sheet).getByLabelText("Betrag")).toHaveValue("42,00");
  });
}

describe("card match in the group form (OCR-07, VER-05)", () => {
  beforeEach(() => {
    mockSession();
    prepareSheet();
    mockCards();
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

  it("makes me the payer and books the mirror on my card's account", async () => {
    scanned("1234");
    const requests: Recorded[] = [];
    mockWrites(requests);
    renderRoute("/shared/10");

    const sheet = await openNewExpense();
    await userEvent.click(within(sheet).getByRole("radio", { name: "ben" }));
    await scanInto(sheet);
    const accounts = await within(sheet).findByRole("radiogroup", {
      name: ACCOUNT_LABEL,
    });

    expect(within(sheet).getByRole("radio", { name: "Ich" })).toBeChecked();
    expect(
      within(accounts).getByRole("radio", { name: cash.name }),
    ).toBeChecked();
    expect(within(sheet).getByText(CARD_HINT)).toBeVisible();

    await pickCategory(sheet);
    await save(sheet);
    await waitFor(() => {
      expect(requests).toHaveLength(1);
    });

    expect(requests[0]?.body).toMatchObject({
      paid_by: 1,
      mirror_account_id: cash.id,
    });
  });

  it("lets me pick another account, which drops the hint", async () => {
    scanned("1234");
    const requests: Recorded[] = [];
    mockWrites(requests);
    renderRoute("/shared/10");

    const sheet = await openNewExpense();
    await scanInto(sheet);
    const accounts = await within(sheet).findByRole("radiogroup", {
      name: ACCOUNT_LABEL,
    });
    await userEvent.click(
      within(accounts).getByRole("radio", { name: main.name }),
    );

    expect(within(sheet).queryByText(CARD_HINT)).not.toBeInTheDocument();

    await pickCategory(sheet);
    await save(sheet);
    await waitFor(() => {
      expect(requests[0]?.body).toMatchObject({ mirror_account_id: main.id });
    });
  });

  it("drops the card account when someone else paid", async () => {
    scanned("1234");
    const requests: Recorded[] = [];
    mockWrites(requests);
    renderRoute("/shared/10");

    const sheet = await openNewExpense();
    await scanInto(sheet);
    await within(sheet).findByRole("radiogroup", { name: ACCOUNT_LABEL });
    await userEvent.click(within(sheet).getByRole("radio", { name: "ben" }));

    expect(
      within(sheet).queryByRole("radiogroup", { name: ACCOUNT_LABEL }),
    ).not.toBeInTheDocument();

    await pickCategory(sheet);
    await save(sheet);
    await waitFor(() => {
      expect(requests).toHaveLength(1);
    });

    expect(requests[0]?.body).not.toHaveProperty("mirror_account_id");
  });

  it("makes this group's pot the payer", async () => {
    scanned("5678");
    renderRoute("/shared/10");

    const sheet = await openNewExpense();
    await scanInto(sheet);

    await waitFor(() => {
      expect(within(sheet).getByRole("radio", { name: "Kasse" })).toBeChecked();
    });

    expect(within(sheet).getByText(CARD_HINT)).toBeVisible();
  });

  it.each([
    ["the pot of another group", "9999"],
    ["no hit", "4444"],
    ["no card", null],
  ])("changes nothing for %s", async (_name, digits) => {
    scanned(digits);
    renderRoute("/shared/10");

    const sheet = await openNewExpense();
    await scanInto(sheet);

    expect(within(sheet).getByRole("radio", { name: "Ich" })).toBeChecked();
    expect(within(sheet).queryByText(CARD_HINT)).not.toBeInTheDocument();
    expect(
      within(sheet).queryByRole("radiogroup", { name: ACCOUNT_LABEL }),
    ).not.toBeInTheDocument();
  });
});
