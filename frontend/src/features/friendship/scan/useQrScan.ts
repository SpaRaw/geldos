import type { RefObject } from "react";
import { useEffect, useRef, useState } from "react";

import { createQrDetector } from "@/features/friendship/scan/detector";
import { friendPathFrom } from "@/features/friendship/scan/friendUrl";

const SCAN_INTERVAL_MS = 250;

export type ScanError = "denied" | "noCamera" | "insecure" | "failed";

interface ScanState {
  /** Attach to the `<video>` that shows the camera. */
  readonly videoRef: RefObject<HTMLVideoElement | null>;
  readonly error: ScanError | null;
  readonly ready: boolean;
}

function errorFrom(error: unknown): ScanError {
  if (error instanceof DOMException) {
    if (error.name === "NotAllowedError" || error.name === "SecurityError") {
      return "denied";
    }

    if (
      error.name === "NotFoundError" ||
      error.name === "OverconstrainedError"
    ) {
      return "noCamera";
    }
  }

  return "failed";
}

function cameraSupported(): boolean {
  // `mediaDevices` is missing on insecure origins.
  return (
    window.isSecureContext &&
    "mediaDevices" in navigator &&
    typeof navigator.mediaDevices.getUserMedia === "function"
  );
}

/**
 * Opens the camera into `video`, polls it for friend QR codes and calls
 * `onFriendPath` once for the first valid one. The stream stops on success,
 * failure and unmount.
 */
export function useQrScan(onFriendPath: (path: string) => void): ScanState {
  const videoRef = useRef<HTMLVideoElement>(null);
  const [supported] = useState(cameraSupported);
  const [state, setState] = useState<{
    error: ScanError | null;
    ready: boolean;
  }>({ error: null, ready: false });

  useEffect(() => {
    let active = true;
    let stream: MediaStream | null = null;
    let timer: ReturnType<typeof setTimeout> | undefined;

    const stopCamera = (): void => {
      clearTimeout(timer);
      stream?.getTracks().forEach((track) => {
        track.stop();
      });
      stream = null;
    };

    const poll = async (
      element: HTMLVideoElement,
      detect: Awaited<ReturnType<typeof createQrDetector>>,
    ): Promise<void> => {
      const value = await detect(element).catch(() => null);
      const path =
        value === null ? null : friendPathFrom(value, location.origin);

      if (!active) {
        return;
      }

      if (path !== null) {
        stopCamera();
        onFriendPath(path);

        return;
      }

      timer = setTimeout(() => {
        void poll(element, detect);
      }, SCAN_INTERVAL_MS);
    };

    const start = async (): Promise<void> => {
      const { current: screen } = videoRef;
      stream = await navigator.mediaDevices.getUserMedia({
        video: { facingMode: "environment" },
        audio: false,
      });

      if (!active) {
        stopCamera();

        return;
      }

      if (screen === null) {
        stopCamera();

        return;
      }

      screen.srcObject = stream;
      await screen.play();
      const detect = await createQrDetector();
      setState({ error: null, ready: true });
      await poll(screen, detect);
    };

    if (supported) {
      start().catch((failure: unknown) => {
        stopCamera();

        if (active) {
          setState({ error: errorFrom(failure), ready: false });
        }
      });
    }

    return () => {
      active = false;
      stopCamera();
    };
  }, [supported, onFriendPath]);

  return { videoRef, ...state, error: supported ? state.error : "insecure" };
}
