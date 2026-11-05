import { screen, waitFor } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { http, HttpResponse } from "msw";

import { createQrDetector } from "@/features/friendship/scan/detector";
import { drawQr } from "@/lib/qr";
import { server } from "@/test/msw-server";
import { renderRoute } from "@/test/render";
import { csrfOk, mockSession, mockSettings } from "@/test/session";

vi.mock(import("@/lib/qr"));
vi.mock(import("@/features/friendship/scan/detector"));

const token = "a".repeat(43);
const stop = vi.fn();
const getUserMedia = vi.fn();

function setSecure(value: boolean): void {
  Object.defineProperty(window, "isSecureContext", {
    value,
    configurable: true,
  });
}

function stubCamera(result: "ok" | DOMException): void {
  if (result === "ok") {
    getUserMedia.mockResolvedValue({ getTracks: () => [{ stop }] });
  } else {
    getUserMedia.mockRejectedValue(result);
  }

  Object.defineProperty(navigator, "mediaDevices", {
    value: { getUserMedia },
    configurable: true,
  });
}

/** The detector reports the given values frame by frame, then nothing. */
function detects(...values: (string | null)[]): void {
  const queue = [...values];
  vi.mocked(createQrDetector).mockResolvedValue(async () =>
    Promise.resolve(queue.shift() ?? null),
  );
}

describe("qr scanner", () => {
  beforeEach(() => {
    mockSession();
    mockSettings();
    csrfOk();
    vi.mocked(drawQr).mockResolvedValue("data:image/png;base64,AAAA");
    server.use(
      http.get("/api/v1/friend-link/qr", () =>
        HttpResponse.json({
          url: "https://geldos.example/f/X?e=1&c=1",
          expires_at: new Date(Date.now() + 300_000).toISOString(),
        }),
      ),
      http.get("/api/v1/friend-link", () =>
        HttpResponse.json({ token: "X", url: "https://geldos.example/f/X" }),
      ),
    );
    setSecure(true);
    stop.mockClear();
    getUserMedia.mockReset();
    vi.spyOn(HTMLMediaElement.prototype, "play").mockResolvedValue(undefined);
  });

  afterEach(() => {
    vi.restoreAllMocks();
    Reflect.deleteProperty(navigator, "mediaDevices");
    setSecure(true);
  });

  it("shows my code by default and switches to the scanner", async () => {
    stubCamera("ok");
    detects();
    const user = userEvent.setup();
    renderRoute("/friends/add");

    expect(await screen.findByTestId("qr-panel")).toBeInTheDocument();
    expect(getUserMedia).not.toHaveBeenCalled();

    await user.click(screen.getByRole("tab", { name: "Scannen" }));

    expect(await screen.findByTestId("scan-viewfinder")).toBeInTheDocument();
    expect(await screen.findByText(/Halte die Kamera/u)).toBeInTheDocument();
    expect(getUserMedia).toHaveBeenCalledExactlyOnceWith(expect.anything());
  });

  it("opens the scan tab from the url", async () => {
    stubCamera("ok");
    detects();
    renderRoute("/friends/add?tab=scan");

    expect(await screen.findByTestId("scan-viewfinder")).toBeInTheDocument();
    expect(screen.getByRole("tab", { name: "Scannen" })).toHaveAttribute(
      "aria-selected",
      "true",
    );
  });

  it("navigates to the landing page for a valid code and stops the camera", async () => {
    stubCamera("ok");
    detects(`${window.location.origin}/f/${token}?e=9&c=abc`);
    const { router } = renderRoute("/friends/add?tab=scan");

    await waitFor(() => {
      expect(router.state.location.pathname).toBe(`/f/${token}`);
    });

    expect(router.state.location.search).toBe("?e=9&c=abc");
    expect(stop).toHaveBeenCalledWith();
  });

  it("ignores foreign codes and keeps scanning", async () => {
    stubCamera("ok");
    detects(
      `https://evil.example/f/${token}`,
      "just text",
      `${window.location.origin}/f/${token}`,
    );
    const { router } = renderRoute("/friends/add?tab=scan");

    await waitFor(() => {
      expect(router.state.location.pathname).toBe(`/f/${token}`);
    });
  });

  it("stops the camera on tab switch and keeps my code working", async () => {
    stubCamera("ok");
    detects();
    const user = userEvent.setup();
    renderRoute("/friends/add?tab=scan");
    await screen.findByTestId("scan-viewfinder");

    await user.click(screen.getByRole("tab", { name: "Mein Code" }));

    expect(stop).toHaveBeenCalledWith();
    expect(await screen.findByTestId("qr-panel")).toBeInTheDocument();
  });

  it("stops the camera on unmount", async () => {
    stubCamera("ok");
    detects();
    const { unmount } = renderRoute("/friends/add?tab=scan");
    await screen.findByTestId("scan-viewfinder");
    await waitFor(() => {
      expect(getUserMedia).toHaveBeenCalledWith(expect.anything());
    });
    await Promise.resolve();

    unmount();

    await waitFor(() => {
      expect(stop).toHaveBeenCalledWith();
    });
  });

  it("explains a denied permission", async () => {
    stubCamera(new DOMException("denied", "NotAllowedError"));
    renderRoute("/friends/add?tab=scan");

    expect(await screen.findByRole("alert")).toHaveTextContent(
      /Kamerazugriff/u,
    );
    expect(screen.getByRole("tab", { name: "Mein Code" })).toBeEnabled();
  });

  it("explains a missing camera", async () => {
    stubCamera(new DOMException("none", "NotFoundError"));
    renderRoute("/friends/add?tab=scan");

    expect(await screen.findByRole("alert")).toHaveTextContent(/keine Kamera/u);
  });

  it("explains an insecure context", async () => {
    stubCamera("ok");
    setSecure(false);
    renderRoute("/friends/add?tab=scan");

    expect(await screen.findByRole("alert")).toHaveTextContent(/HTTPS/u);
  });
});
