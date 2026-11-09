import { screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";

import {
  openNewExpense,
  prepareSheet,
} from "@/features/shared-accounts/expenseFixtures";
import { mockGroup, tx } from "@/features/shared-accounts/groupFixtures";
import { scanReceipt } from "@/lib/receipt/ocr";
import { renderRoute } from "@/test/render";
import { mockSession } from "@/test/session";

vi.mock(import("@/lib/receipt/ocr"));

const photo = new File(["jpeg"], "bon.jpg", { type: "image/jpeg" });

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
}

// Every keystroke re-renders the sheet; under coverage on a busy machine a typing journey needs more than 5 s.
vi.setConfig({ testTimeout: 15_000 });

describe("scan a receipt into a group expense (OCR-05)", () => {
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

  it("fills amount, merchant and date and splits the amount", async () => {
    mockGroup();
    vi.mocked(scanReceipt).mockResolvedValue({
      merchant: "Pizzeria Roma",
      totalCents: 3000,
      bookedOn: "2026-10-30",
      cardDigits: null,
    });
    renderRoute("/shared/10");

    const sheet = await openNewExpense();
    await scanInto(sheet);

    await waitFor(() => {
      expect(within(sheet).getByLabelText("Betrag")).toHaveValue("30,00");
    });

    expect(within(sheet).getByLabelText("Beschreibung")).toHaveValue(
      "Pizzeria Roma",
    );
    expect(within(sheet).getByLabelText("Datum")).toHaveValue("2026-10-30");
    expect(
      within(sheet).getByText("auf 3 Personen · je 10,00 €"),
    ).toBeVisible();
  });

  it("marks the total it could not read", async () => {
    mockGroup();
    vi.mocked(scanReceipt).mockResolvedValue({
      merchant: "Kiosk",
      totalCents: null,
      bookedOn: "2026-10-30",
      cardDigits: null,
    });
    renderRoute("/shared/10");

    const sheet = await openNewExpense();
    await scanInto(sheet);

    expect(
      await within(sheet).findByText("Betrag nicht erkannt – bitte eintragen."),
    ).toBeVisible();
    expect(
      within(sheet).getByRole("img", { name: "Gescannter Kassenzettel" }),
    ).toBeVisible();
  });

  it("offers no scan when editing an entry", async () => {
    mockGroup({
      pages: {
        1: {
          data: [{ ...tx("Pizza", 1, [[1, 1000]]), can_edit: true }],
          meta: { current_page: 1, last_page: 1 },
        },
      },
    });
    renderRoute("/shared/10");

    await userEvent.click(
      await screen.findByRole("button", { name: "Buchung bearbeiten: Pizza" }),
    );
    const sheet = await screen.findByRole("dialog", {
      name: "Buchung bearbeiten",
    });

    expect(
      within(sheet).queryByRole("button", { name: "Kassenzettel scannen" }),
    ).toBeNull();
  });
});
