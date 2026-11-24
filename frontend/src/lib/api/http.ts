import axios, { type AxiosInstance } from "axios";

/**
 * Origin of the Laravel API, e.g. `https://api.sparaw.de` while the SPA runs on `https://app.sparaw.de`.
 * Empty means the SPA's own origin (Vite dev proxy, unit tests). Validated at build time in `vite/spaHosting.ts`.
 */
const API_ORIGIN = import.meta.env.VITE_API_URL ?? "";

/**
 * Single HTTP client for the Laravel API (Sanctum SPA cookie auth). Both hosts share the site `sparaw.de`, so the
 * session cookie travels with `withCredentials` and axios echoes the `XSRF-TOKEN` cookie (domain `.sparaw.de`).
 * Feature code must use this client; direct axios imports are blocked by ESLint.
 */
export const MAX_PAGE_SIZE = 100;

export const http: AxiosInstance = axios.create({
  baseURL: `${API_ORIGIN}/api/v1`,
  withCredentials: true,
  withXSRFToken: true,
  headers: { Accept: "application/json" },
});

/** Primes the XSRF-TOKEN cookie. Call once before the first state-changing request (e.g. login). */
export async function ensureCsrfCookie(): Promise<void> {
  await axios.get(`${API_ORIGIN}/sanctum/csrf-cookie`, {
    withCredentials: true,
  });
}
