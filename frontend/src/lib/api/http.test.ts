import { http as mswHttp, HttpResponse } from "msw";

import type * as httpModule from "@/lib/api/http";
import { ensureCsrfCookie, http } from "@/lib/api/http";
import { server } from "@/test/msw-server";

describe("http client", () => {
  it("calls the versioned API with JSON accept header and credentials", async () => {
    let acceptHeader: string | null = null;
    server.use(
      mswHttp.get("/api/v1/ping", ({ request }) => {
        acceptHeader = request.headers.get("Accept");

        return HttpResponse.json({ ok: true });
      }),
    );

    const response = await http.get<{ ok: boolean }>("/ping");

    expect(response.data).toStrictEqual({ ok: true });
    expect(acceptHeader).toBe("application/json");
    expect(http.defaults.withCredentials).toBe(true);
    expect(http.defaults.withXSRFToken).toBe(true);
  });

  it("fetches the Sanctum CSRF cookie outside the versioned API prefix", async () => {
    let called = false;
    server.use(
      mswHttp.get("/sanctum/csrf-cookie", () => {
        called = true;

        return new HttpResponse(null, { status: 204 });
      }),
    );

    await ensureCsrfCookie();

    expect(called).toBe(true);
  });

  describe("with the API on its own origin (VITE_API_URL)", () => {
    const apiOrigin = "https://api.example.test";
    /** What the Laravel CORS config answers to the SPA origin (backend/config/cors.php). */
    const cors = {
      "Access-Control-Allow-Origin": location.origin,
      "Access-Control-Allow-Credentials": "true",
    };

    async function loadClient(): Promise<typeof httpModule> {
      vi.stubEnv("VITE_API_URL", apiOrigin);
      vi.resetModules();

      return import("@/lib/api/http");
    }

    it("sends API calls to that origin with the session cookie", async () => {
      let called = false;
      server.use(
        mswHttp.get(`${apiOrigin}/api/v1/ping`, () => {
          called = true;

          return HttpResponse.json({ ok: true }, { headers: cors });
        }),
      );
      const client = await loadClient();

      await client.http.get("/ping");

      expect(called).toBe(true);
      expect(client.http.defaults.baseURL).toBe(`${apiOrigin}/api/v1`);
      expect(client.http.defaults.withCredentials).toBe(true);
    });

    it("primes the CSRF cookie on that origin", async () => {
      let called = false;
      server.use(
        mswHttp.get(`${apiOrigin}/sanctum/csrf-cookie`, () => {
          called = true;

          return new HttpResponse(null, { status: 204, headers: cors });
        }),
      );
      const client = await loadClient();

      await client.ensureCsrfCookie();

      expect(called).toBe(true);
    });
  });
});
