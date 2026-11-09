import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { renderHook, waitFor } from "@testing-library/react";
import { http, HttpResponse } from "msw";
import type { JSX, ReactNode } from "react";

import { useCardMatch } from "@/features/ledger/useCardMatch";
import { main, mockList } from "@/test/accounts";
import { server } from "@/test/msw-server";

function wrapper({ children }: { readonly children: ReactNode }): JSX.Element {
  return (
    <QueryClientProvider
      client={
        new QueryClient({ defaultOptions: { queries: { retry: false } } })
      }
    >
      {children}
    </QueryClientProvider>
  );
}

function mockGroups(): void {
  mockList([{ ...main, card_digits: ["1234"] }]);
  server.use(
    http.get("/api/v1/shared-accounts", () =>
      HttpResponse.json({
        data: [
          { id: 10, name: "Zuhause", settlement_mode: "manual", members: [] },
        ],
        meta: { current_page: 1, last_page: 1, total: 1 },
      }),
    ),
    http.get("/api/v1/shared-accounts/10/pot", () =>
      HttpResponse.json({
        data: { active: true, balance_cents: 0, card_digits: ["5678"] },
      }),
    ),
  );
}

describe(useCardMatch, () => {
  it("matches own accounts and pots", async () => {
    mockGroups();
    const { result } = renderHook(useCardMatch, { wrapper });

    await waitFor(() => {
      expect(result.current("5678")).toStrictEqual({ kind: "pot", id: 10 });
    });

    expect(result.current("1234")).toStrictEqual({
      kind: "account",
      id: main.id,
    });
    expect(result.current("9999")).toBeNull();
  });

  it("carries the digits in no request", async () => {
    mockGroups();
    const seen: string[] = [];
    const record = ({ request }: { readonly request: Request }): void => {
      seen.push(`${request.method} ${request.url}`);
    };
    server.events.on("request:start", record);

    const { result } = renderHook(useCardMatch, { wrapper });
    await waitFor(() => {
      expect(result.current("5678")).not.toBeNull();
    });
    result.current("4242");
    server.events.removeListener("request:start", record);

    expect(seen).not.toHaveLength(0);
    expect(seen.join(" ")).not.toContain("4242");
  });
});
