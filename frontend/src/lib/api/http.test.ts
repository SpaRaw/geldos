import { http as mswHttp, HttpResponse } from "msw";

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
});
