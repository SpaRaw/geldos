import { renderHook, waitFor } from "@testing-library/react";

import { useCamera } from "@/components/receipt/useCamera";

describe(useCamera, () => {
  afterEach(() => {
    Reflect.deleteProperty(navigator, "mediaDevices");
  });

  it("asks for the rear camera in high resolution, so receipt text is readable", async () => {
    const getUserMedia = vi.fn(async () =>
      Promise.resolve({ getTracks: () => [] }),
    );
    Object.defineProperty(navigator, "mediaDevices", {
      configurable: true,
      value: { getUserMedia },
    });

    const { result } = renderHook(() => useCamera());

    await waitFor(() => {
      expect(result.current.status).toBe("ready");
    });

    expect(getUserMedia).toHaveBeenCalledExactlyOnceWith({
      audio: false,
      video: {
        facingMode: { ideal: "environment" },
        width: { ideal: 1920 },
        height: { ideal: 1080 },
      },
    });
  });
});
