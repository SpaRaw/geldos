import { useEffect, useRef, useState, type RefObject } from "react";

export type CameraStatus = "starting" | "ready" | "unavailable";

function stopTracks(stream: MediaStream): void {
  for (const track of stream.getTracks()) {
    track.stop();
  }
}

/**
 * Live rear camera in a `<video>` (OCR-02), in Full HD where the camera offers it. Without camera support, or when
 * the user refuses access, the status is `unavailable` and only the image choice is left. The camera is released
 * when the component unmounts.
 */
export function useCamera(): {
  readonly videoRef: RefObject<HTMLVideoElement | null>;
  readonly status: CameraStatus;
} {
  const videoRef = useRef<HTMLVideoElement>(null);
  const supported = "mediaDevices" in navigator;
  const [status, setStatus] = useState<CameraStatus>(
    supported ? "starting" : "unavailable",
  );

  useEffect(() => {
    if (!supported) {
      return undefined;
    }
    let stream: MediaStream | null = null;
    let released = false;

    navigator.mediaDevices
      .getUserMedia({
        audio: false,
        // Without a size, browsers deliver 640 x 480: too small for receipt text (#256).
        video: {
          facingMode: { ideal: "environment" },
          width: { ideal: 1920 },
          height: { ideal: 1080 },
        },
      })
      .then(async (media) => {
        if (released) {
          stopTracks(media);

          return;
        }
        stream = media;
        const video = videoRef.current;
        if (video !== null) {
          video.srcObject = media;
          await video.play();
        }
        setStatus("ready");
      })
      .catch(() => {
        if (!released) {
          setStatus("unavailable");
        }
      });

    return () => {
      released = true;
      if (stream !== null) {
        stopTracks(stream);
      }
    };
  }, [supported]);

  return { videoRef, status };
}
