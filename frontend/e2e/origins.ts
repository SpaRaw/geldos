const port = Number(process.env["E2E_PORT"] ?? "8100");

/** The Laravel API (`bin/serve-e2e`), like `https://api.sparaw.de` in production. */
export const apiOrigin = `http://localhost:${String(port)}`;

/**
 * The built SPA (`vite preview` with the production headers), like `https://app.sparaw.de`. Its own port makes
 * every API call cross-origin (CORS with credentials) while staying same-site, as in production.
 */
export const appOrigin = `http://localhost:${String(port + 3000)}`;

/** Absolute URL of an API path, e.g. `api("/api/v1/user")`. */
export function api(path: string): string {
  return `${apiOrigin}${path}`;
}
