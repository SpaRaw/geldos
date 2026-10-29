import { screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { delay, http, HttpResponse } from "msw";

import { drawQr } from "@/lib/qr";
import { server } from "@/test/msw-server";
import { renderRoute } from "@/test/render";
import {
  csrfOk,
  mockSession,
  mockSettings,
  mockTwoFactor,
  TWO_FACTOR_CODE,
  TWO_FACTOR_PASSWORD,
  TWO_FACTOR_SECRET,
  type MockSettings,
} from "@/test/session";

vi.mock(import("@/lib/qr"));

async function openSection(initial?: Partial<MockSettings>): Promise<void> {
  mockSession();
  csrfOk();
  const state = mockSettings({
    locale: "de",
    paypal_me_name: null,
    ...initial,
  });
  mockTwoFactor(state);
  renderRoute("/");
  await userEvent.click(
    await screen.findByRole("button", { name: "Profil öffnen" }),
  );
  await screen.findByRole("dialog", { name: "Profil" });
}

async function enterPassword(password: string, action: string): Promise<void> {
  await userEvent.type(
    await screen.findByLabelText("Aktuelles Passwort"),
    password,
  );
  await userEvent.click(screen.getByRole("button", { name: action }));
}

describe("two-factor settings", () => {
  beforeEach(() => {
    vi.mocked(drawQr).mockResolvedValue("data:image/png;base64,AAAA");
  });

  it("shows its own loading state while the settings load", async () => {
    mockSession();
    csrfOk();
    server.use(
      http.get("/api/v1/settings", async () => {
        await delay("infinite");
      }),
    );
    renderRoute("/");
    await userEvent.click(
      await screen.findByRole("button", { name: "Profil öffnen" }),
    );
    const dialog = await screen.findByRole("dialog", { name: "Profil" });

    expect(
      within(dialog).getAllByRole("status", { name: "Lädt" }).length,
    ).toBeGreaterThanOrEqual(2);
  });

  it("shows its own error with a retry when the settings fail to load", async () => {
    mockSession();
    csrfOk();
    server.use(
      http.get(
        "/api/v1/settings",
        () => new HttpResponse(null, { status: 500 }),
      ),
    );
    renderRoute("/");
    await userEvent.click(
      await screen.findByRole("button", { name: "Profil öffnen" }),
    );
    const dialog = await screen.findByRole("dialog", { name: "Profil" });

    await waitFor(() => {
      expect(within(dialog).getAllByRole("alert")).toHaveLength(2);
    });
  });

  it("announces the status text politely", async () => {
    await openSection();

    expect(
      await screen.findByText("Die Zwei-Faktor-Anmeldung ist aus."),
    ).toHaveAttribute("aria-live", "polite");
  });

  it("is off by default and offers both methods", async () => {
    await openSection();

    expect(
      await screen.findByText("Die Zwei-Faktor-Anmeldung ist aus."),
    ).toBeInTheDocument();
    expect(
      screen.getByRole("button", { name: "Authenticator-App nutzen" }),
    ).toBeInTheDocument();
    expect(
      screen.getByRole("button", { name: "Codes per E-Mail senden" }),
    ).toBeInTheDocument();
  });

  it("enables TOTP with a QR code, the secret text and a confirm code", async () => {
    await openSection();

    await userEvent.click(
      await screen.findByRole("button", { name: "Authenticator-App nutzen" }),
    );
    await enterPassword(TWO_FACTOR_PASSWORD, "Weiter");

    expect(
      await screen.findByRole("img", {
        name: "QR-Code für deine Authenticator-App",
      }),
    ).toBeInTheDocument();
    expect(screen.getByText(TWO_FACTOR_SECRET)).toBeInTheDocument();

    await userEvent.type(
      screen.getByLabelText("Code aus der App"),
      TWO_FACTOR_CODE,
    );
    await userEvent.click(screen.getByRole("button", { name: "Einschalten" }));

    expect(
      await screen.findByText(
        "Die Zwei-Faktor-Anmeldung ist an: Authenticator-App.",
      ),
    ).toBeInTheDocument();
    expect(screen.queryByText(TWO_FACTOR_SECRET)).not.toBeInTheDocument();
  });

  it("reserves the QR box while the code is drawn", async () => {
    vi.mocked(drawQr).mockReturnValue(new Promise<string>(() => undefined));
    await openSection();

    await userEvent.click(
      await screen.findByRole("button", { name: "Authenticator-App nutzen" }),
    );
    await enterPassword(TWO_FACTOR_PASSWORD, "Weiter");

    expect(await screen.findByRole("status", { name: "Lädt" })).toHaveClass(
      "size-48",
    );
  });

  it("tells the user when the QR code cannot be drawn and keeps the secret", async () => {
    vi.mocked(drawQr).mockRejectedValue(new Error("fail"));
    await openSection();

    await userEvent.click(
      await screen.findByRole("button", { name: "Authenticator-App nutzen" }),
    );
    await enterPassword(TWO_FACTOR_PASSWORD, "Weiter");

    expect(
      await screen.findByText(
        "Der QR-Code konnte nicht angezeigt werden. Gib den Schlüssel manuell ein.",
      ),
    ).toBeInTheDocument();
    expect(screen.getByText(TWO_FACTOR_SECRET)).toBeInTheDocument();
  });

  it("shows a wrong password on the field", async () => {
    await openSection();

    await userEvent.click(
      await screen.findByRole("button", { name: "Authenticator-App nutzen" }),
    );
    await enterPassword("nope", "Weiter");

    expect(await screen.findByText("Ungültig.")).toBeInTheDocument();
    expect(screen.queryByText(TWO_FACTOR_SECRET)).not.toBeInTheDocument();
  });

  it("shows a wrong confirm code on the field and keeps the setup open", async () => {
    await openSection();

    await userEvent.click(
      await screen.findByRole("button", { name: "Authenticator-App nutzen" }),
    );
    await enterPassword(TWO_FACTOR_PASSWORD, "Weiter");
    await userEvent.type(
      await screen.findByLabelText("Code aus der App"),
      "000000",
    );
    await userEvent.click(screen.getByRole("button", { name: "Einschalten" }));

    expect(await screen.findByText("Ungültig.")).toBeInTheDocument();
    expect(screen.getByText(TWO_FACTOR_SECRET)).toBeInTheDocument();
  });

  it("drops the secret when the setup is cancelled", async () => {
    await openSection();

    await userEvent.click(
      await screen.findByRole("button", { name: "Authenticator-App nutzen" }),
    );
    await enterPassword(TWO_FACTOR_PASSWORD, "Weiter");
    await screen.findByText(TWO_FACTOR_SECRET);
    await userEvent.click(screen.getByRole("button", { name: "Abbrechen" }));

    expect(screen.queryByText(TWO_FACTOR_SECRET)).not.toBeInTheDocument();
    expect(
      screen.getByText("Die Zwei-Faktor-Anmeldung ist aus."),
    ).toBeInTheDocument();
  });

  it("enables the email method with the password only", async () => {
    await openSection();

    await userEvent.click(
      await screen.findByRole("button", { name: "Codes per E-Mail senden" }),
    );
    await enterPassword(TWO_FACTOR_PASSWORD, "Weiter");

    expect(
      await screen.findByText("Die Zwei-Faktor-Anmeldung ist an: E-Mail-Code."),
    ).toBeInTheDocument();
  });

  it("needs the password to disable and turns the section off", async () => {
    await openSection({ two_factor: "totp" });

    await userEvent.click(
      await screen.findByRole("button", { name: "Ausschalten" }),
    );
    await enterPassword("nope", "Ausschalten");

    expect(await screen.findByText("Ungültig.")).toBeInTheDocument();

    await userEvent.clear(screen.getByLabelText("Aktuelles Passwort"));
    await userEvent.type(
      screen.getByLabelText("Aktuelles Passwort"),
      TWO_FACTOR_PASSWORD,
    );
    await userEvent.click(
      within(screen.getByRole("dialog")).getByRole("button", {
        name: "Ausschalten",
      }),
    );

    await waitFor(() => {
      expect(
        screen.getByText("Die Zwei-Faktor-Anmeldung ist aus."),
      ).toBeInTheDocument();
    });
  });
});
