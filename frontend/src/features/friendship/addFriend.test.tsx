import { screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { http, HttpResponse } from "msw";

import { drawQr } from "@/lib/qr";
import { server } from "@/test/msw-server";
import { renderRoute } from "@/test/render";
import { csrfOk, mockSession, mockSettings } from "@/test/session";

vi.mock(import("@/lib/qr"));

const plain = "https://geldos.example/f/PLAINTOKEN";
const future = (ms: number): string => new Date(Date.now() + ms).toISOString();

interface Calls {
  qr: number;
  regenerated: number;
}

function mockLink(expiresInMs = 300_000): Calls {
  const calls: Calls = { qr: 0, regenerated: 0 };
  let token = "PLAINTOKEN";
  server.use(
    http.get("/api/v1/friend-link/qr", () => {
      calls.qr += 1;

      return HttpResponse.json({
        url: `https://geldos.example/f/${token}?e=1&c=${String(calls.qr)}`,
        expires_at: future(expiresInMs),
      });
    }),
    http.get("/api/v1/friend-link", () =>
      HttpResponse.json({
        token,
        url: `https://geldos.example/f/${token}`,
      }),
    ),
    http.post("/api/v1/friend-link/regenerate", () => {
      calls.regenerated += 1;
      token = "NEWTOKEN";

      return HttpResponse.json({
        token,
        url: `https://geldos.example/f/${token}`,
      });
    }),
  );

  return calls;
}

describe("add friend page", () => {
  beforeEach(() => {
    mockSession();
    mockSettings();
    csrfOk();
    vi.mocked(drawQr).mockResolvedValue("data:image/png;base64,AAAA");
  });

  afterEach(() => {
    vi.unstubAllGlobals();
  });

  it("renders the QR with alt text and the plain link as text", async () => {
    mockLink();
    renderRoute("/friends/add");

    const image = await screen.findByRole("img", {
      name: "QR-Code für deinen Freundschafts-Link",
    });

    expect(image).toHaveAttribute("src", "data:image/png;base64,AAAA");
    expect(await screen.findByText(plain)).toBeInTheDocument();
    expect(vi.mocked(drawQr)).toHaveBeenCalledWith(
      expect.stringContaining("e=1&c=1"),
    );
  });

  it("refetches the QR before it expires", async () => {
    const calls = mockLink(1500);
    renderRoute("/friends/add");

    await waitFor(() => {
      expect(calls.qr).toBeGreaterThanOrEqual(2);
    });
  });

  it("stops polling the QR once a refetch fails", async () => {
    let qrCalls = 0;
    server.use(
      http.get("/api/v1/friend-link/qr", () => {
        qrCalls += 1;

        return qrCalls === 1
          ? HttpResponse.json({
              url: "https://geldos.example/f/T?e=1&c=1",
              expires_at: future(1500),
            })
          : HttpResponse.json({}, { status: 500 });
      }),
      http.get("/api/v1/friend-link", () =>
        HttpResponse.json({ token: "T", url: plain }),
      ),
    );
    renderRoute("/friends/add");

    await waitFor(() => {
      expect(qrCalls).toBe(2);
    });
    await screen.findByRole("alert");
    await new Promise((resolve) => setTimeout(resolve, 2500));

    expect(qrCalls).toBe(2);
  }, 10_000);

  it("keeps the QR skeleton the size of the loaded panel", async () => {
    mockLink();
    renderRoute("/friends/add");

    const skeleton = await screen.findByTestId("qr-skeleton");

    expect(skeleton).toHaveClass("bg-ink-200", "p-3", "rounded-lg");

    await screen.findByTestId("qr-panel");
  });

  it("glows the QR panel and adds icons to the actions", async () => {
    mockLink();
    vi.stubGlobal("navigator", { share: vi.fn() });
    renderRoute("/friends/add");

    expect(await screen.findByTestId("qr-panel")).toHaveClass("glow-primary");

    const share = await screen.findByRole("button", { name: "Link teilen" });
    const regenerate = screen.getByRole("button", {
      name: "Neuen Link erzeugen",
    });

    expect(within(share).getByTestId("share-icon")).toBeInTheDocument();
    expect(
      within(regenerate).getByTestId("regenerate-icon"),
    ).toBeInTheDocument();
  });

  it("shows an error with retry when the QR fails", async () => {
    server.use(
      http.get("/api/v1/friend-link/qr", () =>
        HttpResponse.json({}, { status: 500 }),
      ),
      http.get("/api/v1/friend-link", () =>
        HttpResponse.json({ token: "T", url: plain }),
      ),
    );
    renderRoute("/friends/add");

    expect(await screen.findByRole("alert")).toHaveTextContent(
      "konnte nicht geladen werden",
    );
    expect(
      screen.getByRole("button", { name: "Erneut versuchen" }),
    ).toBeInTheDocument();
  });

  it("shows an error with retry when drawing the QR fails", async () => {
    mockLink();
    vi.mocked(drawQr).mockRejectedValueOnce(new Error("canvas"));
    renderRoute("/friends/add");

    expect(await screen.findByRole("alert")).toHaveTextContent(
      "QR-Code konnte nicht erstellt werden",
    );

    await userEvent.click(
      screen.getByRole("button", { name: "Erneut versuchen" }),
    );

    expect(
      await screen.findByRole("img", {
        name: "QR-Code für deinen Freundschafts-Link",
      }),
    ).toBeInTheDocument();
  });

  it("styles the actions per design and the QR on an ink panel", async () => {
    mockLink();
    vi.stubGlobal("navigator", { share: vi.fn() });
    renderRoute("/friends/add");

    const image = await screen.findByRole("img", {
      name: "QR-Code für deinen Freundschafts-Link",
    });
    const share = await screen.findByRole("button", { name: "Link teilen" });
    const regenerate = screen.getByRole("button", {
      name: "Neuen Link erzeugen",
    });

    expect(screen.getByTestId("qr-panel")).toHaveClass(
      "bg-ink-200",
      "p-3",
      "rounded-lg",
    );
    expect(image).toHaveClass("size-44");
    expect(share).toHaveClass("border-primary", "text-primary");
    expect(share).not.toHaveClass("bg-primary");
    expect(regenerate).toHaveClass("min-h-11");
  });

  it("shares the plain link with the Web Share API", async () => {
    mockLink();
    const share = vi.fn().mockResolvedValue(undefined);
    vi.stubGlobal("navigator", { share });
    renderRoute("/friends/add");

    await userEvent.click(
      await screen.findByRole("button", { name: "Link teilen" }),
    );

    expect(share).toHaveBeenCalledWith(expect.objectContaining({ url: plain }));
  });

  it("copies the plain link when sharing is unavailable", async () => {
    mockLink();
    const writeText = vi.fn().mockResolvedValue(undefined);
    vi.stubGlobal("navigator", {
      share: undefined,
      clipboard: { writeText },
    });
    renderRoute("/friends/add");

    await userEvent.click(
      await screen.findByRole("button", { name: "Link kopieren" }),
    );

    expect(writeText).toHaveBeenCalledWith(plain);
    expect(await screen.findByText("Link kopiert.")).toBeInTheDocument();
  });

  it("regenerates after confirm and shows the new link", async () => {
    const calls = mockLink();
    renderRoute("/friends/add");

    await userEvent.click(
      await screen.findByRole("button", { name: "Neuen Link erzeugen" }),
    );

    expect(calls.regenerated).toBe(0);
    expect(
      await screen.findByText(/Der alte Link und QR-Code werden ungültig/u),
    ).toBeInTheDocument();

    await userEvent.click(screen.getByRole("button", { name: "Neu erzeugen" }));

    expect(
      await screen.findByText(
        "Neuer Link erzeugt. Der alte Link ist nicht mehr gültig.",
      ),
    ).toBeInTheDocument();
    expect(
      await screen.findByText("https://geldos.example/f/NEWTOKEN"),
    ).toBeInTheDocument();
    expect(calls.regenerated).toBe(1);
  });

  it("keeps the old link when regenerate is cancelled", async () => {
    const calls = mockLink();
    renderRoute("/friends/add");

    await userEvent.click(
      await screen.findByRole("button", { name: "Neuen Link erzeugen" }),
    );
    await userEvent.click(screen.getByRole("button", { name: "Abbrechen" }));

    expect(calls.regenerated).toBe(0);
  });

  it("links from the friends page", async () => {
    server.use(
      http.get("/api/v1/friends", () => HttpResponse.json({ data: [] })),
      http.get("/api/v1/friend-requests", () =>
        HttpResponse.json({ data: { incoming: [], outgoing: [] } }),
      ),
    );
    renderRoute("/friends");

    const link = await screen.findByRole("link", { name: "Freund hinzufügen" });

    expect(link).toHaveAttribute("href", "/friends/add");
    expect(link).toHaveClass("border-primary", "text-primary");
    expect(link).not.toHaveClass("bg-primary");
  });
});
