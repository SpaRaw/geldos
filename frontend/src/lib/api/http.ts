import axios, { type AxiosInstance } from "axios";

/**
 * Single HTTP client for the Laravel API (Sanctum SPA cookie auth, same origin).
 * Feature code must use this client; direct axios imports are blocked by ESLint.
 */
export const http: AxiosInstance = axios.create({
  baseURL: "/api/v1",
  withCredentials: true,
  withXSRFToken: true,
  headers: { Accept: "application/json" },
});

/** Primes the XSRF-TOKEN cookie. Call once before the first state-changing request (e.g. login). */
export async function ensureCsrfCookie(): Promise<void> {
  await axios.get("/sanctum/csrf-cookie", { withCredentials: true });
}
