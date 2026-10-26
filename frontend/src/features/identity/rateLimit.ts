import { isAxiosError } from "axios";

const TOO_MANY_REQUESTS = 429;

export interface RateLimitWait {
  /** Seconds until the server accepts requests again, `null` when it did not say. */
  readonly seconds: number | null;
}

/** Returns the wait of a 429 response, or `null` for any other failure. */
export function readRateLimit(error: unknown): RateLimitWait | null {
  if (!isAxiosError(error) || error.response?.status !== TOO_MANY_REQUESTS) {
    return null;
  }

  const header: unknown = error.response.headers["retry-after"];
  const seconds =
    typeof header === "string" ? Number.parseInt(header, 10) : NaN;

  return { seconds: Number.isFinite(seconds) && seconds > 0 ? seconds : null };
}
