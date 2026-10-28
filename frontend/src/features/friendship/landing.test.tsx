import { screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { http, HttpResponse } from "msw";

import {
  landing,
  mockPreview,
  qrLanding,
  recordPost,
  sent,
  token,
} from "@/test/friendship";
import { server } from "@/test/msw-server";
import { renderRoute } from "@/test/render";
import { csrfOk, locationOf, mockSession, mockSettings } from "@/test/session";

describe("friend link landing", () => {
  beforeEach(() => {
    mockSession();
    mockSettings();
    csrfOk();
  });

  it("asks before sending a plain request and sends it", async () => {
    mockPreview();
    const request = recordPost("/api/v1/friend-requests", sent);
    renderRoute(landing);

    expect(
      await screen.findByText("Freundschaftsanfrage an bob senden?"),
    ).toBeInTheDocument();

    await userEvent.click(
      screen.getByRole("button", { name: "Anfrage senden" }),
    );

    expect(
      await screen.findByText(
        "Anfrage gesendet. bob muss sie noch bestätigen.",
      ),
    ).toBeInTheDocument();
    expect(request.bodies).toStrictEqual([{ token }]);
  });

  it("redeems a scanned code first and sends no plain request", async () => {
    mockPreview();
    const qr = recordPost("/api/v1/friendships/qr", sent);
    const plain = recordPost("/api/v1/friend-requests", sent);
    renderRoute(qrLanding);

    await userEvent.click(
      await screen.findByRole("button", { name: "Anfrage senden" }),
    );

    expect(
      await screen.findByText(
        "Anfrage gesendet. bob muss sie noch bestätigen.",
      ),
    ).toBeInTheDocument();
    expect(qr.bodies).toStrictEqual([
      { token, e: 1999999999, c: "signedcode" },
    ]);
    expect(plain.bodies).toStrictEqual([]);
  });

  it("falls back to a plain request when the code is expired", async () => {
    mockPreview();
    const qr = recordPost("/api/v1/friendships/qr", () =>
      HttpResponse.json(
        { message: "expired", errors: { c: ["expired"] } },
        { status: 422 },
      ),
    );
    const plain = recordPost("/api/v1/friend-requests", sent);
    renderRoute(qrLanding);

    await userEvent.click(
      await screen.findByRole("button", { name: "Anfrage senden" }),
    );

    expect(
      await screen.findByText(
        "Anfrage gesendet. bob muss sie noch bestätigen.",
      ),
    ).toBeInTheDocument();
    expect(qr.bodies).toHaveLength(1);
    expect(plain.bodies).toStrictEqual([{ token }]);
  });

  it("ignores a malformed expiry and sends a plain request", async () => {
    mockPreview();
    const qr = recordPost("/api/v1/friendships/qr", sent);
    const plain = recordPost("/api/v1/friend-requests", sent);
    renderRoute(`${landing}?e=soon&c=signedcode`);

    await userEvent.click(
      await screen.findByRole("button", { name: "Anfrage senden" }),
    );

    await screen.findByText("Anfrage gesendet. bob muss sie noch bestätigen.");

    expect(qr.bodies).toStrictEqual([]);
    expect(plain.bodies).toStrictEqual([{ token }]);
  });

  it("shows the server reason when the request is refused", async () => {
    mockPreview();
    recordPost("/api/v1/friend-requests", () =>
      HttpResponse.json(
        {
          message: "x",
          errors: { token: ["Ihr seid bereits befreundet."] },
        },
        { status: 422 },
      ),
    );
    renderRoute(landing);

    await userEvent.click(
      await screen.findByRole("button", { name: "Anfrage senden" }),
    );

    expect(
      await screen.findByText("Ihr seid bereits befreundet."),
    ).toBeInTheDocument();
    expect(
      screen.getByRole("button", { name: "Anfrage senden" }),
    ).toBeEnabled();
  });

  it("keeps the button usable and toasts when the request fails", async () => {
    mockPreview();
    recordPost("/api/v1/friend-requests", () =>
      HttpResponse.json({ message: "boom" }, { status: 500 }),
    );
    renderRoute(landing);

    await userEvent.click(
      await screen.findByRole("button", { name: "Anfrage senden" }),
    );

    expect(
      await screen.findByText(/Etwas ist schiefgelaufen/u),
    ).toBeInTheDocument();
    expect(
      screen.getByRole("button", { name: "Anfrage senden" }),
    ).toBeEnabled();
  });

  it("says so when the link is invalid", async () => {
    server.use(
      http.get(`/api/v1/friend-link/${token}`, () =>
        HttpResponse.json({ message: "nope" }, { status: 404 }),
      ),
    );
    renderRoute(landing);

    expect(
      await screen.findByText(
        "Dieser Freundschafts-Link ist ungültig oder nicht mehr aktiv.",
      ),
    ).toBeInTheDocument();
    expect(
      screen.queryByRole("button", { name: "Anfrage senden" }),
    ).not.toBeInTheDocument();
  });

  it("shows the reason when it is your own link", async () => {
    server.use(
      http.get(`/api/v1/friend-link/${token}`, () =>
        HttpResponse.json(
          { message: "x", errors: { token: ["Das ist dein eigener Link."] } },
          { status: 422 },
        ),
      ),
    );
    renderRoute(landing);

    expect(
      await screen.findByText("Das ist dein eigener Link."),
    ).toBeInTheDocument();
  });

  it("sends a guest to login and keeps the whole link as next", async () => {
    mockSession(null);
    const { router } = renderRoute(qrLanding);

    await screen.findByRole("heading", { name: "Anmelden" });

    expect(locationOf(router)).toBe(
      `/login?next=${encodeURIComponent(qrLanding)}`,
    );
  });
});
