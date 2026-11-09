import { screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { http, HttpResponse } from "msw";

import { todayIso } from "@/features/savings/schemas";
import { captureFrame } from "@/lib/receipt/captureFrame";
import { scanReceipt } from "@/lib/receipt/ocr";
import { scanPdf } from "@/lib/receipt/pdf";
import { main, mockList } from "@/test/accounts";
import { server } from "@/test/msw-server";
import { renderRoute } from "@/test/render";
import { csrfOk } from "@/test/session";

vi.mock(import("@/lib/receipt/ocr"));
vi.mock(import("@/lib/receipt/pdf"), () => ({
  MAX_PDF_BYTES: 1,
  scanPdf: vi.fn(),
}));
vi.mock(import("@/lib/receipt/captureFrame"));

const photo = new File(["jpeg"], "bon.jpg", { type: "image/jpeg" });
const rewe = {
  merchant: "REWE",
  totalCents: 497,
  bookedOn: "2026-11-03",
  cardDigits: null,
};
const nothing = {
  merchant: null,
  totalCents: null,
  bookedOn: null,
  cardDigits: null,
};

/** A camera that answers with one video track; `stop` tells whether the dialog released it. */
function mockCamera(): { stop: ReturnType<typeof vi.fn> } {
  const stop = vi.fn();
  Object.defineProperty(navigator, "mediaDevices", {
    configurable: true,
    value: {
      getUserMedia: vi.fn(async () =>
        Promise.resolve({ getTracks: () => [{ stop }] }),
      ),
    },
  });
  vi.spyOn(HTMLMediaElement.prototype, "play").mockResolvedValue(undefined);

  return { stop };
}

function noCamera(): void {
  Reflect.deleteProperty(navigator, "mediaDevices");
}

async function openQuickAdd(): Promise<HTMLElement> {
  const [add] = await screen.findAllByRole("button", {
    name: "Buchung erfassen",
  });
  if (add === undefined) {
    throw new Error("No add button");
  }
  await userEvent.click(add);

  return screen.findByRole("dialog", { name: "Neue Transaktion" });
}

async function openScanner(from: HTMLElement): Promise<HTMLElement> {
  await userEvent.click(
    within(from).getByRole("button", { name: "Kassenzettel scannen" }),
  );

  return screen.findByRole("dialog", { name: "Kassenzettel scannen" });
}

async function chooseImage(scanner: HTMLElement): Promise<void> {
  await userEvent.upload(
    within(scanner).getByLabelText("Bild oder PDF auswählen"),
    photo,
  );
}

describe("receipt scan", () => {
  beforeEach(() => {
    vi.stubGlobal(
      "ResizeObserver",
      class {
        observe = vi.fn();
        unobserve = vi.fn();
        disconnect = vi.fn();
      },
    );
    // jsdom has no object URLs.
    Object.defineProperty(URL, "createObjectURL", {
      configurable: true,
      value: vi.fn(() => "blob:receipt"),
    });
    Object.defineProperty(URL, "revokeObjectURL", {
      configurable: true,
      value: vi.fn(),
    });
    csrfOk();
    mockList([main]);
    server.use(
      http.get("/api/v1/categories", () => HttpResponse.json({ data: [] })),
    );
    noCamera();
  });

  it("fills quick add from a chosen image and shows it for checking", async () => {
    vi.mocked(scanReceipt).mockResolvedValue(rewe);
    renderRoute("/");

    const sheet = await openQuickAdd();
    await chooseImage(await openScanner(sheet));

    await waitFor(() => {
      expect(within(sheet).getByLabelText("Betrag")).toHaveValue("4,97");
    });

    expect(scanReceipt).toHaveBeenCalledExactlyOnceWith(photo);
    expect(within(sheet).getByLabelText("Beschreibung")).toHaveValue("REWE");
    expect(within(sheet).getByLabelText("Datum")).toHaveValue("2026-11-03");
    expect(within(sheet).queryByText(/nicht erkannt/u)).toBeNull();
  });

  it("reads a chosen PDF and shows its first page for checking", async () => {
    const pdf = new File(["%PDF-"], "bon.pdf", { type: "application/pdf" });
    const page = new Blob(["page"], { type: "image/png" });
    vi.mocked(scanPdf).mockResolvedValue({ ...rewe, image: page });
    const objectUrl = vi.spyOn(URL, "createObjectURL");
    renderRoute("/");

    const sheet = await openQuickAdd();
    const scanner = await openScanner(sheet);
    const input = within(scanner).getByLabelText("Bild oder PDF auswählen");

    expect(input).toHaveAttribute("accept", "image/*,application/pdf,.pdf");

    await userEvent.upload(input, pdf);

    await waitFor(() => {
      expect(within(sheet).getByLabelText("Betrag")).toHaveValue("4,97");
    });

    expect(scanPdf).toHaveBeenCalledExactlyOnceWith(pdf);
    expect(scanReceipt).not.toHaveBeenCalled();
    expect(objectUrl).toHaveBeenCalledWith(page);
  });

  it("closes the scanner and shows the image beside the form", async () => {
    vi.mocked(scanReceipt).mockResolvedValue(rewe);
    renderRoute("/");

    const sheet = await openQuickAdd();
    await chooseImage(await openScanner(sheet));

    expect(
      await within(sheet).findByRole("img", {
        name: "Gescannter Kassenzettel",
      }),
    ).toHaveAttribute("src", "blob:receipt");
    expect(
      screen.queryByRole("dialog", { name: "Kassenzettel scannen" }),
    ).toBeNull();
  });

  it("marks every value it could not read and keeps the defaults", async () => {
    vi.mocked(scanReceipt).mockResolvedValue(nothing);
    renderRoute("/");

    const sheet = await openQuickAdd();
    await chooseImage(await openScanner(sheet));

    expect(
      await within(sheet).findByText("Betrag nicht erkannt – bitte eintragen."),
    ).toBeVisible();
    expect(
      within(sheet).getByText("Händler nicht erkannt – bitte eintragen."),
    ).toBeVisible();
    expect(
      within(sheet).getByText("Datum nicht erkannt – heute eingesetzt."),
    ).toBeVisible();
    expect(within(sheet).getByLabelText("Betrag")).toHaveValue("");
    expect(within(sheet).getByLabelText("Datum")).toHaveValue(todayIso());
  });

  it("switches quick add to an expense", async () => {
    vi.mocked(scanReceipt).mockResolvedValue(rewe);
    renderRoute("/");

    const sheet = await openQuickAdd();
    await userEvent.click(
      within(sheet).getByRole("radio", { name: "Einnahme" }),
    );
    await chooseImage(await openScanner(sheet));

    await waitFor(() => {
      expect(
        within(sheet).getByRole("radio", { name: "Ausgabe" }),
      ).toBeChecked();
    });
  });

  it("takes a photo with the live camera and releases it", async () => {
    const camera = mockCamera();
    const frame = new Blob(["frame"], { type: "image/jpeg" });
    vi.mocked(captureFrame).mockResolvedValue(frame);
    vi.mocked(scanReceipt).mockResolvedValue(rewe);
    renderRoute("/");

    const sheet = await openQuickAdd();
    const scanner = await openScanner(sheet);
    const shutter = within(scanner).getByRole("button", {
      name: "Foto aufnehmen",
    });
    await waitFor(() => {
      expect(shutter).toBeEnabled();
    });

    expect(within(scanner).getByLabelText("Kameravorschau")).toBeVisible();

    await userEvent.click(shutter);

    await waitFor(() => {
      expect(within(sheet).getByLabelText("Betrag")).toHaveValue("4,97");
    });

    expect(scanReceipt).toHaveBeenCalledExactlyOnceWith(frame);
    expect(camera.stop).toHaveBeenCalledExactlyOnceWith();
  });

  it("offers only the image choice without a camera", async () => {
    renderRoute("/");

    const scanner = await openScanner(await openQuickAdd());

    expect(
      within(scanner).getByText(
        "Kamera nicht verfügbar. Wähle ein Bild oder PDF aus.",
      ),
    ).toBeVisible();
    expect(
      within(scanner).getByRole("button", { name: "Foto aufnehmen" }),
    ).toBeDisabled();
  });

  it("says when the camera is refused", async () => {
    Object.defineProperty(navigator, "mediaDevices", {
      configurable: true,
      value: {
        getUserMedia: vi.fn(async () => Promise.reject(new Error("denied"))),
      },
    });
    renderRoute("/");

    const scanner = await openScanner(await openQuickAdd());

    expect(
      await within(scanner).findByText(
        "Kamera nicht verfügbar. Wähle ein Bild oder PDF aus.",
      ),
    ).toBeVisible();
  });

  it("shows progress, then an error with retry when reading fails", async () => {
    let fail: (reason: Error) => void = () => undefined;
    vi.mocked(scanReceipt).mockImplementation(
      async () =>
        new Promise((_resolve, reject) => {
          fail = reject;
        }),
    );
    renderRoute("/");

    const scanner = await openScanner(await openQuickAdd());
    await chooseImage(scanner);

    expect(within(scanner).getByRole("status")).toHaveTextContent(
      "Kassenzettel wird gelesen …",
    );

    fail(new Error("engine"));

    expect(
      await within(scanner).findByText(
        "Der Kassenzettel konnte nicht gelesen werden.",
      ),
    ).toBeVisible();

    await userEvent.click(
      within(scanner).getByRole("button", { name: "Erneut versuchen" }),
    );

    expect(
      within(scanner).getByLabelText("Bild oder PDF auswählen"),
    ).toBeEnabled();
  });

  it("opens a prefilled quick add from the dashboard scan button", async () => {
    vi.mocked(scanReceipt).mockResolvedValue(rewe);
    renderRoute("/");
    await screen.findByTestId("dashboard-free");

    await chooseImage(await openScanner(document.body));
    const sheet = await screen.findByRole("dialog", {
      name: "Neue Transaktion",
    });

    await waitFor(() => {
      expect(within(sheet).getByLabelText("Betrag")).toHaveValue("4,97");
    });

    expect(within(sheet).getByLabelText("Beschreibung")).toHaveValue("REWE");
    expect(within(sheet).getByLabelText("Datum")).toHaveValue("2026-11-03");
    expect(
      within(sheet).getByRole("img", { name: "Gescannter Kassenzettel" }),
    ).toBeVisible();
  });
});
